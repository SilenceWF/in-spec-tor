@extends('layouts.app', ['title' => __('ui.nav.new')])

@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="text-3xl sm:text-4xl">{{ __('ui.submission.new_title') }}</h1>
    <p class="mt-1 text-muted">{{ __('ui.submission.new_intro') }}</p>

    <div class="mt-5 space-y-3">
        @forelse ($forms as $form)
            <a href="{{ route('submissions.create', $form) }}" class="flex items-center gap-4 rounded-3xl bg-brand p-5 text-on-brand shadow-sm transition active:scale-[0.99] sm:p-6">
                <span class="inline-flex size-14 shrink-0 items-center justify-center rounded-2xl bg-black/10">{!! icon_svg($form->definition()->icon(), 'size-8') !!}</span>
                <span class="min-w-0 flex-1">
                    <span class="block text-xl font-extrabold leading-tight">{{ $form->label() }}</span>
                    <span class="mt-0.5 block text-sm opacity-80">{{ ($code = $form->definition()->recordCode()) ? $code.' · ' : '' }}{{ loc($form->definition()->d['description'] ?? null) ?: __('ui.home.start') }}</span>
                </span>
                {!! icon_svg('arrow-right', 'size-6 shrink-0') !!}
            </a>
        @empty
            <div class="card text-center text-muted">{{ __('ui.home.no_forms') }}</div>
        @endforelse
    </div>
</div>
@endsection
