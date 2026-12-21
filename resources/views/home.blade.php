@extends('layouts.app', ['title' => __('ui.nav.home')])

@section('content')
@php($me = auth()->user())
<div class="mx-auto max-w-4xl">
    <p class="eyebrow">{{ __('ui.roles.'.$me->role) }}</p>
    <h1 class="mt-1 text-3xl sm:text-4xl">{{ __('ui.home.hello', ['name' => \Illuminate\Support\Str::of($me->name)->before(' ')]) }}</h1>

    {{-- The one thing most people come here to do. --}}
    @foreach ($forms as $form)
        <a href="{{ route('submissions.create', $form) }}" class="mt-5 flex items-center gap-4 rounded-3xl bg-brand p-5 text-on-brand shadow-sm transition active:scale-[0.99] sm:p-6">
            <span class="inline-flex size-14 shrink-0 items-center justify-center rounded-2xl bg-black/10">{!! icon_svg($form->definition()->icon(), 'size-8') !!}</span>
            <span class="min-w-0 flex-1">
                <span class="block text-xl font-extrabold leading-tight">{{ $form->label() }}</span>
                <span class="mt-0.5 block text-sm opacity-80">{{ loc($form->definition()->d['description'] ?? null) ?: __('ui.home.start') }}</span>
            </span>
            {!! icon_svg('arrow-right', 'size-6 shrink-0') !!}
        </a>
    @endforeach
    @if ($me->canCreateSubmissions() && $forms->isEmpty())
        <div class="card mt-5 text-center text-muted">{{ __('ui.home.no_forms') }}</div>
    @endif

    @if ($drafts->isNotEmpty())
        <section class="mt-8">
            <h2 class="eyebrow mb-2">{{ __('ui.home.drafts') }}</h2>
            <div class="space-y-2.5">@foreach ($drafts as $submission)@include('submissions.partials.card')@endforeach</div>
        </section>
    @endif

    <section class="mt-8 grid grid-cols-3 gap-2.5">
        <div class="kpi"><b>{{ $counts['today'] }}</b><span>{{ __('ui.home.today') }}</span></div>
        <div class="kpi"><b>{{ $counts['total'] }}</b><span>{{ $me->seesAllSubmissions() ? __('ui.home.total_all') : __('ui.home.total_mine') }}</span></div>
        <div class="kpi {{ $counts['deviations'] ? '!bg-bad/10' : '' }}"><b class="{{ $counts['deviations'] ? 'text-bad' : '' }}">{{ $counts['deviations'] }}</b><span>{{ __('ui.home.deviations') }}</span></div>
    </section>

    <section class="mt-8">
        <div class="mb-2 flex items-center justify-between"><h2 class="eyebrow">{{ __('ui.home.recent') }}</h2><a href="{{ route('submissions.index') }}" class="text-sm font-bold text-muted hover:text-ink">{{ __('ui.home.all') }} →</a></div>
        <div class="space-y-2.5">
            @forelse ($recent as $submission)@include('submissions.partials.card')@empty
                <div class="card text-center text-muted">{{ __('ui.submission.none') }}</div>
            @endforelse
        </div>
    </section>
</div>
@endsection
