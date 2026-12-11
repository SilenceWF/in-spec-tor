<?php

namespace App\Http\Controllers;

use App\Models\Submission;
use App\Services\Submissions;
use Illuminate\Http\Request;

/** What only an admin may do to a submission: lock, unlock, delete (softly) and restore. */
class SubmissionAdminController extends Controller
{
    public function __construct(private Submissions $submissions) {}

    public function lock(Request $request, Submission $submission)
    {
        $this->authorize('lock', $submission);
        $this->submissions->lock($submission, $request->user());

        return back()->with('status', __('ui.submission.locked_ok'));
    }

    public function unlock(Request $request, Submission $submission)
    {
        $this->authorize('lock', $submission);
        $this->submissions->unlock($submission, $request->user());

        return back()->with('status', __('ui.submission.unlocked_ok'));
    }

    public function destroy(Request $request, Submission $submission)
    {
        $this->authorize('delete', $submission);
        $this->submissions->delete($submission, $request->user());

        return redirect()->route('submissions.index')->with('status', __('ui.submission.deleted_ok', ['reference' => $submission->reference]));
    }

    public function restore(Request $request, string $reference)
    {
        $submission = Submission::onlyTrashed()->where('reference', $reference)->firstOrFail();
        $this->authorize('restore', $submission);
        $this->submissions->restore($submission, $request->user());

        return redirect()->route('submissions.show', $submission)->with('status', __('ui.submission.restored_ok'));
    }
}
