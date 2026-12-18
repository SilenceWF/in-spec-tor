@extends('layouts.app', ['title' => __('admin.nav.sites')])

@section('content')
@include('admin._nav')
<h1 class="text-3xl sm:text-4xl">{{ __('admin.sites.title') }}</h1>
<p class="mt-2 max-w-3xl text-muted">{{ __('admin.sites.lead') }}</p>
@error('code')<p class="mt-3 text-sm font-semibold text-bad">{{ $message }}</p>@enderror

<div class="card mt-6 divide-y divide-line !p-0">
    @forelse ($sites as $s)
        <form method="POST" action="{{ route('admin.sites.update', $s) }}" class="flex flex-wrap items-center gap-2 p-3">
            @csrf @method('PUT')
            <input name="code" value="{{ $s->code }}" class="field !w-28 font-mono font-bold uppercase" maxlength="12" aria-label="{{ __('admin.sites.code') }}">
            <input name="name" value="{{ $s->name }}" class="field min-w-0 flex-1 basis-48" maxlength="80" aria-label="{{ __('admin.sites.name') }}">
            <label class="chip"><input type="checkbox" name="is_active" value="1" @checked($s->is_active) class="accent-[var(--brand)]">{{ __('admin.sites.active') }}</label>
            <button class="btn btn-sm">{{ __('ui.save') }}</button>
        </form>
    @empty
        <p class="p-4 text-muted">{{ __('admin.sites.none') }}</p>
    @endforelse
</div>

<form method="POST" action="{{ route('admin.sites.store') }}" class="card mt-6 max-w-3xl space-y-3">
    @csrf
    <h2 class="text-lg">{{ __('admin.sites.new') }}</h2>
    <div class="flex flex-wrap items-end gap-2">
        <div><label class="label" for="s-code">{{ __('admin.sites.code') }}</label><input id="s-code" name="code" class="field !w-28 font-mono font-bold uppercase" maxlength="12" required placeholder="Ν25"></div>
        <div class="min-w-0 flex-1 basis-48"><label class="label" for="s-name">{{ __('admin.sites.name') }}</label><input id="s-name" name="name" class="field" maxlength="80" required></div>
        <button class="btn-primary btn-sm">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.add') }}</button>
    </div>
    <p class="hint">{{ __('admin.sites.code_hint') }}</p>
</form>
@endsection
