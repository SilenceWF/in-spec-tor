@extends('layouts.app', ['title' => __('builder.new')])

@section('content')
@include('admin._nav')
<a href="{{ route('admin.forms.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('builder.title') }}</a>
<h1 class="mt-2 text-3xl sm:text-4xl">{{ __('builder.new') }}</h1>
<p class="mt-2 max-w-2xl text-muted">{{ __('builder.new_lead') }}</p>

<form method="POST" action="{{ route('admin.forms.store') }}" class="card mt-6 max-w-2xl space-y-5"
    x-data="{ el: @js(old('name_el', '')), key: @js(old('key', '')), touched: {{ old('key') ? 'true' : 'false' }}, slug: window.formKeySlug }"
    x-effect="if (!touched) key = slug(el)">
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="name_el">{{ __('builder.name') }} (ΕΛ) <span class="text-brand">*</span></label>
            <input id="name_el" name="name_el" x-model="el" required maxlength="120" class="field" placeholder="{{ __('builder.name_placeholder') }}">
            @error('name_el')<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="name_en">{{ __('builder.name') }} (EN)</label>
            <input id="name_en" name="name_en" value="{{ old('name_en') }}" maxlength="120" class="field">
        </div>
    </div>
    <div>
        <label class="label" for="key">{{ __('builder.key') }}<span class="hint">{{ __('builder.key_hint') }}</span></label>
        <input id="key" name="key" x-model="key" @input="touched = true" required maxlength="40" pattern="[a-z0-9][a-z0-9_\-]*" class="field font-mono" spellcheck="false" autocapitalize="off">
        @error('key')<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
    </div>
    <fieldset>
        <legend class="label">{{ __('builder.start_from') }}</legend>
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 has-checked:border-brand has-checked:bg-brand/5">
                <input type="radio" name="from" value="" checked class="mt-1 size-4 accent-[var(--brand)]">
                <span><b class="block">{{ __('builder.blank') }}</b><span class="text-sm text-muted">{{ __('builder.blank_hint') }}</span></span>
            </label>
            @foreach ($forms as $f)
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 has-checked:border-brand has-checked:bg-brand/5">
                    <input type="radio" name="from" value="{{ $f->key }}" @checked(old('from') === $f->key) class="mt-1 size-4 accent-[var(--brand)]">
                    <span><b class="block">{{ __('builder.copy_of', ['name' => $f->label()]) }}</b><span class="text-sm text-muted">{{ $f->key }} · v{{ $f->currentVersion?->version }}</span></span>
                </label>
            @endforeach
        </div>
    </fieldset>
    <button class="btn-primary">{!! icon_svg('arrow-right', 'size-4') !!}{{ __('builder.create') }}</button>
</form>
@endsection
