@extends('layouts.app', ['title' => $submission->reference])

@section('content')
@php
    $me = auth()->user();
    $canEdit = ! $revision && $me->can('update', $submission);
    $docKey = $def->documentField();
    $docNumber = $docKey ? ($answers[$docKey] ?? null) : null;
    // Start the next document of the same vehicle from this one (vehicle details and vehicle checks come along).
    $canNext = ! $revision && ! $submission->trashed() && ! $submission->isDraft() && $me->canCreateSubmissions()
        && ($me->isAdmin() || $submission->submitter_id === $me->id) && $submission->form?->is_active && $submission->form?->isPublished()
        && collect($submission->form->definition()->fields())->contains(fn ($f) => ! empty($f['carry']));
@endphp
<div class="mx-auto max-w-3xl">
    <a href="{{ route('submissions.index') }}" class="inline-flex min-h-9 items-center text-sm font-bold text-muted hover:text-ink">← {{ $me->seesAllSubmissions() ? __('ui.nav.submissions') : __('ui.nav.mine') }}</a>

    <div class="mt-1 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <span class="font-mono text-sm font-bold text-muted">{{ $submission->reference }}</span>
                @if ($code = $submission->formCode())<span class="tag">{{ $code }}</span>@endif
                @if ($docNumber)<span class="text-line">|</span><span class="eyebrow">{{ loc($def->field($docKey)['label']) }}</span><span class="text-3xl font-extrabold tracking-wide sm:text-5xl">{{ $docNumber }}</span>@endif
            </p>
            <h1 class="mt-1 text-2xl sm:text-4xl">{{ $submission->title ?: $def->name() }}</h1>
            @include('submissions.partials.badges', ['class' => 'mt-2'])
        </div>
    </div>

    @if ($revision)
        <div class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl border border-warn/40 bg-warn/10 p-3.5 text-sm">
            {!! icon_svg('history', 'size-5 shrink-0 text-warn') !!}
            <span class="flex-1">{{ __('ui.submission.viewing_revision', ['n' => $revision->number, 'date' => local_dt($revision->created_at), 'name' => $revision->actor?->name ?? '—']) }}</span>
            <a href="{{ route('submissions.show', $submission) }}" class="btn btn-sm">{{ __('ui.submission.current_version') }}</a>
        </div>
    @endif
    @if ($submission->trashed())
        <div class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl border border-bad/40 bg-bad/10 p-3.5 text-sm text-bad">
            {!! icon_svg('trash-2', 'size-5 shrink-0') !!}<span class="flex-1 font-semibold">{{ __('ui.submission.deleted_banner', ['date' => local_dt($submission->deleted_at)]) }}</span>
            @can('restore', $submission)
                <form method="POST" action="{{ route('submissions.restore', $submission->reference) }}">@csrf<button class="btn btn-sm">{!! icon_svg('undo-2', 'size-4') !!}{{ __('ui.submission.restore') }}</button></form>
            @endcan
        </div>
    @elseif ($submission->isLocked() && ! $revision)
        <div class="mt-4 flex items-center gap-3 rounded-2xl border border-line bg-soft p-3.5 text-sm">
            {!! icon_svg('lock', 'size-5 shrink-0') !!}<span>{{ __($submission->lock_reason === 'review' ? 'ui.submission.locked_by_review' : 'ui.submission.locked_banner', ['date' => local_dt($submission->locked_at), 'name' => $submission->lockedBy?->name ?? '—']) }}</span>
        </div>
    @elseif ($submission->isDraft() && ! $revision)
        <div class="mt-4 flex items-center gap-3 rounded-2xl border border-line bg-soft p-3.5 text-sm">{!! icon_svg('pencil-line', 'size-5 shrink-0') !!}<span>{{ __('ui.submission.draft_banner') }}</span></div>
    @endif

    {{-- Actions: only what this person may do (the server checks again). --}}
    @if (! $revision)
        <div class="mt-4 flex flex-wrap gap-2">
            @if ($canEdit)<a href="{{ route('submissions.edit', $submission) }}" class="btn-primary">{!! icon_svg('pencil', 'size-4') !!}{{ $submission->isDraft() ? __('ui.submission.continue') : __('ui.submission.edit') }}</a>@endif
            @if ($canNext)<form method="POST" action="{{ route('submissions.next', $submission) }}" class="w-full sm:w-auto">@csrf<button class="btn w-full !whitespace-normal !py-2 text-center leading-tight">{!! icon_svg('copy-plus', 'size-4 shrink-0') !!}{{ __('ui.submission.next_document') }}</button></form>@endif
            @can('export', $submission)<a href="{{ route('submissions.pdf', $submission) }}" class="btn">{!! icon_svg('file-down', 'size-4') !!}PDF</a>@endcan
            @can('lock', $submission)
                @if (! $submission->trashed() && ! $submission->isDraft())
                    @if ($submission->isLocked())
                        <form method="POST" action="{{ route('submissions.unlock', $submission) }}">@csrf<button class="btn">{!! icon_svg('lock-open', 'size-4') !!}{{ __('ui.submission.unlock') }}</button></form>
                    @else
                        <form method="POST" action="{{ route('submissions.lock', $submission) }}">@csrf<button class="btn">{!! icon_svg('lock', 'size-4') !!}{{ __('ui.submission.lock') }}</button></form>
                    @endif
                @endif
            @endcan
            @can('delete', $submission)
                @unless ($submission->trashed())
                    <form method="POST" action="{{ route('submissions.destroy', $submission) }}" onsubmit="return confirm(@js(__('ui.submission.confirm_delete', ['reference' => $submission->reference])))">@csrf @method('DELETE')
                        <button class="btn-danger">{!! icon_svg('trash-2', 'size-4') !!}{{ __('ui.submission.delete') }}</button></form>
                @endunless
            @endcan
        </div>
    @endif

    @if (! $revision)
        @include('submissions.partials.findings')
    @endif

    {{-- Meta --}}
    <dl class="card mt-5 grid gap-x-6 gap-y-3 !p-4 text-sm sm:grid-cols-2">
        <div><dt class="text-muted">{{ __('ui.submission.submitter') }}</dt><dd class="font-bold">{{ $submission->submitter?->name ?? '—' }}</dd></div>
        <div><dt class="text-muted">{{ __('ui.submission.created') }}</dt><dd class="font-bold">{{ local_dt($submission->created_at) }}</dd></div>
        <div><dt class="text-muted">{{ __('ui.submission.submitted_at') }}</dt><dd class="font-bold">{{ local_dt($submission->submitted_at) }}</dd></div>
        <div><dt class="text-muted">{{ __('ui.submission.revision') }}</dt><dd class="font-bold">{{ $revision ? $revision->number : $submission->revision }}</dd></div>
    </dl>

    {{-- Answers, exactly as the form was filled in (read-only) --}}
    @foreach ($def->steps() as $step)
        @php($rows = collect($step['fields'])->filter(fn ($f) => $def->applies($f, $answers) || $f['type'] === 'note'))
        @if ($rows->isNotEmpty())
        <section class="mt-6">
            <h2 class="eyebrow mb-2">{{ loc($step['name']) }}</h2>
            <div class="card divide-y divide-line !p-0">
                @foreach ($rows as $f)
                    @php($k = $f['key'])
                    @if ($f['type'] === 'note')
                        @continue
                    @elseif ($f['type'] === 'checklist')
                        <div class="p-4">
                            <p class="mb-2 flex flex-wrap items-center gap-2 font-bold">{{ loc($f['label']) }}
                                @if ($def->isFlagged($f, $answers))<span class="tag bg-bad/15 text-bad">{{ __('ui.submission.deviation') }}</span>@endif
                                @if ($m = ($answers['_meta']['methods'][$k] ?? null))<span class="tag bg-soft text-muted">{{ __('ui.submission.method_'.$m) }}</span>@endif
                                @if ($reused = ($answers['_meta']['reused'][$k] ?? null))<span class="tag bg-soft text-muted">{{ __('ui.submission.reused_from', ['reference' => $reused]) }}</span>@endif</p>
                            <ol class="divide-y divide-line">
                                @foreach ($f['items'] as $n => $item)
                                    @php($v = $answers[$k][$item['key']] ?? null)
                                    <li class="flex items-start gap-3 py-2.5">
                                        <span class="mt-px inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-soft text-xs font-extrabold text-muted">{{ $item['n'] ?? $n + 1 }}</span>
                                        <span class="flex-1 text-[15px] leading-snug">{{ loc($item['label']) }}</span>
                                        <span class="tag shrink-0 {{ ['yes' => 'bg-ok/15 text-ok', 'no' => 'bg-bad text-white', 'na' => 'bg-soft text-muted'][$v] ?? 'bg-soft text-muted' }}">{{ \App\Forms\Definition::checkLabel($v) }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @elseif ($f['type'] === 'photos')
                        @php($list = $photos[$k] ?? collect())
                        <div class="p-4">
                            <p class="mb-2 font-bold">{{ loc($f['label']) }}</p>
                            @if ($list->isEmpty())<p class="text-muted">—</p>@else
                                <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                                    @foreach ($list as $a)
                                        <div class="relative">
                                            <a href="{{ route('attachments.show', $a) }}" target="_blank" rel="noopener" class="block aspect-square overflow-hidden rounded-xl border border-line"><img src="{{ route('attachments.show', $a) }}" alt="{{ $a->name }}" loading="lazy" class="size-full object-cover"></a>
                                            @can('administer', $submission)
                                                @if (! $revision)
                                                    <form method="POST" action="{{ route('attachments.destroy', $a) }}" class="absolute end-1 top-1" onsubmit="return confirm(@js(__('ui.submission.confirm_photo_delete')))">@csrf @method('DELETE')
                                                        <button class="inline-flex size-8 items-center justify-center rounded-full bg-black/60 text-white" aria-label="{{ __('ui.submission.delete') }}">{!! icon_svg('x', 'size-4') !!}</button></form>
                                                @endif
                                            @endcan
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @elseif ($f['type'] === 'signature')
                        <div class="p-4">
                            <p class="mb-2 font-bold">{{ loc($f['label']) }}</p>
                            @if (! empty($answers[$k]) && ($att = $submission->attachments->firstWhere('id', $answers[$k])))
                                <img src="{{ route('attachments.show', $att) }}" alt="{{ loc($f['label']) }}" class="h-24 max-w-full rounded-lg border border-line bg-white object-contain p-1">
                                @if ($src = ($answers['_meta']['signatures'][$k] ?? null))<p class="mt-1.5 text-xs text-muted">{{ __('ui.submission.sig_'.$src) }}</p>@endif
                            @else<p class="text-muted">—</p>@endif
                        </div>
                    @else
                        @php($value = $def->display($f, $answers[$k] ?? null))
                        <div class="grid gap-1 p-4 sm:grid-cols-[14rem_1fr] sm:gap-4">
                            <dt class="text-sm font-bold text-muted">{{ loc($f['label']) }}</dt>
                            <dd class="pre-line {{ $f['required_when_flagged'] && $value !== '' ? 'rounded-xl bg-bad/10 p-3' : '' }}">
                                @if ($f['type'] === 'number' && $f['max'] !== null && $value !== '')
                                    <span @class(['font-bold text-bad' => $def->isOverLimit($f, $answers)])>{{ $value }}</span> <span class="text-sm text-muted">({{ $def->limitText($f) }})</span>
                                @else{{ $value !== '' ? $value : '—' }}@endif
                            </dd>
                        </div>
                    @endif
                @endforeach
            </div>
        </section>
        @endif
    @endforeach

    @if ($def->recordFooter())
        <p class="pre-line mt-5 rounded-2xl bg-soft p-4 text-sm text-muted">{{ $def->recordFooter() }}</p>
    @endif

    {{-- History: every saved state, newest first --}}
    @if ($revisions->isNotEmpty())
        <section class="mt-8">
            <h2 class="eyebrow mb-2">{{ __('ui.submission.history') }}</h2>
            <ol class="card divide-y divide-line !p-0">
                @foreach ($revisions as $r)
                    <li>
                        <a href="{{ route('submissions.revision', [$submission, $r->number]) }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 hover:bg-soft">
                            <span class="tag font-mono">#{{ $r->number }}</span>
                            <span class="flex-1 text-sm"><b>{{ $r->actor?->name ?? '—' }}</b> · {{ local_dt($r->created_at) }}</span>
                            <span class="text-xs text-muted">
                                @if ($r->status === 'locked' && $loop->first)
                                    {{ __('ui.submission.statuses.locked') }}
                                @elseif ($r->changed)
                                    {{ collect($r->changed)->map(fn ($k) => $k === '_meta' ? __('ui.submission.meta_changed') : (($f = $def->field($k)) ? loc($f['label']) : $k))->implode(', ') }}
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
@endsection
