<?php

namespace App\Http\Controllers;

use App\Exports\Table;
use App\Models\FindingCategory;
use App\Models\Form;
use App\Models\Submission;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Checker statistics for one month: how many inspections each inspector made and in how many a mistake
 * was found afterwards. The month is that of the inspection, whenever the finding was recorded.
 * For reviewers and admins; read-only.
 */
class QualityController extends Controller
{
    public function index(Request $request)
    {
        return view('quality.index', $this->report($request));
    }

    public function excel(Request $request)
    {
        $report = $this->report($request);
        $categories = $report['categories'];

        $summary = $report['checkers']->map(fn ($c) => array_merge(
            [$c['name'], $c['total'], $c['flagged'], $c['findings'], $c['accuracy']],
            $categories->map(fn ($cat) => $c['by_category'][$cat->id] ?? 0)->all(),
        ))->all();

        $details = [];
        foreach ($report['checkers'] as $checker) {
            foreach ($checker['records'] as $s) {
                foreach ($s->findings as $f) {
                    $details[] = [$checker['name'], $s->reference, $s->documentNumber() ?? '', $s->form?->label() ?? '', local_dt($s->inspected_at ?? $s->created_at),
                        $s->site ?? '', $f->category->name, $f->note, $f->createdBy?->name ?? '', local_dt($f->created_at)];
                }
            }
        }

        $month = $report['month']->format('Y-m');
        Audit::log('export.checker_stats_excel', null, ['month' => $month, 'form' => $report['form']?->key]);

        return (new Table(__('ui.quality.title')))
            ->sheet(__('ui.quality.summary_sheet'), array_merge(
                [__('ui.quality.checker'), __('ui.quality.inspections'), __('ui.quality.flagged'), __('ui.quality.findings'), __('ui.quality.accuracy').' %'],
                $categories->pluck('name')->all(),
            ), $summary)
            ->sheet(__('ui.quality.detail_sheet'), [
                __('ui.quality.checker'), __('ui.submission.reference'), __('ui.submission.document'), __('ui.submission.form'), __('ui.submission.inspected_at'),
                __('ui.submission.site'), __('ui.finding.category'), __('ui.finding.note'), __('ui.finding.recorded_by'), __('ui.finding.recorded_at'),
            ], $details)
            ->download("checker-statistics-{$month}.xlsx");
    }

    private function report(Request $request): array
    {
        $tz = setting('timezone', 'Europe/Athens');
        $asked = $request->query('month');
        $month = is_string($asked) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $asked)
            ? Carbon::createFromFormat('!Y-m', $asked, $tz)
            : today_local()->startOfMonth();
        $forms = Form::orderBy('id')->get();
        $form = $forms->firstWhere('key', $request->query('form'));

        $submissions = Submission::query()
            ->where('status', '!=', Submission::DRAFT)
            ->whereRaw('COALESCE(inspected_at, created_at) BETWEEN ? AND ?', [
                $month->copy()->utc()->format('Y-m-d H:i:s'),
                $month->copy()->endOfMonth()->utc()->format('Y-m-d H:i:s'),
            ])
            ->when($form, fn ($q) => $q->where('form_id', $form->id))
            ->with(['submitter', 'form', 'version', 'findings' => fn ($q) => $q->open()->with(['category', 'createdBy'])])
            ->orderByRaw('COALESCE(inspected_at, created_at)')
            ->get();

        $checkers = $submissions->groupBy('submitter_id')->map(function ($mine) {
            $records = $mine->filter(fn ($s) => $s->findings->isNotEmpty())->values();
            $findings = $records->flatMap->findings;

            return [
                'name' => $mine->first()->submitter?->name ?? '—',
                'total' => $mine->count(),
                'flagged' => $records->count(),
                'findings' => $findings->count(),
                'accuracy' => round(($mine->count() - $records->count()) * 100 / $mine->count(), 1),
                'by_category' => $findings->countBy('category_id')->all(),
                'records' => $records,
            ];
        })->sortBy([['flagged', 'desc'], ['name', 'asc']])->values();

        $used = $checkers->flatMap(fn ($c) => array_keys($c['by_category']))->unique();
        $total = $submissions->count();
        $flagged = $checkers->sum('flagged');

        return [
            'month' => $month,
            'forms' => $forms,
            'form' => $form,
            'checkers' => $checkers,
            'categories' => FindingCategory::ordered()->get()->filter(fn ($c) => $used->contains($c->id))->values(),
            'totals' => [
                'inspections' => $total,
                'flagged' => $flagged,
                'findings' => $checkers->sum('findings'),
                'accuracy' => $total ? round(($total - $flagged) * 100 / $total, 1) : null,
            ],
        ];
    }
}
