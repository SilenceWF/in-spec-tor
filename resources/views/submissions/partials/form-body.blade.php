{{--
    The inspection form (also used by the form builder's preview with $preview = true).
    Variables: $def, $form, $submission (or null), $answers, $photos, $signatures, $preview.
--}}
@php
    $preview = $preview ?? false;
    $steps = $def->steps();
    $draftMode = ! $submission || $submission->isDraft();
    $js = [];
    foreach ($steps as $i => $step) {
        foreach ($step['fields'] as $f) {
            $js[] = [
                'key' => $f['key'], 'type' => $f['type'], 'required' => $f['required'], 'when' => $f['when'], 'flagged' => $f['required_when_flagged'],
                'items' => count($f['items']), 'itemKeys' => array_column($f['items'], 'key'), 'confirmAll' => $f['confirm_all'] ?? false, 'suggest' => $f['suggest'] ?? null, 'suggestNew' => $f['suggest_new'] ?? false, 'prefixes' => $f['prefixes'] ?? [], 'siteField' => $f['site_field'] ?? null,
                'step' => $i, 'label' => loc($f['label']), 'max' => $f['max'] ?? null, 'flagOver' => $f['flag_over'] ?? false,
            ];
        }
    }
    // The sites to choose from (active ones, plus the one this record already has).
    $sites = \App\Models\Site::active()->ordered()->get(['code', 'name']);
    foreach ($def->fieldsOfType('site') as $sk => $sf) {
        $have = $answers[$sk] ?? null;
        if ($have && ! $sites->contains('code', $have)) {
            $sites->push(new \App\Models\Site(['code' => $have, 'name' => \App\Models\Site::nameFor($have)]));
        }
    }
    $photoData = collect($photos ?? [])->map(fn ($list) => collect($list)->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'url' => route('attachments.show', $a), 'state' => 'done'])->values())->all();
    $sigData = collect($signatures ?? [])->map(fn ($s) => $s['uri'])->all();
    $config = [
        'key' => $form->key, 'reference' => $submission?->reference, 'preview' => $preview, 'autosave' => ! $preview && $draftMode,
        'fields' => $js, 'steps' => count($steps), 'answers' => $answers ?? [], 'photos' => $photoData, 'signatures' => $sigData,
        'createUrl' => $preview || $submission ? null : route('drafts.store', $form),
        'draftUrl' => $submission && $draftMode ? route('drafts.update', $submission) : null,
        'photoUrl' => $submission && ! $preview ? route('photos.store', $submission) : null,
        'submitUrl' => $submission ? route('submissions.update', $submission) : ($preview ? '#' : route('submissions.store', $form)),
        'storeUrl' => $submission ? null : ($preview ? '#' : route('submissions.store', $form)),
        'methods' => (array) ($answers['_meta']['methods'] ?? []), 'erpFilled' => (array) ($answers['_meta']['erp'] ?? []),
        'sites' => $sites->map(fn ($x) => ['code' => $x->code, 'name' => $x->name])->values(),
        'lookupUrl' => $preview ? null : url('/lookups'),
        'documentKey' => $def->documentField(), 'erpUrl' => $preview ? null : ($erpUrl ?? null), 'erpForm' => $form->key,
        'profileSignature' => $preview ? null : ($profileSignature ?? null),
        'messages' => ['addValue' => __('ui.lookup.add'), 'addFailed' => __('ui.lookup.add_failed'), 'noMatches' => __('ui.lookup.none'), 'resetAll' => __('ui.submission.all_reset'), 'erpFound' => __('ui.erp.found'), 'erpNone' => __('ui.erp.none'), 'erpError' => __('ui.erp.error'), 'erpSearching' => __('ui.erp.searching'), 'missing' => __('ui.submission.missing'), 'photoFailed' => __('ui.submission.photo_failed'), 'photoNeedsDraft' => __('ui.submission.photo_needs_draft')],
    ];
