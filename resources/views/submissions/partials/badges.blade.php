@php
    $tone = ['draft' => 'bg-soft text-muted', 'submitted' => 'bg-ok/15 text-ok', 'locked' => 'bg-header text-white dark:bg-muted dark:text-canvas'][$submission->status] ?? 'bg-soft';
@endphp
<span class="inline-flex flex-wrap items-center gap-1.5 {{ $class ?? '' }}">
    <span class="tag {{ $tone }}">@if ($submission->isLocked()){!! icon_svg('lock', 'size-3') !!}@endif{{ __('ui.submission.statuses.'.$submission->status) }}</span>
    @if ($submission->has_deviation)<span class="tag bg-bad/15 text-bad">{!! icon_svg('triangle-alert', 'size-3') !!}{{ __('ui.submission.deviation') }}</span>@endif
    @if ($submission->open_findings_count)<span class="tag bg-warn/20">{!! icon_svg('flag', 'size-3 text-warn') !!}{{ __('ui.finding.badge') }}</span>@endif
    @if ($submission->trashed())<span class="tag bg-bad text-white">{{ __('ui.submission.deleted') }}</span>@endif
</span>
