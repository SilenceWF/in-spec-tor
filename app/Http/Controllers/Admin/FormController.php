<?php

namespace App\Http\Controllers\Admin;

use App\Forms\Schema;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Submission;
use App\Services\Audit;
use Illuminate\Http\Request;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** Admin → Forms: the list, one form's versions, switching on and off, YAML in and out. */
class FormController extends Controller
{
    public function index()
    {
        return view('admin.forms.index', [
            'forms' => Form::with('currentVersion')->withCount('submissions')->orderBy('id')->get(),
        ]);
    }

    public function show(Form $form)
    {
        if (! $form->isPublished()) {
            return redirect()->route('admin.forms.builder', $form);
        }

        return view('admin.forms.show', [
            'form' => $form->load(['versions.creator', 'draftAuthor']),
            'def' => $form->definition(),
            'counts' => Submission::withTrashed()->where('form_id', $form->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function toggle(Form $form)
    {
        abort_unless($form->isPublished(), 404);
        $form->update(['is_active' => ! $form->is_active]);
        Audit::log($form->is_active ? 'form.activated' : 'form.deactivated', $form, ['key' => $form->key]);

        return back()->with('status', __($form->is_active ? 'builder.activated' : 'builder.deactivated'));
    }

    /** A YAML file (as downloaded below) becomes a new version of this form. */
    public function upload(Request $request, Form $form, Schema $schema)
    {
        $request->validate(['file' => 'required|file|max:512|extensions:yaml,yml']);
        try {
            $raw = Yaml::parse((string) file_get_contents($request->file('file')->getRealPath()));
        } catch (ParseException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        if (! is_array($raw) || ($raw['key'] ?? null) !== $form->key) {
            return back()->withErrors(['file' => __('builder.key_mismatch', ['key' => $form->key])]);
        }
        [$definition, $errors] = $schema->normalise($raw, $form->key, app()->getLocale());
        if ($errors) {
            return back()->withErrors($errors);
        }

        $before = $form->currentVersion?->version;
        $version = $form->publish($definition, 'admin', $request->user());
        if ($version->version === $before) {
            return back()->with('status', __('builder.unchanged'));
        }
        Audit::log('form.uploaded', $form, ['from' => $before, 'to' => $version->version]);

        return back()->with('status', __('builder.uploaded', ['version' => $version->version]));
    }

    public function download(Form $form)
    {
        abort_unless($form->isPublished(), 404);

        return response(Yaml::dump($form->definition()->d, 8, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK), 200, [
            'Content-Type' => 'application/x-yaml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$form->key.'-v'.$form->currentVersion->version.'.yaml"',
        ]);
    }
}
