<?php

namespace App\Http\Controllers;

use App\Exports\Table;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Services\Audit;
use App\Services\ErpLookup;
use App\Services\Submissions;
use App\Services\UserSignature;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class SubmissionController extends Controller
{
    public function __construct(private Submissions $submissions) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = $this->filtered($request, $user);

        return view('submissions.index', [
            'submissions' => $query->paginate(20)->withQueryString(),
            'sites' => Submission::query()->visibleTo($user)->whereNotNull('site')->distinct()->orderBy('site')->pluck('site'),
            'submitters' => $user->seesAllSubmissions() ? User::whereIn('id', Submission::query()->visibleTo($user)->select('submitter_id'))->orderBy('name')->get(['id', 'name']) : collect(),
            'filters' => $request->only(['q', 'status', 'deviation', 'site', 'submitter', 'from', 'to', 'trashed']),
        ]);
    }

    public function create(Request $request, Form $form)
    {
        $this->authorize('create', Submission::class);
        abort_unless($form->is_active && $form->isPublished(), 404);

        return view('submissions.form', $this->formData($form, null, $request->user()));
    }

    public function store(Request $request, Form $form)
    {
        $this->authorize('create', Submission::class);
        abort_unless($form->is_active && $form->isPublished(), 404);
        $final = $request->input('action') === 'submit';

        $submission = $this->submissions->save(null, $form, $this->input($request), $request->user(), $final);

        return $final
            ? redirect()->route('submissions.show', $submission)->with('status', __('ui.submission.submitted', ['reference' => $submission->reference]))
            : redirect()->route('submissions.edit', $submission)->with('status', __('ui.submission.draft_saved'));
    }

    /** "Add another document to this vehicle": a new draft with the vehicle details and vehicle checks already in. */
    public function next(Request $request, Submission $submission)
    {
        $this->authorize('view', $submission);
        $this->authorize('create', Submission::class);
        abort_if($submission->isDraft() || $submission->trashed(), 404);
        abort_unless($submission->form->is_active && $submission->form->isPublished(), 404);

        $draft = $this->submissions->startNext($submission, $request->user());

        return redirect()->route('submissions.edit', $draft)->with('status', __('ui.submission.next_started', ['reference' => $submission->reference]));
    }

    public function show(Request $request, Submission $submission)
    {
        $this->authorize('view', $submission);
        $this->logView($request, $submission);
        // The record a reviewer opens is the record they saw: lock it for good (an admin can unlock it).
        $user = $request->user();
        if ($user->hasRole('reviewer') && ! $user->isAdmin() && $user->id !== $submission->submitter_id) {
            $this->submissions->lockForReview($submission, $user);
        }

        return view('submissions.show', $this->detail($submission->refresh(), (array) $submission->answers, null));
    }

    /** A past state of the submission, read-only. */
    public function revision(Request $request, Submission $submission, int $number)
    {
        $this->authorize('view', $submission);
        abort_if($request->user()->hasRole('submitter') && ! $request->user()->isAdmin() && $submission->submitter_id !== $request->user()->id, 403);
        $revision = $submission->revisions()->where('number', $number)->firstOrFail();
        $this->logView($request, $submission, $number);

        return view('submissions.show', $this->detail($submission, (array) $revision->answers, $revision));
    }

    public function edit(Request $request, Submission $submission)
    {
        $this->authorize('update', $submission);

        return view('submissions.form', $this->formData($submission->form, $submission, $request->user()));
    }

    public function update(Request $request, Submission $submission)
    {
        // An inspector's form that was open when a reviewer locked the record: explain instead of a bare 403.
        if ($submission->isLocked() && ! $request->user()->isAdmin() && $submission->submitter_id === $request->user()->id) {
            return redirect()->route('submissions.show', $submission)->withErrors(['locked' => __('ui.submission.locked_reviewed')]);
        }
        $this->authorize('update', $submission);
        // A draft can be saved again as a draft; anything already submitted is saved for real.
        $wasDraft = $submission->isDraft();
        $final = ! $wasDraft || $request->input('action') === 'submit';

        $saved = $this->submissions->save($submission, null, $this->input($request), $request->user(), $final);

        return $final
            ? redirect()->route('submissions.show', $saved)->with('status', __($wasDraft ? 'ui.submission.submitted' : 'ui.submission.saved', ['reference' => $saved->reference]))
            : redirect()->route('submissions.edit', $saved)->with('status', __('ui.submission.draft_saved'));
    }

    /** A PDF that follows the paper form. */
    public function pdf(Request $request, Submission $submission)
    {
        $this->authorize('export', $submission);
        $submission->load(['submitter', 'lockedBy']);
        Audit::log('export.submission_pdf', $submission, ['reference' => $submission->reference]);

        return Pdf::loadView('pdf.inspection', $this->detail($submission, (array) $submission->answers, null) + [
            'logo' => BrandController::logoDataUri(),
            'signatures' => $this->signatures($submission, (array) $submission->answers),
        ])->setPaper('a4')->download($submission->reference.'.pdf');
    }

    /** The filtered list as Excel: reviewers and admins. */
    public function excel(Request $request)
    {
        abort_unless($request->user()->seesAllSubmissions(), 403);
        $rows = [];
        $late = [];
        $form = Form::active()->first();
        $fields = $form?->definition()->fields() ?? [];
        $columns = array_filter($fields, fn ($f) => in_array($f['type'], ['text', 'textarea', 'number', 'choice', 'multi', 'date', 'datetime', 'user', 'document', 'site'], true));

        $this->filtered($request, $request->user(), false)->orderBy('id')->chunk(200, function ($chunk) use (&$rows, &$late, $columns) {
            foreach ($chunk as $s) {
                $def = $s->definition();
                $row = [$s->reference, __('ui.submission.statuses.'.$s->status), $s->has_deviation ? __('ui.submission.deviation') : '', $s->submitter?->name ?? '',
                    local_dt($s->inspected_at ?? $s->created_at), $s->revision];
                foreach ($columns as $key => $f) {
                    $row[] = isset($s->answers[$key]) ? $def->display($f, $s->answers[$key]) : '';
                }
                $rows[] = $row;
                if ($s->has_deviation) {
                    $late[] = count($rows) - 1;
                }
            }
        });
        Audit::log('export.submissions_excel', null, ['rows' => count($rows)]);

        $headers = [__('ui.submission.reference'), __('ui.submission.status'), __('ui.submission.deviation'), __('ui.submission.submitter'), __('ui.submission.inspected_at'), __('ui.submission.revision')];
        foreach ($columns as $f) {
            $headers[] = loc($f['label']);
        }

        return (new Table(__('ui.nav.submissions')))->sheet(__('ui.nav.submissions'), $headers, $rows, $late)->download('inspections-'.today_local()->format('Y-m-d').'.xlsx');
    }

    // ── helpers ────────────────────────────────────────────────────────────

    /** The answers as the form sends them: data[...] plus the photos and signatures kept apart. */
    private function input(Request $request): array
    {
        $request->validate([
            'data' => 'array', 'photos' => 'array', 'signature_data' => 'array', 'signature_profile' => 'array',
            'methods' => 'array', 'erp' => 'array',
            'action' => 'nullable|in:draft,submit',
        ]);

        return (array) $request->input('data', []) + [
            '__photos' => (array) $request->input('photos', []),
            '__signatures' => (array) $request->input('signature_data', []),
            '__signature_profile' => (array) $request->input('signature_profile', []),
            '__methods' => (array) $request->input('methods', []),
            '__erp' => (array) $request->input('erp', []),
        ];
    }

    private function filtered(Request $request, User $user, bool $paginateOrder = true): Builder
    {
        $q = Submission::query()->visibleTo($user)->with(['submitter', 'form']);
        if ($request->boolean('trashed') && $user->isAdmin()) {
            $q->onlyTrashed();
        }
        if (in_array($request->query('status'), Submission::STATUSES, true)) {
            $q->where('status', $request->query('status'));
        }
        if ($request->boolean('deviation')) {
            $q->deviations();
        }
        if (filled($request->query('site'))) {
            $q->where('site', (string) $request->query('site'));
        }
        if ($user->seesAllSubmissions() && filled($request->query('submitter'))) {
            $q->where('submitter_id', (int) $request->query('submitter'));
        }
        $tz = setting('timezone', 'Europe/Athens');
        if (filled($request->query('from')) && strtotime((string) $request->query('from'))) {
            $q->where('inspected_at', '>=', Carbon::parse($request->query('from'), $tz)->startOfDay()->utc());
        }
        if (filled($request->query('to')) && strtotime((string) $request->query('to'))) {
            $q->where('inspected_at', '<=', Carbon::parse($request->query('to'), $tz)->endOfDay()->utc());
        }
        if (filled($request->query('q'))) {
            $term = addcslashes(Submissions::fold((string) $request->query('q')), '%_\\');
            $q->where(fn ($w) => $w->where('search_text', 'like', "%$term%")->orWhere('reference', 'like', "%$term%"));
        }

        return $paginateOrder ? $q->orderByRaw('COALESCE(inspected_at, created_at) DESC')->orderByDesc('id') : $q;
    }

    private function formData(Form $form, ?Submission $submission, User $user): array
    {
        $def = $submission ? $submission->definition() : $form->definition();
        $answers = $submission ? (array) $submission->answers : [];
        if (! $submission) {
            foreach ($def->fields() as $key => $f) {
                if ($f['type'] === 'datetime') {
                    $answers[$key] = now(setting('timezone', 'Europe/Athens'))->format('Y-m-d\TH:i');
                } elseif ($f['type'] === 'date') {
                    $answers[$key] = today_local()->toDateString();
                }
            }
        }
        foreach ($def->fieldsOfType('user') as $key => $f) {
            $answers[$key] = $answers[$key] ?? $user->name;
        }
        $answers = array_replace($answers, old('data', []));
        // The signer's saved signature is offered only to the person the record belongs to.
        $signer = ! $submission || $submission->submitter_id === $user->id;

        return [
            'form' => $form, 'def' => $def, 'submission' => $submission, 'answers' => $answers,
            'profileSignature' => $signer && $def->fieldsOfType('signature') ? app(UserSignature::class)->dataUri($user) : null,
            'erpUrl' => $def->documentField() && app(ErpLookup::class)->enabled() ? route('erp.document') : null,
            'photos' => $submission ? $this->photoList($submission, $answers) : [],
            'signatures' => $submission ? $this->signatures($submission, $answers) : [],
        ];
    }

    private function detail(Submission $submission, array $answers, $revision): array
    {
        $submission->loadMissing(['submitter', 'lockedBy', 'form']);

        return [
            'submission' => $submission, 'def' => $submission->definition(), 'answers' => $answers, 'revision' => $revision,
            'photos' => $this->photoList($submission, $answers),
            'signatureIds' => collect($submission->definition()->fieldsOfType('signature'))->map(fn ($f, $k) => $answers[$k] ?? null)->filter()->all(),
            'revisions' => $revision ? collect() : $submission->revisions()->with('actor')->get(),
        ];
    }

    /** @return array<string, Collection> attachments by photo field key, in the order they were added */
    private function photoList(Submission $submission, array $answers): array
    {
        $out = [];
        foreach ($submission->definition()->fieldsOfType('photos') as $key => $f) {
            $ids = array_map('intval', (array) ($answers[$key] ?? []));
            $out[$key] = $ids ? $submission->attachments()->whereIn('id', $ids)->orderBy('id')->get() : collect();
        }

        return $out;
    }

    /** Signature images as data URIs (for the PDF) or ids (for the form), by field key. */
    private function signatures(Submission $submission, array $answers): array
    {
        $out = [];
        foreach ($submission->definition()->fieldsOfType('signature') as $key => $f) {
            $a = isset($answers[$key]) ? $submission->attachments()->find($answers[$key]) : null;
            if ($a && Storage::disk('local')->exists($a->path)) {
                $out[$key] = ['id' => $a->id, 'uri' => 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($a->path))];
            }
        }

        return $out;
    }

    /** Opening someone else's submission is evidence worth keeping: once per person per session. */
    private function logView(Request $request, Submission $submission, ?int $revision = null): void
    {
        if ($request->user()->id === $submission->submitter_id) {
            return;
        }
        $key = 'viewed:'.$submission->id.':'.($revision ?? 'current');
        if (! $request->session()->has($key)) {
            $request->session()->put($key, true);
            Audit::log('submission.viewed', $submission, ['reference' => $submission->reference] + ($revision ? ['revision' => $revision] : []));
        }
    }
}
