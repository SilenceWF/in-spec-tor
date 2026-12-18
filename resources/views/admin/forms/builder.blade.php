@extends('layouts.app', ['title' => __('builder.editor').' · '.$form->label()])

@php
    $types = [
        'text' => 'type', 'textarea' => 'align-left', 'number' => 'hash', 'date' => 'calendar', 'datetime' => 'calendar-clock',
        'choice' => 'circle-dot', 'multi' => 'list-checks', 'checklist' => 'clipboard-check', 'photos' => 'camera',
        'signature' => 'pen-line', 'user' => 'user-round', 'note' => 'info', 'document' => 'file-text', 'site' => 'map-pin',
    ];
    $typeIcon = fn (string $expr) => collect($types)->map(fn ($icon, $t) => '<span x-show="'.$expr.' === \''.$t.'\'" class="contents">'.icon_svg($icon, 'size-4').'</span>')->implode('');
    $config = [
        'draft' => $draft, 'rev' => (int) $form->draft_rev, 'issues' => $issues, 'published' => $published,
        'openSubmissions' => $openSubmissions,
        'urls' => ['draft' => route('admin.forms.draft', $form), 'preview' => route('admin.forms.preview', $form)],
        'messages' => [
            'locale' => app()->getLocale(),
            'types' => collect(array_keys($types))->mapWithKeys(fn ($t) => [$t => __('builder.types.'.$t)]),
            'option' => __('builder.option'), 'newStep' => __('builder.new_step'),
            'draft' => __('builder.status.draft'), 'savedAt' => __('builder.status.saved'), 'unsaved' => __('builder.status.unsaved'),
            'saving' => __('builder.status.saving'), 'saveError' => __('builder.status.error'), 'conflict' => __('builder.status.conflict'),
            'confirmStep' => __('builder.confirm_step'), 'confirmFieldUsed' => __('builder.confirm_field_used'),
        ],
    ];
@endphp

