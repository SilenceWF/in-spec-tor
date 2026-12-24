<?php

namespace App\Http\Controllers;

use App\Models\Form;
use App\Models\Submission;
use Illuminate\Http\Request;

/** The first screen after signing in: what this person does most. */
class HomeController extends Controller
{
    public function home(Request $request)
    {
        $user = $request->user();
        $base = Submission::query()->visibleTo($user);

        return view('home', [
            'forms' => $user->canCreateSubmissions() ? Form::active()->orderBy('id')->get() : collect(),
            'drafts' => $user->canCreateSubmissions() ? Submission::where('submitter_id', $user->id)->where('status', Submission::DRAFT)->latest('updated_at')->limit(5)->get() : collect(),
            'recent' => (clone $base)->with('submitter')->withCount(['findings as open_findings_count' => fn ($f) => $f->open()])->latest('id')->limit(5)->get(),
            'counts' => [
                'total' => (clone $base)->count(),
                'deviations' => (clone $base)->deviations()->count(),
                'today' => (clone $base)->whereBetween('inspected_at', [today_local()->startOfDay()->utc(), today_local()->endOfDay()->utc()])->count(),
            ],
        ]);
    }
}
