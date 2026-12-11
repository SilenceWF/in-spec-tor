@extends('layouts.app', ['title' => $submission ? $submission->reference : $def->name()])

@section('content')
<div class="mx-auto max-w-3xl">
    <a href="{{ $submission ? route('submissions.show', $submission) : route('home') }}" class="inline-flex min-h-9 items-center text-sm font-bold text-muted hover:text-ink">← {{ $submission ? $submission->reference : __('ui.nav.home') }}</a>
    <div class="mt-1 flex flex-wrap items-center gap-2">
        <h1 class="text-2xl sm:text-4xl">{{ $def->name() }}</h1>
        @if ($submission)<span class="tag font-mono">{{ $submission->reference }}</span>@endif
    </div>
    @if ($submission && $submission->isDraft())
        <p class="mt-1 text-sm text-muted">{{ __('ui.submission.draft_lead') }}</p>
    @elseif ($submission)
        <p class="mt-1 text-sm text-muted">{{ __('ui.submission.edit_lead', ['n' => $submission->revision + 1]) }}</p>
    @else
        <p class="mt-1 text-sm text-muted">{{ $def->description() ?: __('ui.submission.new_lead') }}</p>
    @endif

    @include('submissions.partials.form-body')
</div>
@endsection
