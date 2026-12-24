@extends('layouts.app', ['title' => __('admin.nav.finding_categories')])

@section('content')
@include('admin._nav')
<h1 class="text-3xl sm:text-4xl">{{ __('admin.finding_categories.title') }}</h1>
<p class="mt-2 max-w-3xl text-muted">{{ __('admin.finding_categories.lead') }}</p>
@error('name')<p class="mt-3 text-sm font-semibold text-bad">{{ $message }}</p>@enderror

<div class="card mt-6 max-w-3xl divide-y divide-line !p-0">
    @foreach ($categories as $c)
        <form method="POST" action="{{ route('admin.finding-categories.update', $c) }}" class="flex flex-wrap items-center gap-2 p-3">
            @csrf @method('PUT')
            <input name="name" value="{{ $c->name }}" class="field min-w-0 flex-1 basis-48" maxlength="80" required aria-label="{{ __('admin.finding_categories.name') }}">
            <label class="chip"><input type="checkbox" name="is_active" value="1" @checked($c->is_active) class="accent-[var(--brand)]">{{ __('admin.finding_categories.active') }}</label>
            <button class="btn btn-sm">{{ __('ui.save') }}</button>
        </form>
    @endforeach
</div>

<form method="POST" action="{{ route('admin.finding-categories.store') }}" class="card mt-6 max-w-3xl space-y-3">
    @csrf
    <h2 class="text-lg">{{ __('admin.finding_categories.new') }}</h2>
    <div class="flex flex-wrap items-end gap-2">
        <div class="min-w-0 flex-1 basis-48"><label class="label" for="fc-name">{{ __('admin.finding_categories.name') }}</label><input id="fc-name" name="name" class="field" maxlength="80" required></div>
        <button class="btn-primary btn-sm">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.add') }}</button>
    </div>
    <p class="hint">{{ __('admin.finding_categories.hint') }}</p>
</form>
@endsection
