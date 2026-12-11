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
                'items' => count($f['items']), 'step' => $i, 'label' => loc($f['label']),
            ];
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
        'messages' => ['missing' => __('ui.submission.missing'), 'photoFailed' => __('ui.submission.photo_failed'), 'photoNeedsDraft' => __('ui.submission.photo_needs_draft')],
    ];
@endphp
<div x-data="inspectionForm(@js($config))" class="mt-4">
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
                    @php($wide = ! $f['half'] || in_array($f['type'], ['multi', 'choice', 'textarea', 'checklist', 'photos', 'signature', 'note'], true))
                    <div x-show="applies('{{ $k }}')" @class(['sm:col-span-2' => $wide]) id="f-{{ $k }}"
                        :class="missing.includes('{{ $k }}') && 'rounded-2xl outline-2 outline-offset-4 outline-bad'">

                        @if ($f['type'] === 'note')
                            <div class="rounded-2xl border border-line bg-soft p-4 text-sm leading-relaxed">
                                <p class="flex items-center gap-2 font-bold">{!! icon_svg('info', 'size-4 shrink-0') !!}{{ loc($f['label']) }}</p>
                                @if ($f['hint'])<p class="pre-line mt-1 text-muted">{{ loc($f['hint']) }}</p>@endif
                            </div>

                        @elseif ($f['type'] === 'checklist')
                            <div>
                                <div class="mb-2 flex flex-wrap items-end justify-between gap-2">
                                    <p class="label !mb-0">{{ loc($f['label']) }}@if ($f['hint'])<span class="hint">{{ loc($f['hint']) }}</span>@endif</p>
                                    <p class="flex items-center gap-2 text-sm">
                                        <span class="tag" :class="answered('{{ $k }}') === {{ count($f['items']) }} && '!bg-ok/15 !text-ok'"><span x-text="answered('{{ $k }}')"></span>/{{ count($f['items']) }}</span>
                                        <span class="tag !bg-bad/15 !text-bad" x-show="flagged('{{ $k }}')" x-cloak>{{ __('ui.submission.deviation') }}: <span x-text="count('{{ $k }}', 'no')"></span></span>
                                    </p>
                                </div>
                                <ol class="space-y-2.5">
                                    @foreach ($f['items'] as $n => $item)
                                        <li class="check-row" :data-v="data['{{ $k }}']['{{ $item['key'] }}'] || ''">
                                            <p class="mb-2.5 flex gap-2.5 text-[15px] leading-snug font-semibold"><span class="mt-px inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-soft text-xs font-extrabold text-muted">{{ $n + 1 }}</span><span>{{ loc($item['label']) }}</span></p>
                                            <div class="seg" role="radiogroup" aria-label="{{ $n + 1 }}. {{ loc($item['label']) }}">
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
                                <div x-show="!(sig['{{ $k }}'].saved && !sig['{{ $k }}'].redo)">
                                    <canvas x-ref="pad-{{ $k }}" class="sig-pad" aria-label="{{ loc($f['label']) }}"
                                        @pointerdown.prevent="startStroke('{{ $k }}', $event)" @pointermove.prevent="moveStroke('{{ $k }}', $event)"
                                        @pointerup="endStroke('{{ $k }}')" @pointercancel="endStroke('{{ $k }}')" @pointerleave="endStroke('{{ $k }}')"></canvas>
                                    <div class="mt-1.5 flex items-center justify-between text-sm text-muted">
                                        <span>{{ __('ui.submission.sign_here') }}</span>
                                        <button type="button" class="btn btn-sm" @click="clearPad('{{ $k }}')">{{ __('ui.submission.clear') }}</button>
                                    </div>
                                    <input type="hidden" name="signature_data[{{ $k }}]" :value="sig['{{ $k }}'].data">
                                </div>
                                @error('data.'.$k)<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                            </div>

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
                            @if ($f['type'] === 'textarea')
                                <textarea id="i-{{ $k }}" name="data[{{ $k }}]" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" rows="4" maxlength="10000" class="field min-h-28 py-2.5"></textarea>
                            @else
                                <input id="i-{{ $k }}" name="data[{{ $k }}]" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" class="field"
                                    type="{{ ['date' => 'date', 'datetime' => 'datetime-local'][$f['type']] ?? 'text' }}"
                                    @if ($f['type'] === 'number') inputmode="decimal" @endif
                                    @if ($f['type'] === 'text') autocomplete="off" enterkeyhint="next" @endif maxlength="255">
                            @endif
                            @error('data.'.$k)<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                        @endif
                    </div>
                @endforeach
                </div>
            </section>
        @endforeach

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
