<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Models\Submission;
use App\Services\Audit;
use App\Services\Submissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admins record what was wrong with an inspection, or void an entry made by mistake. */
class FindingController extends Controller
{
    public function __construct(private Submissions $submissions) {}

    public function store(Request $request, Submission $submission)
    {
        $this->authorize('addFinding', $submission);
        $data = $request->validate([
            'category_id' => ['required', Rule::exists('finding_categories', 'id')->where('is_active', true)],
            'note' => 'required|string|max:1000',
        ]);

        DB::transaction(function () use ($request, $submission, $data) {
            $finding = $submission->findings()->create($data + ['created_by_id' => $request->user()->id]);
            // The record stays as the inspector signed it: from now on only an admin can change it.
            $this->submissions->lock($submission, $request->user());
            Audit::log('finding.recorded', $submission, ['reference' => $submission->reference, 'finding' => $finding->id, 'category' => $finding->category->name]);
        });

        return back()->with('status', __('ui.finding.recorded'));
    }

    public function void(Request $request, Submission $submission, Finding $finding)
    {
        $this->authorize('addFinding', $submission);
        abort_unless($finding->submission_id === $submission->id && ! $finding->isVoided(), 404);
        $data = $request->validate(['void_reason' => 'required|string|max:500']);

        $finding->update($data + ['voided_at' => now(), 'voided_by_id' => $request->user()->id]);
        Audit::log('finding.voided', $submission, ['reference' => $submission->reference, 'finding' => $finding->id, 'reason' => $data['void_reason']]);

        return back()->with('status', __('ui.finding.voided_ok'));
    }
}
