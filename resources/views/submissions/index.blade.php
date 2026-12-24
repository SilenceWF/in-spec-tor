@extends('layouts.app', ['title' => __('ui.nav.submissions')])

@section('content')
@php
    $me = auth()->user();
    $active = collect($filters)->filter(fn ($v) => filled($v))->count();
@endphp
<div class="mx-auto max-w-4xl">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-3xl sm:text-4xl">{{ $me->seesAllSubmissions() ? __('ui.nav.submissions') : __('ui.nav.mine') }}</h1>
        <div class="flex flex-wrap gap-2">
            @if ($me->seesAllSubmissions())
                <a href="{{ route('submissions.excel', request()->query()) }}" class="btn btn-sm">{!! icon_svg('file-spreadsheet', 'size-4') !!}Excel</a>
            @endif
        </div>
    </div>

    {{-- One tab per form (Loading | Receiving); reviewers and admins also get "All". Filters stay when switching. --}}
    @if ($forms->count() > 1)
        @php
            $tabs = $forms->map(fn ($f) => ['key' => $f->key, 'label' => $f->label(), 'n' => $tabCounts[$f->id] ?? 0]);
            if ($me->seesAllSubmissions()) {
                $tabs->push(['key' => 'all', 'label' => __('ui.submission.all_forms'), 'n' => $tabCounts->sum()]);
            }
            $current = $selected?->key ?? 'all';
        @endphp
        <nav class="-mx-4 mt-4 flex gap-1.5 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0" aria-label="{{ __('ui.submission.form') }}">
            @foreach ($tabs as $t)
                <a href="{{ route('submissions.index', ['form' => $t['key']] + request()->except('form', 'page')) }}" @class(['flex min-h-11 shrink-0 items-center gap-2 rounded-xl border px-4 font-bold', 'border-brand bg-brand text-on-brand' => $current === $t['key'], 'border-line bg-surface text-muted hover:text-ink' => $current !== $t['key']]) @if ($current === $t['key']) aria-current="page" @endif>
                    {{ $t['label'] }}<span class="rounded-full bg-black/10 px-2 text-xs leading-5">{{ $t['n'] }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    {{-- Filters: a sheet that opens on phones, always visible from tablets up. --}}
    <form method="GET" class="mt-4" x-data="{ open: {{ $active ? 'true' : 'false' }} }">
        @if (request()->filled('form'))<input type="hidden" name="form" value="{{ request('form') }}">@endif
        <div class="flex gap-2">
            <label class="relative flex-1">
                <span class="sr-only">{{ __('ui.submission.search') }}</span>
                <span class="pointer-events-none absolute start-3.5 top-1/2 -translate-y-1/2 text-muted">{!! icon_svg('search', 'size-4') !!}</span>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('ui.submission.search') }}" class="field ps-10" enterkeyhint="search">
            </label>
            <button type="button" class="btn relative" @click="open = !open" :aria-expanded="open">{!! icon_svg('sliders-horizontal', 'size-4') !!}<span class="hidden sm:inline">{{ __('ui.submission.filters') }}</span>
                @if ($active)<span class="absolute -end-1 -top-1 min-w-5 rounded-full bg-brand px-1 text-center text-[11px] leading-5 font-extrabold text-on-brand">{{ $active }}</span>@endif</button>
        </div>
        <div x-show="open" x-collapse x-cloak>
            <div class="card mt-3 grid gap-3 !p-4 sm:grid-cols-2">
                <label><span class="label">{{ __('ui.submission.status') }}</span>
                    <select name="status" class="field"><option value="">—</option>
                        @foreach (\App\Models\Submission::STATUSES as $s)@if ($s !== 'draft' || ! $me->hasRole('reviewer'))<option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ __('ui.submission.statuses.'.$s) }}</option>@endif @endforeach
                    </select></label>
                @if ($sites->isNotEmpty())
                    <label><span class="label">{{ __('ui.submission.site') }}</span>
                        <select name="site" class="field"><option value="">—</option>@foreach ($sites as $s)<option @selected(($filters['site'] ?? '') === $s)>{{ $s }}</option>@endforeach</select></label>
                @endif
                <label><span class="label">{{ __('ui.submission.from') }}</span><input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="field"></label>
                <label><span class="label">{{ __('ui.submission.to') }}</span><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="field"></label>
                @if ($submitters->isNotEmpty())
                    <label><span class="label">{{ __('ui.submission.submitter') }}</span>
                        <select name="submitter" class="field"><option value="">—</option>@foreach ($submitters as $u)<option value="{{ $u->id }}" @selected((string) ($filters['submitter'] ?? '') === (string) $u->id)>{{ $u->name }}</option>@endforeach</select></label>
                @endif
                <div class="flex flex-col justify-end gap-2">
                    <label class="flex min-h-11 items-center gap-2.5 font-semibold"><input type="checkbox" name="deviation" value="1" @checked(! empty($filters['deviation'])) class="size-5 accent-[var(--brand)]">{{ __('ui.submission.only_deviations') }}</label>
                    <label class="flex min-h-11 items-center gap-2.5 font-semibold"><input type="checkbox" name="finding" value="1" @checked(! empty($filters['finding'])) class="size-5 accent-[var(--brand)]">{{ __('ui.finding.only') }}</label>
                    @if ($me->isAdmin())<label class="flex min-h-11 items-center gap-2.5 font-semibold"><input type="checkbox" name="trashed" value="1" @checked(! empty($filters['trashed'])) class="size-5 accent-[var(--brand)]">{{ __('ui.submission.show_deleted') }}</label>@endif
                </div>
                <div class="flex gap-2 sm:col-span-2">
                    <button class="btn-primary flex-1">{{ __('ui.submission.apply') }}</button>
                    @if ($active)<a href="{{ route('submissions.index', array_filter(['form' => request('form')])) }}" class="btn">{{ __('ui.submission.reset') }}</a>@endif
                </div>
            </div>
        </div>
    </form>

    <div class="mt-4 space-y-2.5">
        @forelse ($submissions as $submission)
            @include('submissions.partials.card')
        @empty
            <div class="card text-center text-muted">{{ __('ui.submission.none') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $submissions->links() }}</div>
</div>
@endsection