@section('content')
@include('admin._nav')
<div x-data="formBuilder(@js($config))" class="pb-24">
    {{-- Top bar --}}
    <a href="{{ $form->isPublished() ? route('admin.forms.show', $form) : route('admin.forms.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ $form->isPublished() ? $form->label() : __('builder.title') }}</a>
    <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 text-[13px] text-muted">
                <span class="font-mono">{{ $form->key }}</span>
                @if ($form->isPublished())
                    <span>· {{ __('builder.editing_from', ['v' => $form->currentVersion->version]) }}</span>
                @else
                    <span class="tag bg-brand/15 text-ink">{{ __('builder.unpublished') }}</span>
                @endif
            </div>
            <h1 class="mt-1 truncate text-3xl sm:text-4xl" x-text="tr(d.name) || @js($form->key)">{{ $form->label() }}</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex min-h-9 items-center gap-1.5 text-sm text-muted" role="status" aria-live="polite">
                <span class="size-2 rounded-full" :class="{ 'bg-ok': status === 'saved', 'bg-brand animate-pulse': status === 'saving' || status === 'dirty', 'bg-bad': status === 'error' || status === 'conflict' }"></span>
                <span x-text="statusText"></span>
            </span>
            <button type="button" class="btn btn-sm" @click="showIssues = !showIssues" :class="issues.length ? '!border-bad/50 text-bad' : ''" :aria-expanded="showIssues">
                <span x-show="issues.length" class="contents">{!! icon_svg('triangle-alert', 'size-4') !!}</span>
                <span x-show="!issues.length" class="contents text-ok">{!! icon_svg('circle-check', 'size-4') !!}</span>
                <span x-text="issues.length ? @js(__('builder.issues')).replace(':n', issues.length) : @js(__('builder.no_issues'))"></span>
            </button>
            <button type="button" class="btn btn-sm" @click="openPreview()">{!! icon_svg('eye', 'size-4') !!}{{ __('builder.preview') }}</button>
            <button type="button" class="btn-primary btn-sm" @click="$refs.publishDialog.showModal()" :disabled="status === 'conflict'">{!! icon_svg('rocket', 'size-4') !!}{{ __('builder.publish') }}</button>
        </div>
    </div>

    <div x-show="status === 'conflict'" x-cloak class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl border border-bad/40 bg-bad/10 p-4 text-sm">
        {!! icon_svg('triangle-alert', 'size-5 text-bad') !!}<span class="flex-1">{{ __('builder.conflict_lead') }}</span>
        <button type="button" class="btn btn-sm" @click="window.location.reload()">{{ __('builder.reload') }}</button>
    </div>

    @if ($errors->any())
        <div class="mt-4 rounded-2xl border border-bad/40 bg-bad/10 p-4 text-sm"><ul class="list-disc ps-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    {{-- Problems --}}
    <div x-show="showIssues" x-collapse x-cloak class="mt-4">
        <div class="card !p-4">
            <p x-show="!issues.length" class="text-sm text-ok">{{ __('builder.all_good') }}</p>
            <ul class="divide-y divide-line text-sm">
                <template x-for="(issue, i) in issues" :key="i">
                    <li><button type="button" class="flex w-full items-start gap-2 py-2 text-start hover:text-brand" @click="goTo(issue)">
                        <span class="mt-0.5 shrink-0 text-bad">{!! icon_svg('circle-alert', 'size-4') !!}</span><span x-text="issue.message"></span></button></li>
                </template>
            </ul>
        </div>
    </div>

    {{-- Tabs --}}
    <div class="mt-6 flex gap-1 overflow-x-auto border-b border-line" role="tablist" aria-label="{{ __('builder.editor') }}">
        @foreach (['form' => 'file-text', 'general' => 'settings-2'] as $t => $icon)
            <button type="button" role="tab" :aria-selected="tab === '{{ $t }}'" @click="tab = '{{ $t }}'; sel = null"
                class="-mb-px inline-flex min-h-11 shrink-0 items-center gap-2 border-b-[3px] px-3 text-[15px] font-bold transition"
                :class="tab === '{{ $t }}' ? 'border-brand text-ink' : 'border-transparent text-muted hover:text-ink'">
                {!! icon_svg($icon, 'size-4') !!}{{ __('builder.tabs.'.$t) }}
                <span x-show="{{ $t === 'form' ? "issuesAt('steps').length" : 'generalIssues.length' }}" class="size-2 rounded-full bg-bad"></span>
            </button>
        @endforeach
    </div>

    @include('admin.forms.builder.form')
    @include('admin.forms.builder.general')

    {{-- Preview --}}
    <div x-show="preview.open" x-cloak class="fixed inset-0 z-50 flex justify-end bg-black/40" @keydown.escape.window="preview.open = false" @click.self="preview.open = false">
        <div class="h-full w-full max-w-3xl overflow-y-auto bg-canvas p-4 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-labelledby="preview-title" x-transition:enter="transition" x-transition:enter-start="translate-x-8 opacity-0">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="eyebrow">{{ __('builder.preview') }}</p>
                    <h2 id="preview-title" class="text-2xl" x-text="tr(d.name)"></h2>
                </div>
                <button type="button" class="icon-btn" @click="preview.open = false" aria-label="{{ __('ui.close') }}">{!! icon_svg('x', 'size-5') !!}</button>
            </div>
            <p class="mt-2 rounded-xl bg-soft px-3 py-2 text-sm text-muted">{{ __('builder.preview_lead') }}</p>
            <p x-show="preview.loading" class="mt-6 text-muted">…</p>
            <div x-html="preview.html"></div>
        </div>
    </div>

    {{-- Publish --}}
    <dialog x-ref="publishDialog" class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-2xl border border-line bg-surface p-0 text-ink backdrop:bg-black/40">
        <form method="POST" action="{{ route('admin.forms.publish', $form) }}" class="p-5 sm:p-6" @submit.prevent="publish($el)">
            @csrf
            <h2 class="text-2xl">{{ __('builder.publish_title') }}</h2>
            <template x-if="issues.length">
                <p class="mt-3 rounded-xl border border-bad/40 bg-bad/10 p-3 text-sm" x-text="@js(__('builder.publish_blocked')).replace(':n', issues.length)"></p>
            </template>
            @if ($form->isPublished())
                <p class="mt-2 text-muted">{{ __('builder.publish_lead', ['v' => $form->currentVersion->version + 1]) }}</p>
                <ul class="mt-3 space-y-1 text-sm" x-show="changes">
                    <li x-show="changes?.fieldsAdded">+ <span x-text="changes?.fieldsAdded"></span> {{ __('builder.changes.fields_added') }}</li>
                    <li x-show="changes?.fieldsRemoved">− <span x-text="changes?.fieldsRemoved"></span> {{ __('builder.changes.fields_removed') }}</li>
                </ul>
                @if ($openSubmissions)
                    <p class="mt-3 rounded-xl bg-soft p-3 text-sm">{{ trans_choice('builder.open_submissions', $openSubmissions, ['n' => $openSubmissions, 'v' => $form->currentVersion->version]) }}</p>
                @endif
            @else
                <p class="mt-2 text-muted">{{ __('builder.publish_first') }}</p>
                <label class="mt-3 flex items-center gap-2 font-semibold"><input type="checkbox" name="activate" value="1" checked class="size-4 accent-[var(--brand)]">{{ __('builder.activate_now') }}</label>
            @endif
            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <button type="button" class="btn btn-sm" @click="$refs.publishDialog.close()">{{ __('ui.cancel') }}</button>
                <button class="btn-primary btn-sm" :disabled="publishing || issues.length > 0">{!! icon_svg('rocket', 'size-4') !!}{{ __('builder.publish') }}</button>
            </div>
        </form>
    </dialog>

    {{-- Discard (a published form only: an unpublished one has nothing to go back to) --}}
    @if ($form->isPublished())
        <div class="mt-10 flex flex-wrap items-center gap-3 border-t border-line pt-5 text-sm text-muted">
            <span>{{ __('builder.discard_lead') }}</span>
            <form method="POST" action="{{ route('admin.forms.discard', $form) }}" onsubmit="return confirm(@js(__('builder.confirm_discard')))">@csrf @method('DELETE')
                <button class="btn-danger btn-sm" @click="status = 'saved'">{!! icon_svg('undo-2', 'size-4') !!}{{ __('builder.discard') }}</button></form>
        </div>
    @endif
</div>
@endsection
