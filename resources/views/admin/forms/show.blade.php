@extends('layouts.app', ['title' => $form->label()])

@section('content')
@include('admin._nav')
<a href="{{ route('admin.forms.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('builder.title') }}</a>
<div class="mt-2 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-3xl sm:text-4xl">{{ $form->label() }}</h1>
        <p class="mt-1 text-sm text-muted">{{ $form->key }} · {{ __('builder.version', ['v' => $form->currentVersion->version]) }} ·
            {{ __('builder.submissions') }}:
            @foreach (['draft', 'submitted', 'locked'] as $s){{ __('builder.statuses.'.$s) }} {{ $counts[$s] ?? 0 }}@if (! $loop->last), @endif @endforeach</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.forms.builder', $form) }}" class="btn-primary btn-sm">{!! icon_svg('pencil-ruler', 'size-4') !!}{{ __('builder.open') }}</a>
        <form method="POST" action="{{ route('admin.forms.toggle', $form) }}">@csrf<button class="btn btn-sm">{{ $form->is_active ? __('builder.deactivate') : __('builder.activate') }}</button></form>
    </div>
</div>
<p class="mt-2 text-sm"><span @class(['tag', 'bg-ok/15 text-ok' => $form->is_active])>{{ $form->is_active ? __('builder.active') : __('builder.inactive') }}</span>
    @unless ($form->is_active)<span class="ms-2 text-muted">{{ __('builder.activate_hint') }}</span>@endunless</p>

@if ($errors->any())
    <div class="mt-4 rounded-2xl border border-bad/40 bg-bad/10 p-4 text-sm"><ul class="list-disc ps-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

@if ($form->hasDraft())
    <a href="{{ route('admin.forms.builder', $form) }}" class="mt-5 flex flex-wrap items-center gap-3 rounded-2xl border border-brand/50 bg-brand/10 p-4 text-sm hover:border-brand">
        {!! icon_svg('pencil', 'size-5') !!}<span class="flex-1">{{ __('builder.draft_banner', ['name' => $form->draftAuthor?->name ?? '—', 'time' => local_dt($form->draft_updated_at)]) }}</span>
        <b>{{ __('builder.continue') }} →</b>
    </a>
@endif

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card">
        <h2 class="text-xl">{{ __('builder.definition') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('builder.definition_lead') }}</p>
        <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="text-muted">{{ __('builder.numbering') }}</dt><dd class="font-mono">{{ $def->d['numbering'] }}</dd>
            <dt class="text-muted">{{ __('builder.fields') }}</dt><dd>{{ count($def->fields()) }} · {{ count($def->steps()) }} {{ __('builder.steps') }}</dd>
        </dl>
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('admin.forms.download', $form) }}" class="btn btn-sm">{!! icon_svg('download', 'size-4') !!}YAML</a>
            <form method="POST" action="{{ route('admin.forms.upload', $form) }}" enctype="multipart/form-data" class="flex flex-wrap gap-2">
                @csrf<input type="file" name="file" accept=".yaml,.yml" required class="field max-w-60 py-1.5 text-sm" aria-label="YAML"><button class="btn btn-sm">{!! icon_svg('upload', 'size-4') !!}{{ __('builder.upload') }}</button>
            </form>
        </div>
    </section>

    <section class="card">
        <h2 class="text-xl">{{ __('builder.versions') }}</h2>
        <ul class="mt-3 divide-y divide-line text-sm">
            @foreach ($form->versions as $v)
                <li class="flex justify-between gap-3 py-2"><span><b>v{{ $v->version }}</b> · {{ $v->source === 'pack' ? __('builder.from_pack') : __('builder.from_admin', ['name' => $v->creator?->name ?? '—']) }}</span><span class="text-muted tabular-nums">{{ local_dt($v->created_at) }}</span></li>
            @endforeach
        </ul>
    </section>
</div>
@endsection
