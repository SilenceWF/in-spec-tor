<?php

namespace App\Http\Controllers\Admin;

use App\Forms\Definition;
use App\Forms\Schema;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin → Forms → editor. Admins edit a draft (saved automatically) and publish it as a new
 * version; submissions already filed keep the version they were filled in on.
 */
class FormBuilderController extends Controller
{
    public function __construct(private Schema $schema) {}

    public function create()
    {
        return view('admin.forms.create', [
            'forms' => Form::whereNotNull('current_version_id')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name_el' => 'required|string|max:120',
            'name_en' => 'nullable|string|max:120',
            'key' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('forms', 'key')],
            'from' => 'nullable|string|exists:forms,key',
        ]);
        $name = array_filter(['el' => trim($data['name_el']), 'en' => trim((string) ($data['name_en'] ?? ''))]);
        $source = ! empty($data['from']) ? Form::where('key', $data['from'])->first() : null;

        $draft = $source ? $source->draftOrCurrent() : self::blank();
        $draft['key'] = $data['key'];
        $draft['name'] = $name;
        $draft['numbering'] = strtoupper(substr(preg_replace('/[^a-z0-9]/', '', $data['key']), 0, 3) ?: 'FRM').'-{YYYY}-{####}';

        $form = Form::create([
            'key' => $data['key'], 'name' => $name, 'is_active' => false,
            'draft' => $draft, 'draft_rev' => 1, 'draft_by' => $request->user()->id, 'draft_updated_at' => now(),
        ]);
        Audit::log('form.created', $form, ['key' => $form->key, 'from' => $source?->key]);

        return redirect()->route('admin.forms.builder', $form)->with('status', __('builder.created'));
    }

    public function edit(Form $form)
    {
        $draft = $form->draftOrCurrent();
        $draft['key'] = $form->key;
        $this->schema->normalise($draft, $form->key, app()->getLocale());

        return view('admin.forms.builder', [
            'form' => $form->load('draftAuthor'),
            'draft' => $draft,
            'issues' => $this->schema->issues(),
            'published' => $form->isPublished() ? $form->definition()->d : null,
            'openSubmissions' => $form->isPublished() ? $form->submissions()->count() : 0,
        ]);
    }

    /** Autosave. Answers with the new revision and the problems still to fix. */
    public function save(Request $request, Form $form): JsonResponse
    {
        $data = $request->validate(['definition' => 'required|array', 'rev' => 'required|integer|min:0']);
        abort_if(strlen((string) json_encode($data['definition'])) > 512 * 1024, 413);

        return DB::transaction(function () use ($request, $form, $data) {
            $form = Form::lockForUpdate()->findOrFail($form->id);
            if ((int) $data['rev'] !== (int) $form->draft_rev) {
                return response()->json(['message' => __('builder.conflict', [
                    'name' => $form->draftAuthor?->name ?? '—', 'time' => local_dt($form->draft_updated_at, 'H:i'),
                ])], 409);
            }
            $definition = $data['definition'];
            $definition['key'] = $form->key;
            $form->forceFill([
                'draft' => $definition, 'draft_rev' => $form->draft_rev + 1,
                'draft_by' => $request->user()->id, 'draft_updated_at' => now(),
            ])->save();
            $this->schema->normalise($definition, $form->key, app()->getLocale());

            return response()->json([
                'rev' => $form->draft_rev,
                'issues' => $this->schema->issues(),
                'saved_at' => local_dt($form->draft_updated_at, 'H:i'),
            ]);
        });
    }

    /** The real form, built from the draft (nothing can be submitted). */
    public function preview(Request $request, Form $form)
    {
        $data = $request->validate(['definition' => 'required|array']);
        $raw = $data['definition'];
        $raw['key'] = $form->key;
        [$definition] = $this->schema->normalise($raw, $form->key, app()->getLocale());
        $definition['steps'] = array_values(array_filter($definition['steps'], fn ($s) => $s['fields'] !== []));
        if ($definition['steps'] === []) {
            return response('<p class="text-muted">'.e(__('forms.schema.no_steps', [], app()->getLocale())).'</p>');
        }

        return view('submissions.partials.form-body', [
            'def' => new Definition($definition), 'form' => $form, 'submission' => null,
            'answers' => [], 'photos' => [], 'signatures' => [], 'preview' => true,
        ]);
    }

    public function publish(Request $request, Form $form)
    {
        abort_unless($form->hasDraft(), 404);
        $draft = $form->draft;
        $draft['key'] = $form->key;
        [$definition, $errors] = $this->schema->normalise($draft, $form->key, app()->getLocale());
        if ($errors) {
            return back()->withErrors(array_column($this->schema->issues(), 'message'));
        }
        $first = ! $form->isPublished();
        $before = $form->currentVersion?->version;

        DB::transaction(function () use ($request, $form, $definition, $first) {
            $form->publish($definition, 'admin', $request->user());
            $form->forceFill(['draft' => null, 'draft_rev' => $form->draft_rev + 1, 'draft_by' => null, 'draft_updated_at' => null]);
            if ($first && $request->boolean('activate')) {
                $form->is_active = true;
            }
            $form->save();
        });
        $version = $form->currentVersion->version;
        if ($version !== $before) {
            Audit::log('form.version', $form, ['from' => $before, 'to' => $version, 'via' => 'builder']);
        }

        return redirect()->route('admin.forms.show', $form)->with('status', __('builder.published', ['version' => $version]));
    }

    public function discard(Form $form)
    {
        abort_unless($form->isPublished(), 404);
        $form->forceFill(['draft' => null, 'draft_rev' => $form->draft_rev + 1, 'draft_by' => null, 'draft_updated_at' => null])->save();
        Audit::log('form.draft_discarded', $form, ['key' => $form->key]);

        return redirect()->route('admin.forms.show', $form)->with('status', __('builder.discarded'));
    }

    /** A small working form to start from. */
    public static function blank(): array
    {
        return [
            'description' => null,
            'color' => '#0F766E',
            'title_field' => 'title',
            'site_field' => null,
            'date_field' => null,
            'steps' => [[
                'name' => ['el' => 'Στοιχεία', 'en' => 'Details'],
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => ['el' => 'Τίτλος', 'en' => 'Title'], 'hint' => null, 'required' => true, 'half' => false, 'options' => [], 'items' => [], 'when' => null, 'required_when_flagged' => null],
                ],
            ]],
            'record' => ['title' => null, 'footer' => null],
        ];
    }
}
