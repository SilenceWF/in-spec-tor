<?php

namespace App\Http\Controllers;

use App\Models\Form;
use App\Models\Submission;
use App\Services\Submissions;
use Illuminate\Http\Request;

/** Autosave of a draft while the form is being filled in (JSON; nothing is required yet). */
class DraftController extends Controller
{
    public function __construct(private Submissions $submissions) {}

    public function store(Request $request, Form $form)
    {
        $this->authorize('create', Submission::class);
        abort_unless($form->is_active && $form->isPublished(), 404);

        return $this->respond($this->submissions->save(null, $form, $this->input($request), $request->user(), false));
    }

    public function update(Request $request, Submission $submission)
    {
        $this->authorize('update', $submission);
        abort_unless($submission->isDraft(), 409);

        return $this->respond($this->submissions->save($submission, null, $this->input($request), $request->user(), false));
    }

    private function input(Request $request): array
    {
        $request->validate(['data' => 'array', 'photos' => 'array', 'methods' => 'array', 'erp' => 'array']);

        // A signature is only saved with the form itself, never by autosave.
        return (array) $request->input('data', []) + [
            '__photos' => (array) $request->input('photos', []),
            '__methods' => (array) $request->input('methods', []),
            '__erp' => (array) $request->input('erp', []),
        ];
    }

    private function respond(Submission $submission)
    {
        return response()->json([
            'reference' => $submission->reference,
            'update_url' => route('drafts.update', $submission),
            'photo_url' => route('photos.store', $submission),
            'submit_url' => route('submissions.update', $submission),
            'edit_url' => route('submissions.edit', $submission),
            'saved_at' => now()->toIso8601String(),
        ]);
    }
}
