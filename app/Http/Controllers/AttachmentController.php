<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Submission;
use App\Services\Submissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    public function __construct(private Submissions $submissions) {}

    /** One photo for a photos field, uploaded as soon as it is taken. */
    public function store(Request $request, Submission $submission)
    {
        $this->authorize('attach', $submission);
        $extensions = implode(',', config('portal.attachments.extensions'));
        $data = $request->validate([
            'field' => 'required|string|max:40',
            'photo' => 'required|file|mimes:'.$extensions.'|max:'.config('portal.attachments.max_kb'),
        ]);
        $field = $submission->definition()->field($data['field']);
        abort_unless($field && $field['type'] === 'photos', 422);

        $photo = $this->submissions->attachPhoto($submission, $data['field'], $request->file('photo'), $request->user());

        return response()->json(['id' => $photo->id, 'name' => $photo->name, 'url' => route('attachments.show', $photo)]);
    }

    /** Shown or downloaded only to people who may see the submission it belongs to. */
    public function show(Request $request, Attachment $attachment)
    {
        $submission = Submission::withTrashed()->findOrFail($attachment->submission_id);
        abort_unless($request->user()->can('view', $submission) || ($submission->trashed() && $request->user()->isAdmin()), 403);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return response()->file(Storage::disk('local')->path($attachment->path), [
            'Content-Type' => $attachment->isImage() ? $attachment->mime : 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.addcslashes($attachment->name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /** Admins only. */
    public function destroy(Request $request, Attachment $attachment)
    {
        $this->authorize('administer', $attachment->submission);
        $this->submissions->removeAttachment($attachment, $request->user());

        return back()->with('status', __('ui.submission.photo_removed'));
    }
}