@endphp
<div x-data="inspectionForm(@js($config))" class="mt-4">
    {{-- The document (παραστατικό) number, big, next to the reference: it is what people look for. --}}
    @if ($docKey = $def->documentField())
        <p class="mb-3 flex flex-wrap items-baseline gap-x-3 gap-y-1" x-show="data['{{ $docKey }}']" @if (! $submission) x-cloak @endif>
            @if ($submission)<span class="font-mono text-sm font-bold text-muted">{{ $submission->reference }}</span><span class="text-line">|</span>@endif
            <span class="eyebrow">{{ loc($def->field($docKey)['label']) }}</span>
            <span class="text-3xl font-extrabold tracking-wide sm:text-4xl" x-text="data['{{ $docKey }}']"></span>
        </p>
    @endif
    {{-- Progress: one segment per step; tap a segment to jump. --}}
    <div class="sticky top-0 z-20 -mx-4 border-b border-line bg-canvas/95 px-4 pb-2 pt-2 backdrop-blur sm:mx-0 sm:rounded-b-2xl sm:px-0">
        <div class="flex items-center justify-between gap-2 text-sm">
            <p class="font-bold"><span x-text="step + 1"></span>/{{ count($steps) }} · <span class="text-muted">
                @foreach ($steps as $i => $s)<span x-show="step === {{ $i }}" @if ($i > 0) x-cloak @endif>{{ loc($s['name']) }}</span>@endforeach</span></p>
            <p class="text-xs text-muted" role="status" aria-live="polite" x-show="saveState" x-cloak>
                <span x-show="saveState === 'saving'">{{ __('ui.submission.saving') }}</span>
                <span x-show="saveState === 'saved'">{{ __('ui.submission.saved_at') }} <span x-text="savedAt"></span></span>
                <span x-show="saveState === 'offline'" class="text-warn">{{ __('ui.submission.save_offline') }}</span>
            </p>
        </div>
        <div class="mt-2 flex gap-1.5" role="tablist" aria-label="{{ __('ui.submission.steps') }}">
            @foreach ($steps as $i => $s)
                <button type="button" role="tab" @click="go({{ $i }})" :aria-selected="step === {{ $i }}" aria-label="{{ $i + 1 }}. {{ loc($s['name']) }}"
                    class="h-2.5 flex-1 rounded-full transition" :class="step === {{ $i }} ? 'bg-brand' : (done({{ $i }}) ? 'bg-header dark:bg-muted' : 'bg-line')"></button>
            @endforeach
        </div>
    </div>

    <div x-show="restored" x-cloak class="mt-4 flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-soft p-3 text-sm">
        {!! icon_svg('history', 'size-4 shrink-0') !!}<span class="flex-1">{{ __('ui.submission.restored_local') }}</span>
        <button type="button" class="btn btn-sm" @click="discardRestored()">{{ __('ui.submission.discard') }}</button>
    </div>

    <form method="POST" :action="submitUrl" x-ref="form" enctype="multipart/form-data" class="mt-4" @submit="submit($event)" novalidate>
        @csrf
        {{-- A draft created by autosave is updated (PUT) on submit, not created a second time. --}}
        <input type="hidden" name="_method" value="PUT" :disabled="submitUrl === storeUrl">
        @foreach ($steps as $i => $step)
            <section x-show="step === {{ $i }}" @if ($i > 0) x-cloak @endif class="space-y-4" aria-label="{{ loc($step['name']) }}">
                <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
                @foreach ($step['fields'] as $f)
                    @php($k = $f['key'])
                    @continue($f['type'] === 'site' && in_array($k, $def->claimedSiteFields(), true))
                    @php($wide = ! $f['half'] || in_array($f['type'], ['multi', 'choice', 'textarea', 'checklist', 'photos', 'signature', 'note', 'document'], true))
                    <div x-show="applies('{{ $k }}')" @class(['sm:col-span-2' => $wide]) id="f-{{ $k }}"
                        :class="missing.includes('{{ $k }}') && 'rounded-2xl outline-2 outline-offset-4 outline-bad'">

                        @if ($f['type'] === 'note')
                            <div class="rounded-2xl border border-line bg-soft p-4 text-sm leading-relaxed">
                                <p class="flex items-center gap-2 font-bold">{!! icon_svg('info', 'size-4 shrink-0') !!}{{ loc($f['label']) }}</p>
                                @if ($f['hint'])<p class="pre-line mt-1 text-muted">{{ loc($f['hint']) }}</p>@endif
                            </div>

                        @elseif ($f['type'] === 'checklist')
                            @php($master = $f['confirm_all'])
                            <div>
                                <div class="mb-2 flex flex-wrap items-end justify-between gap-2">
                                    <p class="label !mb-0">{{ loc($f['label']) }}@if ($f['hint'])<span class="hint">{{ loc($f['hint']) }}</span>@endif</p>
                                    <p class="flex items-center gap-2 text-sm">
                                        <span class="tag" :class="answered('{{ $k }}') === {{ count($f['items']) }} && '!bg-ok/15 !text-ok'"><span x-text="answered('{{ $k }}')"></span>/{{ count($f['items']) }}</span>
                                        <span class="tag !bg-bad/15 !text-bad" x-show="flagged('{{ $k }}')" x-cloak>{{ __('ui.submission.deviation') }}: <span x-text="count('{{ $k }}', 'no')"></span></span>
                                    </p>
                                </div>
                                @if ($master)
                                    <div class="rounded-2xl border border-line bg-soft p-3.5">
                                        <p class="font-bold">{{ __('ui.submission.all_q') }}</p>
                                        <div class="mt-2.5 grid grid-cols-2 gap-2.5">
                                            <button type="button" class="master-yes" :aria-pressed="method['{{ $k }}'] === 'all'" @click="setMethod('{{ $k }}', 'all')">{!! icon_svg('circle-check', 'size-5 shrink-0') !!}<span>{{ __('ui.submission.all_yes') }}</span></button>
                                            <button type="button" class="master-no" :aria-pressed="method['{{ $k }}'] === 'items'" @click="setMethod('{{ $k }}', 'items')">{!! icon_svg('triangle-alert', 'size-5 shrink-0') !!}<span>{{ __('ui.submission.all_no') }}</span></button>
                                        </div>
                                        <input type="hidden" name="methods[{{ $k }}]" :value="method['{{ $k }}']">
                                        <p class="mt-2.5 text-sm text-muted" x-show="method['{{ $k }}'] === 'items'" x-cloak>{{ __('ui.submission.all_no_hint') }}</p>
                                    </div>
                                    {{-- What "all compliant" confirms: the items, plainly listed. --}}
                                    <ol class="mt-2.5 space-y-1 text-sm text-muted" x-show="method['{{ $k }}'] === 'all'" x-cloak>
                                        @foreach ($f['items'] as $n => $item)
                                            <li class="flex gap-2"><span class="w-6 shrink-0 text-end font-bold">{{ $item['n'] ?? $n + 1 }}.</span><span>{{ loc($item['label']) }}</span></li>
                                        @endforeach
                                    </ol>
                                @endif
                                <ol class="mt-2.5 space-y-2.5" @if ($master) x-show="method['{{ $k }}'] === 'items'" x-cloak @endif>
                                    @foreach ($f['items'] as $n => $item)
                                        <li class="check-row" :data-v="data['{{ $k }}']['{{ $item['key'] }}'] || ''">
                                            <p class="mb-2.5 flex gap-2.5 text-[15px] leading-snug font-semibold"><span class="mt-px inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-soft text-xs font-extrabold text-muted">{{ $item['n'] ?? $n + 1 }}</span><span>{{ loc($item['label']) }}</span></p>
                                            <div class="seg" role="radiogroup" aria-label="{{ $item['n'] ?? $n + 1 }}. {{ loc($item['label']) }}">
                                                @foreach (['yes' => 'seg-yes', 'no' => 'seg-no', 'na' => 'seg-na'] as $v => $cls)
                                                    <label class="{{ $cls }}">
                                                        <input type="radio" class="sr-only" name="data[{{ $k }}][{{ $item['key'] }}]" value="{{ $v }}" x-model="data['{{ $k }}']['{{ $item['key'] }}']">
                                                        {{ __('forms.check.'.$v) }}
                                                    </label>
                                                @endforeach
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                                @if (! $master)<input type="hidden" name="methods[{{ $k }}]" value="items">@endif
                                @if ($reused = ($answers['_meta']['reused'][$k] ?? null))
                                    <p class="mt-2 flex items-center gap-1.5 text-sm font-semibold text-muted">{!! icon_svg('copy', 'size-4 shrink-0') !!}{{ __('ui.submission.reused_from', ['reference' => $reused]) }}</p>
                                @endif
                                @error('data.'.$k)<p class="mt-2 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                            </div>

                        @elseif ($f['type'] === 'photos')
                            <div>
                                <p class="label">{{ loc($f['label']) }}@if ($f['required'])<span class="text-brand"> *</span>@endif
                                    <span class="hint">{{ $f['hint'] ? loc($f['hint']) : __('ui.submission.photos_hint') }}</span></p>
                                <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                                    <template x-for="(p, n) in photos['{{ $k }}']" :key="n">
                                        <div class="relative aspect-square overflow-hidden rounded-xl border border-line bg-soft">
                                            <img :src="p.url" :alt="p.name" class="size-full object-cover" :class="!p.id && 'opacity-50'">
                                            <span x-show="!p.id" class="absolute inset-0 grid place-items-center text-xs font-bold">{{ __('ui.submission.uploading') }}</span>
                                            <input type="hidden" name="photos[{{ $k }}][]" :value="p.id" :disabled="!p.id">
                                        </div>
                                    </template>
                                    <label class="flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-line text-center text-xs font-bold text-muted hover:border-brand hover:text-ink">
                                        {!! icon_svg('camera', 'size-6') !!}{{ __('ui.submission.add_photo') }}
                                        <input type="file" class="sr-only" accept="image/*" capture="environment" multiple @change="addPhotos('{{ $k }}', $event.target.files); $event.target.value = ''" @disabled($preview)>
                                    </label>
                                </div>
                                @error('data.'.$k)<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                            </div>

                        @elseif ($f['type'] === 'signature')
                            <div>
                                <p class="label">{{ loc($f['label']) }}@if ($f['required'])<span class="text-brand"> *</span>@endif
                                    <span class="hint">{{ $f['hint'] ? loc($f['hint']) : __('ui.submission.sign_hint') }}</span></p>
                                <template x-if="sig['{{ $k }}'].saved && !sig['{{ $k }}'].redo">
                                    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-line bg-white p-2">
                                        <img :src="sig['{{ $k }}'].saved" alt="{{ loc($f['label']) }}" class="h-24 max-w-full object-contain">
                                        <button type="button" class="btn btn-sm ms-auto" @click="redo('{{ $k }}')">{{ __('ui.submission.sign_again') }}</button>
                                    </div>
                                </template>
                                {{-- The person's saved signature, ready to use: one tap, or draw a new one. --}}
                                <template x-if="sig['{{ $k }}'].profile">
                                    <div class="flex flex-wrap items-center gap-3 rounded-xl border-2 border-ok bg-white p-2">
                                        <img :src="profileSignature" alt="{{ __('ui.profile.saved_signature') }}" class="h-24 max-w-full object-contain">
                                        <div class="ms-auto flex flex-col items-end gap-1.5">
                                            <span class="tag !bg-ok/15 !text-ok">{!! icon_svg('circle-check', 'size-3.5') !!}{{ __('ui.profile.using_saved') }}</span>
                                            <button type="button" class="btn btn-sm" @click="drawInstead('{{ $k }}')">{{ __('ui.profile.draw_instead') }}</button>
                                        </div>
                                        <input type="hidden" name="signature_profile[{{ $k }}]" value="1">
                                    </div>
                                </template>
                                <div x-show="!(sig['{{ $k }}'].saved && !sig['{{ $k }}'].redo) && !sig['{{ $k }}'].profile">
                                    <canvas x-ref="pad-{{ $k }}" class="sig-pad" aria-label="{{ loc($f['label']) }}"
                                        @pointerdown.prevent="startStroke('{{ $k }}', $event)" @pointermove.prevent="moveStroke('{{ $k }}', $event)"
                                        @pointerup="endStroke('{{ $k }}')" @pointercancel="endStroke('{{ $k }}')" @pointerleave="endStroke('{{ $k }}')"></canvas>
                                    <div class="mt-1.5 flex items-center justify-between gap-2 text-sm text-muted">
                                        <span>{{ __('ui.submission.sign_here') }}</span>
                                        <span class="flex items-center gap-2">
                                            <button type="button" class="btn btn-sm" x-show="profileSignature" x-cloak @click="useSaved('{{ $k }}')">{{ __('ui.profile.use_saved') }}</button>
                                            <button type="button" class="btn btn-sm" @click="clearPad('{{ $k }}')">{{ __('ui.submission.clear') }}</button>
                                        </span>
                                    </div>
                                    @if (empty($profileSignature) && ! $preview)
                                        <p class="mt-1.5 text-sm text-muted"><a href="{{ route('profile') }}" class="font-bold underline">{{ __('ui.profile.save_once') }}</a></p>
                                    @endif
                                    <input type="hidden" name="signature_data[{{ $k }}]" :value="sig['{{ $k }}'].data">
                                </div>
                                @error('data.'.$k)<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                            </div>

                        @elseif ($f['type'] === 'document')
                            {{-- The document number as three parts in one row: prefix · site code · number. --}}
                            <fieldset>
                                <legend class="label">{{ loc($f['label']) }}@if ($f['required'])<span class="text-brand"> *</span>@endif
                                    @if ($f['hint'])<span class="hint">{{ loc($f['hint']) }}</span>@endif</legend>
                                <div class="grid grid-cols-[5.25rem_6.5rem_minmax(0,1fr)] gap-2">
                                    <select x-model="doc.prefix" class="field field-doc !px-2 !text-xl" aria-label="{{ __('ui.document.prefix') }}">
                                        @foreach ($f['prefixes'] as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                                    </select>
                                    <select x-model="doc.site" class="field field-doc !px-2 !text-xl" aria-label="{{ __('ui.document.site') }}">
                                        <option value="">—</option>
                                        @foreach ($sites as $s)<option value="{{ $s->code }}">{{ $s->code }}</option>@endforeach
                                    </select>
                                    <input id="i-{{ $k }}" x-model="doc.number" inputmode="numeric" pattern="[0-9]*" maxlength="10" autocomplete="off" enterkeyhint="next" placeholder="56217"
                                        class="field field-doc" aria-label="{{ __('ui.document.number') }}" @input="doc.number = doc.number.replace(/\D/g, '')" @if (! $submission && ! $preview) autofocus @endif>
                                </div>
                                <div class="mt-2 flex items-center gap-2.5 rounded-xl border border-brand/30 bg-brand/10 px-3 py-2.5 text-sm" x-show="doc.site" x-cloak role="note">
                                    {!! icon_svg('map-pin', 'size-5 shrink-0 text-brand') !!}<span>{{ __('ui.document.site_is') }} <b class="text-base" x-text="siteName(doc.site)"></b></span>
                                </div>
                                @if ($sites->isEmpty())<p class="mt-1.5 text-sm font-semibold text-warn">{{ __('ui.document.no_sites') }}</p>@endif
                                <input type="hidden" name="data[{{ $k }}]" :value="data['{{ $k }}']">
                                @if ($f['site_field'])<input type="hidden" name="data[{{ $f['site_field'] }}]" :value="data['{{ $f['site_field'] }}']">@endif
                                @if (($erpUrl ?? null) && ! $preview)
                                    <p class="mt-1.5 flex items-center gap-1.5 text-sm font-semibold" x-show="erpState" x-cloak
                                        :class="{'text-ok': erpState === 'found', 'text-muted': erpState === 'searching' || erpState === 'none', 'text-warn': erpState === 'error'}" role="status" aria-live="polite">
                                        {!! icon_svg('database', 'size-4 shrink-0') !!}<span x-text="erpMsg"></span>
                                    </p>
                                    <template x-for="key in erpKeys()" :key="key"><input type="hidden" name="erp[]" :value="key"></template>
                                @endif
                                @error('data.'.$k)<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                            </fieldset>

                        @elseif ($f['type'] === 'site')
                            <label class="label" for="i-{{ $k }}">{{ loc($f['label']) }}@if ($f['required'])<span class="text-brand"> *</span>@endif</label>
                            <select id="i-{{ $k }}" name="data[{{ $k }}]" x-model="data['{{ $k }}']" class="field">
                                <option value="">—</option>
                                @foreach ($sites as $s)<option value="{{ $s->code }}">{{ $s->name }} ({{ $s->code }})</option>@endforeach
                            </select>
                            @error('data.'.$k)<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror

                        @elseif ($f['type'] === 'user')
                            <label class="label" for="i-{{ $k }}">{{ loc($f['label']) }}@if ($f['hint'])<span class="hint">{{ loc($f['hint']) }}</span>@endif</label>
                            <div class="field flex items-center gap-2 bg-soft text-muted">{!! icon_svg('user-round', 'size-4 shrink-0') !!}<span class="truncate" id="i-{{ $k }}">{{ $answers[$k] ?? auth()->user()->name }}</span></div>

                        @elseif (in_array($f['type'], ['choice', 'multi'], true))
                            <fieldset>
                                <legend class="label">{{ loc($f['label']) }}@if ($f['required'])<span class="text-brand"> *</span>@endif
                                    @if ($f['hint'])<span class="hint">{{ loc($f['hint']) }}</span>@endif</legend>
                                @if ($f['type'] === 'choice' && count($f['options']) > 6)
                                    <select name="data[{{ $k }}]" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" class="field">
                                        <option value="">—</option>
                                        @foreach ($f['options'] as $o)<option value="{{ $o['value'] }}">{{ loc($o['label']) }}</option>@endforeach
                                    </select>
                                @else
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($f['options'] as $o)
                                            <label class="cursor-pointer">
                                                @if ($f['type'] === 'multi')
                                                    <input type="checkbox" name="data[{{ $k }}][]" value="{{ $o['value'] }}" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" class="peer sr-only">
                                                @else
                                                    <input type="radio" name="data[{{ $k }}]" value="{{ $o['value'] }}" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" class="peer sr-only">
                                                @endif
                                                <span class="chip !min-h-11 !px-4 peer-checked:border-header peer-checked:bg-header peer-checked:text-white peer-focus-visible:ring-3 peer-focus-visible:ring-brand dark:peer-checked:border-brand dark:peer-checked:bg-brand dark:peer-checked:text-on-brand">{{ loc($o['label']) }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                                @error('data.'.$k)<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                            </fieldset>

                        @else
                            <label class="label" for="i-{{ $k }}">{{ loc($f['label']) }}
                                @if ($f['required'])<span class="text-brand">*</span>@elseif ($f['required_when_flagged'])<span class="text-bad" x-show="isRequired(field('{{ $k }}'))" x-cloak>*</span>@endif
                                @if ($f['hint'])<span class="hint">{{ loc($f['hint']) }}</span>@endif</label>
                            @if ($f['suggest'] && ! $preview)
                                {{-- Text with a dropdown of known values: pick one, or type a new one (and add it for everyone). --}}
                                <div class="relative" @click.outside="comboClose('{{ $k }}')" @keydown.escape="comboClose('{{ $k }}')">
                                    <input id="i-{{ $k }}" name="data[{{ $k }}]" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" class="field pe-11" type="text" role="combobox" autocomplete="off" enterkeyhint="next" maxlength="255" :aria-expanded="combo['{{ $k }}'].open"
                                        @focus="comboOpen('{{ $k }}')" @input="comboOpen('{{ $k }}', false, true)">
                                    <button type="button" class="absolute end-1 top-1 inline-flex size-10 items-center justify-center rounded-lg text-muted" tabindex="-1" aria-label="{{ __('ui.lookup.show') }}" @click="combo['{{ $k }}'].open ? comboClose('{{ $k }}') : comboOpen('{{ $k }}', true)">{!! icon_svg('chevrons-up-down', 'size-5') !!}</button>
                                    <ul x-show="combo['{{ $k }}'].open" x-cloak class="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-xl border border-line bg-surface p-1 shadow-xl" role="listbox">
                                        <template x-for="v in comboShown('{{ $k }}')" :key="v">
                                            <li><button type="button" class="flex min-h-11 w-full items-center rounded-lg px-3 text-start font-semibold hover:bg-soft" @click="comboPick('{{ $k }}', v)" x-text="v"></button></li>
                                        </template>
                                        <li x-show="combo['{{ $k }}'].loading" class="px-3 py-2 text-sm text-muted">…</li>
                                        <li x-show="!combo['{{ $k }}'].loading && comboShown('{{ $k }}').length === 0 && !comboCanAdd('{{ $k }}')" class="px-3 py-2 text-sm text-muted">{{ __('ui.lookup.none') }}</li>
                                        <li x-show="comboCanAdd('{{ $k }}')">
                                            <button type="button" class="flex min-h-11 w-full items-center gap-2 rounded-lg px-3 text-start font-bold text-brand hover:bg-soft" @click="comboAdd('{{ $k }}')">{!! icon_svg('plus', 'size-4 shrink-0') !!}<span x-text="messages.addValue.replace(':value', String(data['{{ $k }}']).trim())"></span></button>
                                        </li>
                                    </ul>
                                </div>
                            @elseif ($f['type'] === 'textarea')
                                <textarea id="i-{{ $k }}" name="data[{{ $k }}]" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" rows="4" maxlength="10000" class="field min-h-28 py-2.5"></textarea>
                            @else
                                <input id="i-{{ $k }}" name="data[{{ $k }}]" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" @class(['field', 'field-doc' => $f['large']])
                                    type="{{ ['date' => 'date', 'datetime' => 'datetime-local'][$f['type']] ?? 'text' }}"
                                    @if ($f['type'] === 'number') inputmode="decimal" @endif
                                    @if ($f['type'] === 'text') autocomplete="off" enterkeyhint="next" @endif maxlength="255"
                                    @if ($k === $def->documentField()) @input.debounce.700ms="lookupErp()" @blur="lookupErp()" @endif
                                    @if ($f['large'] && ! $submission && ! $preview) autofocus @endif
                                    @if ($f['type'] === 'number' && $f['max'] !== null) :class="{'!border-bad !text-bad font-extrabold': isOver('{{ $k }}')}" @endif>
                                @if ($f['type'] === 'number' && $f['max'] !== null)
                                    <p class="mt-1.5 text-sm font-semibold" :class="isOver('{{ $k }}') ? 'text-bad' : 'text-muted'">
                                        {{ $def->limitText($f) }}<span x-show="isOver('{{ $k }}')" x-cloak> · {{ __('ui.submission.over_limit') }}</span>
                                    </p>
                                @endif
                                @if ($k === $def->documentField() && ($erpUrl ?? null) && ! $preview)
                                    <p class="mt-1.5 flex items-center gap-1.5 text-sm font-semibold" x-show="erpState" x-cloak
                                        :class="{'text-ok': erpState === 'found', 'text-muted': erpState === 'searching' || erpState === 'none', 'text-warn': erpState === 'error'}" role="status" aria-live="polite">
                                        {!! icon_svg('database', 'size-4 shrink-0') !!}<span x-text="erpMsg"></span>
                                    </p>
                                    <template x-for="key in erpKeys()" :key="key"><input type="hidden" name="erp[]" :value="key"></template>
                                @endif
                            @endif
                            @error('data.'.$k)<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                        @endif
                    </div>
                @endforeach
                </div>
            </section>
        @endforeach

        {{-- Room for an open dropdown at the end of the page, so it can scroll clear of the action bar. --}}
        <div class="h-72" x-show="comboAnyOpen()" x-cloak aria-hidden="true"></div>

        {{-- Always reachable: above the phone tab bar, at the bottom on desktop. --}}
        <div class="actionbar">
            <button type="button" class="btn !min-h-12 shrink-0" x-show="step > 0" x-cloak @click="go(step - 1)" aria-label="{{ __('ui.submission.back') }}">{!! icon_svg('arrow-left', 'size-5') !!}<span class="hidden sm:inline">{{ __('ui.submission.back') }}</span></button>
            @if ($draftMode && ! $preview)
                <button name="action" value="draft" class="btn !min-h-12 shrink-0" formnovalidate aria-label="{{ __('ui.submission.save_draft') }}" title="{{ __('ui.submission.save_draft') }}">{!! icon_svg('save', 'size-5') !!}<span class="hidden sm:inline">{{ __('ui.submission.save_draft') }}</span></button>
            @endif
            <button type="button" class="btn-dark ms-auto !min-h-12 min-w-0 flex-1 sm:flex-none" x-show="step < {{ count($steps) - 1 }}" @click="next()">{{ __('ui.submission.next') }}{!! icon_svg('arrow-right', 'size-5') !!}</button>
            <button name="action" value="submit" class="btn-primary ms-auto !min-h-12 min-w-0 flex-1 sm:flex-none" x-show="step === {{ count($steps) - 1 }}" x-cloak @disabled($preview)>{!! icon_svg('send', 'size-5') !!}{{ $draftMode ? __('ui.submission.submit') : __('ui.submission.save_changes') }}</button>
        </div>
    </form>
</div>
