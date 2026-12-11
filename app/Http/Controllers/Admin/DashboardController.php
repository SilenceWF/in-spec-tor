<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\EntraCandidate;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Overview for admins: how much is being inspected, where, and how often something is wrong. */
class DashboardController extends Controller
{
    public function index()
    {
        $since = today_local()->subDays(29)->utc();
        $base = Submission::query()->where('status', '!=', Submission::DRAFT);

        $perDay = (clone $base)->where('inspected_at', '>=', $since)
            ->get(['inspected_at', 'has_deviation'])
            ->groupBy(fn ($s) => $s->inspected_at->timezone(setting('timezone', 'Europe/Athens'))->format('Y-m-d'))
            ->map(fn ($g) => ['total' => $g->count(), 'deviations' => $g->where('has_deviation', true)->count()]);
        $days = collect(range(29, 0))->map(function ($ago) use ($perDay) {
            $d = today_local()->subDays($ago)->format('Y-m-d');

            return ['date' => $d] + ($perDay[$d] ?? ['total' => 0, 'deviations' => 0]);
        });

        $total = (clone $base)->count();
        $deviations = (clone $base)->deviations()->count();

        return view('admin.dashboard', [
            'days' => $days,
            'sites' => (clone $base)->whereNotNull('site')
                ->select('site', DB::raw('count(*) as total'), DB::raw('sum(case when has_deviation then 1 else 0 end) as deviations'))
                ->groupBy('site')->orderByDesc('total')->get(),
            'kpis' => [
                'total' => $total,
                'month' => (clone $base)->where('inspected_at', '>=', today_local()->startOfMonth()->utc())->count(),
                'deviations' => $deviations,
                'rate' => $total ? round($deviations * 100 / $total, 1) : 0,
                'drafts' => Submission::where('status', Submission::DRAFT)->count(),
                'locked' => Submission::where('status', Submission::LOCKED)->count(),
                'people' => User::where('is_active', true)->count(),
                'deleted' => Submission::onlyTrashed()->count(),
            ],
            'forms' => Form::withCount('submissions')->orderBy('id')->get(),
            'pending' => EntraCandidate::where('status', 'pending')->count(),
            'departments' => Department::count(),
        ]);
    }
}
