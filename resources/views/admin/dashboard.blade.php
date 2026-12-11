@extends('layouts.app', ['title' => __('admin.nav.dashboard')])

@section('content')
@include('admin._nav')
<div class="flex flex-wrap items-end justify-between gap-3">
    <h1 class="text-3xl sm:text-4xl">{{ __('admin.dashboard.title') }}</h1>
    <a href="{{ route('submissions.excel') }}" class="btn btn-sm">{!! icon_svg('file-spreadsheet', 'size-4') !!}{{ __('admin.dashboard.export') }}</a>
</div>
<p class="mt-2 text-muted">{{ __('admin.dashboard.lead') }}</p>
@if ($pending)
    <a href="{{ route('admin.entra.pending') }}" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-brand-soft px-4 py-2 font-bold">{!! icon_svg('user-plus', 'size-5') !!}{{ trans_choice('admin.entra.badge', $pending, ['count' => $pending]) }}</a>
@endif

<div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="kpi"><b>{{ $kpis['month'] }}</b><span>{{ __('admin.dashboard.kpi.month') }}</span></div>
    <div class="kpi"><b>{{ $kpis['total'] }}</b><span>{{ __('admin.dashboard.kpi.total') }}</span></div>
    <div @class(['kpi', '[&_b]:text-bad' => $kpis['deviations'] > 0])><b>{{ $kpis['rate'] }}%</b><span>{{ __('admin.dashboard.kpi.rate', ['n' => $kpis['deviations']]) }}</span></div>
    <div class="kpi"><b>{{ $kpis['drafts'] }}</b><span>{{ __('admin.dashboard.kpi.drafts') }}</span></div>
</div>

<section class="mt-8">
    <h2 class="text-xl">{{ __('admin.dashboard.last30') }}</h2>
    @php($max = max(1, $days->max('total')))
    <div class="card mt-3 !p-4">
        <div class="flex h-36 items-end gap-[3px]" role="img" aria-label="{{ __('admin.dashboard.last30') }}">
            @foreach ($days as $d)
                <div class="group relative flex h-full flex-1 flex-col justify-end" title="{{ local_date($d['date']) }}: {{ $d['total'] }} / {{ $d['deviations'] }}">
                    @if ($d['total'])
                        <div class="w-full rounded-t bg-bad" style="height: {{ $d['deviations'] / $max * 100 }}%"></div>
                        <div class="w-full bg-brand {{ $d['deviations'] ? '' : 'rounded-t' }}" style="height: {{ ($d['total'] - $d['deviations']) / $max * 100 }}%"></div>
                    @else
                        <div class="h-0.5 w-full rounded bg-line"></div>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="mt-2 flex justify-between text-xs text-muted"><span>{{ local_date($days->first()['date'], 'd/m') }}</span><span class="flex gap-3"><span class="inline-flex items-center gap-1"><i class="size-2.5 rounded-sm bg-brand"></i>{{ __('admin.dashboard.ok') }}</span><span class="inline-flex items-center gap-1"><i class="size-2.5 rounded-sm bg-bad"></i>{{ __('admin.dashboard.with_deviation') }}</span></span><span>{{ local_date($days->last()['date'], 'd/m') }}</span></div>
    </div>
</section>

@if ($sites->isNotEmpty())
<section class="mt-8">
    <h2 class="text-xl">{{ __('admin.dashboard.per_site') }}</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($sites as $s)
            <a href="{{ route('submissions.index', ['site' => $s->site]) }}" class="card-click !p-4">
                <h3 class="truncate text-base">{{ $s->site }}</h3>
                <div class="mt-2 flex gap-4 text-sm text-muted"><span>{{ $s->total }} {{ __('admin.dashboard.inspections') }}</span>
                    @if ($s->deviations)<span class="late">{{ $s->deviations }} {{ __('ui.submission.deviation') }}</span>@endif</div>
            </a>
        @endforeach
    </div>
</section>
@endif

<section class="mt-8 grid gap-3 sm:grid-cols-3">
    <div class="kpi"><b>{{ $kpis['locked'] }}</b><span>{{ __('admin.dashboard.kpi.locked') }}</span></div>
    <a href="{{ route('submissions.index', ['trashed' => 1]) }}" class="kpi"><b>{{ $kpis['deleted'] }}</b><span>{{ __('admin.dashboard.kpi.deleted') }}</span></a>
    <div class="kpi"><b>{{ $kpis['people'] }}</b><span>{{ __('admin.dashboard.kpi.people') }}</span></div>
</section>
@endsection
