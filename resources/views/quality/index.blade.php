@extends('layouts.app', ['title' => __('ui.quality.title')])

@section('content')
<div class="mx-auto max-w-4xl">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-3xl sm:text-4xl">{{ __('ui.quality.title') }}</h1>
        <a href="{{ route('quality.excel', ['month' => $month->format('Y-m'), 'form' => $form?->key]) }}" class="btn btn-sm">{!! icon_svg('file-spreadsheet', 'size-4') !!}Excel</a>
    </div>
    <p class="mt-2 text-muted">{{ __('ui.quality.lead') }}</p>

    <form method="GET" class="card mt-4 flex flex-wrap items-end gap-3 !p-4">
        <label class="min-w-0 flex-1 basis-40"><span class="label">{{ __('ui.quality.month') }}</span><input type="month" name="month" value="{{ $month->format('Y-m') }}" class="field"></label>
        @if ($forms->count() > 1)
            <label class="min-w-0 flex-1 basis-48"><span class="label">{{ __('ui.submission.form') }}</span>
                <select name="form" class="field"><option value="">{{ __('ui.quality.all_forms') }}</option>
                    @foreach ($forms as $f)<option value="{{ $f->key }}" @selected($form?->id === $f->id)>{{ $f->label() }}</option>@endforeach
                </select></label>
        @endif
        <button class="btn-primary w-full sm:w-auto">{{ __('ui.quality.show') }}</button>
    </form>

    <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach (['inspections' => $totals['inspections'], 'flagged' => $totals['flagged'], 'findings' => $totals['findings'], 'accuracy' => $totals['accuracy'] === null ? '—' : $totals['accuracy'].'%'] as $key => $value)
            <div class="card !p-4"><dt class="text-sm font-bold text-muted">{{ __('ui.quality.'.$key) }}</dt><dd class="text-3xl font-extrabold">{{ $value }}</dd></div>
        @endforeach
    </dl>

    <div class="mt-4 space-y-3">
        @forelse ($checkers as $c)
            <section class="card !p-4">
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <h2 class="text-lg font-extrabold">{{ $c['name'] }}</h2>
                    <p class="text-2xl font-extrabold {{ $c['flagged'] ? 'text-bad' : 'text-ok' }}">{{ $c['accuracy'] }}%</p>
                </div>
                <p class="mt-1 text-sm text-muted">{{ __('ui.quality.inspections') }}: <b class="text-ink">{{ $c['total'] }}</b> · {{ __('ui.quality.flagged') }}: <b class="text-ink">{{ $c['flagged'] }}</b> · {{ __('ui.quality.findings') }}: <b class="text-ink">{{ $c['findings'] }}</b></p>
                @if ($c['findings'])
                    <p class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($categories as $cat)
                            @if ($n = $c['by_category'][$cat->id] ?? 0)<span class="tag bg-warn/20">{{ $cat->name }}: {{ $n }}</span>@endif
                        @endforeach
                    </p>
                    <details class="mt-2">
                        <summary class="flex min-h-11 cursor-pointer items-center font-bold">{{ __('ui.quality.records') }} ({{ $c['flagged'] }})</summary>
                        <ul class="divide-y divide-line border-t border-line">
                            @foreach ($c['records'] as $s)
                                <li>
                                    <a href="{{ route('submissions.show', $s) }}" class="block py-2.5 hover:bg-soft">
                                        <p class="flex flex-wrap items-baseline gap-x-2.5"><span class="font-mono text-xs font-bold text-muted">{{ $s->reference }}</span>@if ($doc = $s->documentNumber())<span class="font-extrabold">{{ $doc }}</span>@endif<span class="text-xs text-muted">{{ local_dt($s->inspected_at ?? $s->created_at) }}</span></p>
                                        @foreach ($s->findings as $f)<p class="text-sm"><b>{{ $f->category->name }}:</b> {{ $f->note }}</p>@endforeach
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @empty
            <p class="card text-muted">{{ __('ui.quality.none') }}</p>
        @endforelse
    </div>
    <p class="hint mt-4">{{ __('ui.quality.caveat') }}</p>
</div>
@endsection
