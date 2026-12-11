@extends('layouts.app', ['title' => __('builder.title')])

@section('content')
@include('admin._nav')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-3xl sm:text-4xl">{{ __('builder.title') }}</h1>
        <p class="mt-2 max-w-3xl text-muted">{{ __('builder.lead') }}</p>
    </div>
    <a href="{{ route('admin.forms.create') }}" class="btn-primary">{!! icon_svg('plus', 'size-4') !!}{{ __('builder.new') }}</a>
</div>
<div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @forelse ($forms as $f)
        <a href="{{ route('admin.forms.show', $f) }}" class="card-click block">
            <div class="flex items-center justify-between gap-2 text-[13px] text-muted">
                <span>{{ $f->key }}@if ($f->currentVersion) · v{{ $f->currentVersion->version }}@endif</span>
                <span class="flex flex-wrap justify-end gap-1">
                    @if ($f->hasDraft())<span class="tag bg-brand/15">{{ $f->isPublished() ? __('builder.has_draft') : __('builder.unpublished') }}</span>@endif
                    @if ($f->isPublished())<span @class(['tag', 'bg-ok/15 text-ok' => $f->is_active])>{{ $f->is_active ? __('builder.active') : __('builder.inactive') }}</span>@endif
                </span>
            </div>
            <h2 class="mt-1 text-lg">{{ $f->label() }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('builder.submissions') }}: {{ $f->submissions_count }}</p>
        </a>
    @empty
        <div class="rounded-2xl border border-dashed border-line p-6 text-muted sm:col-span-3">{{ __('builder.none') }}</div>
    @endforelse
</div>
@endsection
