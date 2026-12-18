@extends('layouts.app', ['title' => __('ui.profile.title')])

@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="text-2xl sm:text-4xl">{{ __('ui.profile.title') }}</h1>
    <p class="mt-1 text-muted">{{ __('ui.profile.lead') }}</p>

    <section class="card mt-5" x-data="profileSignature()">
        <h2 class="text-lg font-extrabold">{{ __('ui.profile.signature') }}</h2>

        @if ($saved)
            <div class="mt-3 rounded-xl border border-line bg-white p-3">
                <img src="{{ route('profile.signature') }}?v={{ $savedAt?->timestamp }}" alt="{{ __('ui.profile.saved_signature') }}" class="h-28 max-w-full object-contain">
            </div>
            <p class="mt-1.5 text-sm text-muted">{{ __('ui.profile.saved_at', ['date' => local_dt($savedAt)]) }}</p>
        @else
            <p class="mt-2 rounded-xl bg-soft p-3 text-sm text-muted">{{ __('ui.profile.none') }}</p>
        @endif

        @error('signature')<p class="mt-3 text-sm font-semibold text-bad">{{ $message }}</p>@enderror

        <div class="mt-5 border-t border-line pt-4">
            <p class="font-bold">{{ $saved ? __('ui.profile.replace') : __('ui.profile.add') }}</p>
            <div class="mt-3 flex gap-2" role="tablist">
                <button type="button" class="chip !min-h-11 !px-4" :class="mode === 'draw' && '!border-header !bg-header !text-white'" @click="mode = 'draw'; $nextTick(() => fit())">{{ __('ui.profile.draw') }}</button>
                <button type="button" class="chip !min-h-11 !px-4" :class="mode === 'upload' && '!border-header !bg-header !text-white'" @click="mode = 'upload'">{{ __('ui.profile.upload') }}</button>
            </div>

            <form method="POST" action="{{ route('profile.signature.store') }}" enctype="multipart/form-data" class="mt-3" @submit="beforeSubmit($event)">
                @csrf
                <div x-show="mode === 'draw'">
                    <canvas x-ref="pad" class="sig-pad" aria-label="{{ __('ui.profile.signature') }}"
                        @pointerdown.prevent="start($event)" @pointermove.prevent="move($event)" @pointerup="end()" @pointercancel="end()" @pointerleave="end()"></canvas>
                    <div class="mt-1.5 flex items-center justify-between text-sm text-muted">
                        <span>{{ __('ui.submission.sign_here') }}</span>
                        <button type="button" class="btn btn-sm" @click="clear()">{{ __('ui.submission.clear') }}</button>
                    </div>
                    <input type="hidden" name="drawn" :value="drawn">
                </div>
                <div x-show="mode === 'upload'" x-cloak>
                    <input type="file" name="upload" accept="image/png,image/jpeg,image/webp" class="field !py-2.5" :disabled="mode !== 'upload'">
                    <p class="mt-1.5 text-sm text-muted">{{ __('ui.profile.upload_hint') }}</p>
                </div>
                <button class="btn-primary mt-4">{!! icon_svg('save', 'size-4') !!}{{ __('ui.profile.save') }}</button>
            </form>
        </div>

        @if ($saved)
            <form method="POST" action="{{ route('profile.signature.destroy') }}" class="mt-4 border-t border-line pt-4" onsubmit="return confirm(@js(__('ui.profile.confirm_remove')))">@csrf @method('DELETE')
                <button class="btn-danger btn-sm">{!! icon_svg('trash-2', 'size-4') !!}{{ __('ui.profile.remove') }}</button>
            </form>
        @endif

        <p class="mt-4 rounded-xl bg-soft p-3 text-sm leading-relaxed text-muted">{{ __('ui.profile.privacy') }}</p>
    </section>
</div>
@endsection
