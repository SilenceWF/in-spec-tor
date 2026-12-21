{{-- Builder → Form: steps, fields (drag between steps) and the field inspector. --}}
<section x-show="tab === 'form'" class="mt-5 grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_400px]">
    <div class="min-w-0 space-y-4">
        <p class="text-sm text-muted">{{ __('builder.form_lead') }}</p>

        <template x-for="(step, si) in d.steps" :key="step._id">
            <div class="card !p-4 sm:!p-5" :class="issuesAt('steps.' + si).length && '!border-bad/50'" @click="stepSel = si">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-header text-sm font-extrabold text-white dark:bg-brand dark:text-on-brand" x-text="si + 1"></span>
                    <input x-model="step.name.el" class="field min-h-10 flex-1 basis-48 font-bold" placeholder="{{ __('builder.step_name') }}" aria-label="{{ __('builder.step_name') }} (ΕΛ)">
                    <input x-model="step.name.en" class="field min-h-10 flex-1 basis-40 text-sm" placeholder="English" aria-label="{{ __('builder.step_name') }} (EN)">
                    <div class="flex">
                        <button type="button" class="icon-btn" @click.stop="moveStep(si, -1)" :disabled="si === 0" aria-label="{{ __('builder.move_up') }}">{!! icon_svg('chevron-up', 'size-4') !!}</button>
                        <button type="button" class="icon-btn" @click.stop="moveStep(si, 1)" :disabled="si === d.steps.length - 1" aria-label="{{ __('builder.move_down') }}">{!! icon_svg('chevron-down', 'size-4') !!}</button>
                        <button type="button" class="icon-btn hover:!text-bad" @click.stop="removeStep(si)" aria-label="{{ __('builder.remove_step') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                    </div>
                </div>

                <div class="mt-3 grid min-h-14 gap-2 sm:grid-cols-2" :data-step="si" x-init="sortable($el, (el) => d.steps[+el.dataset.step].fields, 'fields')">
                    <template x-for="(f, fi) in step.fields" :key="f._id">
                        <div data-sort class="group flex min-w-0 items-start gap-2 rounded-xl border bg-canvas p-2.5 transition"
                            :class="[(f.half && canHalf(f)) ? '' : 'sm:col-span-2',
                                sel?.step === si && sel?.field === fi ? 'border-brand ring-2 ring-brand/30' : (issuesAt('steps.' + si + '.fields.' + fi).length ? 'border-bad/60' : 'border-line hover:border-ink/30')]"
                            @click.stop="select(si, fi)" @keydown.enter="select(si, fi)" tabindex="0" role="button" :aria-label="tr(f.label) || f.key">
                            <span data-handle class="mt-0.5 cursor-grab touch-none p-1 text-muted active:cursor-grabbing" title="{{ __('builder.drag') }}">{!! icon_svg('grip-vertical', 'size-4') !!}</span>
                            <span class="mt-1 shrink-0 text-muted">{!! $typeIcon('f.type') !!}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold"><span x-text="tr(f.label) || '—'"></span><span x-show="f.required" class="text-brand"> *</span></span>
                                <span class="mt-1 flex flex-wrap gap-1">
                                    <span class="tag font-mono !font-semibold text-muted" x-text="f.key"></span>
                                    <span x-show="f.type === 'checklist'" class="tag">{!! icon_svg('list-checks', 'size-3') !!}<span x-text="f.items.length"></span></span>
                                    <span x-show="f.required_when_flagged" class="tag bg-bad/15 max-w-full">{!! icon_svg('triangle-alert', 'size-3') !!}<span class="truncate">{{ __('builder.flagged') }}</span></span>
                                    <span x-show="f.when" class="tag max-w-full bg-brand/15" :title="whenText(f)">{!! icon_svg('git-branch', 'size-3') !!}<span class="truncate" x-text="whenText(f)"></span></span>
                                </span>
                            </span>
                        </div>
                    </template>
                    <p x-show="!step.fields.length" class="rounded-xl border border-dashed border-line p-3 text-center text-sm text-muted sm:col-span-2">{{ __('builder.empty_step') }}</p>
                </div>

                <div class="mt-3 flex flex-wrap gap-1.5" x-data="{ open: false }">
                    <button type="button" class="btn-ghost btn-sm" @click.stop="open = !open" :aria-expanded="open">{!! icon_svg('plus', 'size-4') !!}{{ __('builder.add_field') }}</button>
                    <template x-if="open">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($types as $t => $icon)
                                <button type="button" class="chip" @click.stop="addField('{{ $t }}', si); open = false">{!! icon_svg($icon, 'size-4') !!}{{ __('builder.types.'.$t) }}</button>
                            @endforeach
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <button type="button" class="btn w-full border-dashed" @click="addStep()">{!! icon_svg('plus', 'size-4') !!}{{ __('builder.add_step') }}</button>
    </div>

    {{-- Inspector: side panel on wide screens, bottom sheet on phones --}}
    <aside class="lg:sticky lg:top-4">
        <div x-show="field" x-cloak class="fixed inset-0 z-30 bg-black/40 lg:hidden" @click="sel = null" aria-hidden="true"></div>
        <div x-show="!field" class="hidden rounded-2xl border border-dashed border-line p-6 text-sm text-muted lg:block">
            {!! icon_svg('mouse-pointer-click', 'size-6') !!}
            <p class="mt-2">{{ __('builder.inspector_empty') }}</p>
        </div>
        <div x-show="field" x-cloak class="fixed inset-x-0 bottom-0 z-40 max-h-[85dvh] overflow-y-auto overscroll-contain rounded-t-3xl border border-line bg-surface p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-2xl lg:static lg:max-h-[calc(100vh-2rem)] lg:rounded-2xl lg:pb-5 lg:shadow-none"
            @keydown.escape="sel = null">
            <template x-if="field">
                <div class="space-y-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="eyebrow">{{ __('builder.field') }}</p>
                        <div class="flex">
                            <button type="button" class="icon-btn" @click="duplicateField()" aria-label="{{ __('builder.duplicate') }}" title="{{ __('builder.duplicate') }}">{!! icon_svg('copy', 'size-4') !!}</button>
                            <button type="button" class="icon-btn hover:!text-bad" @click="removeField()" aria-label="{{ __('builder.remove_field') }}" title="{{ __('builder.remove_field') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                            <button type="button" class="icon-btn" @click="sel = null" aria-label="{{ __('ui.close') }}">{!! icon_svg('x', 'size-4') !!}</button>
                        </div>
                    </div>
                    <template x-for="issue in issuesAt('steps.' + sel.step + '.fields.' + sel.field)">
                        <p class="rounded-xl border border-bad/40 bg-bad/10 px-3 py-2 text-sm" x-text="issue.message"></p>
                    </template>

                    {{-- A note shows its label as the text; every other field has a label and a hint. --}}
                    <div x-show="field.type !== 'note'" class="space-y-5">
                        @include('admin.forms.builder._tr', ['m' => 'field.label', 'label' => __('builder.label'), 'required' => true, 'input' => 'labelChanged(field)'])
                        @include('admin.forms.builder._tr', ['m' => 'field.hint', 'label' => __('builder.hint')])
                    </div>
                    <div x-show="field.type === 'note'">
                        @include('admin.forms.builder._tr', ['m' => 'field.label', 'label' => __('builder.note_text'), 'required' => true, 'area' => true, 'input' => 'labelChanged(field)'])
                    </div>

                    <div>
                        <span class="label">{{ __('builder.type') }}</span>
                        <div class="grid grid-cols-3 gap-1.5">
                            @foreach ($types as $t => $icon)
                                <button type="button" @click="setType(field, '{{ $t }}')" class="flex min-h-14 flex-col items-center justify-center gap-1 rounded-xl border px-1 text-center text-xs leading-tight font-bold"
                                    :class="field.type === '{{ $t }}' ? 'border-brand bg-brand/10 text-ink' : 'border-line text-muted hover:text-ink'" :aria-pressed="field.type === '{{ $t }}'">
                                    {!! icon_svg($icon, 'size-4') !!}{{ __('builder.types.'.$t) }}</button>
                            @endforeach
                        </div>
                        @foreach (['checklist', 'photos', 'signature', 'user', 'note'] as $t)
                            <p x-show="field.type === '{{ $t }}'" class="hint mt-1.5">{{ __('builder.type_help.'.$t) }}</p>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap gap-x-5 gap-y-2" x-show="canRequire(field) || canHalf(field)">
                        <label class="flex items-center gap-2 font-semibold" x-show="canRequire(field)"><input type="checkbox" x-model="field.required" class="size-4 accent-[var(--brand)]">{{ __('builder.required') }}</label>
                        <label class="flex items-center gap-2 font-semibold" x-show="canHalf(field)"><input type="checkbox" x-model="field.half" class="size-4 accent-[var(--brand)]">{{ __('builder.half') }}</label>
                    </div>

                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        <label class="flex items-center gap-2 font-semibold" x-show="field.type === 'checklist'"><input type="checkbox" x-model="field.confirm_all" class="size-4 accent-[var(--brand)]">{{ __('builder.confirm_all') }}</label>
                        <label class="flex items-center gap-2 font-semibold" x-show="field.type === 'text'"><input type="checkbox" x-model="field.large" class="size-4 accent-[var(--brand)]">{{ __('builder.large') }}</label>
                        <label class="flex items-center gap-2 font-semibold" x-show="['text','choice','checklist','number','multi','site'].includes(field.type)"><input type="checkbox" x-model="field.carry" class="size-4 accent-[var(--brand)]">{{ __('builder.carry') }}</label>
                    </div>
                    <div x-show="field.type === 'text'" class="rounded-xl bg-soft p-3">
                        <label class="label" for="b-suggest">{{ __('builder.suggest') }}<span class="hint">{{ __('builder.suggest_hint') }}</span></label>
                        <input id="b-suggest" x-model="field.suggest" @input="field.suggest = field.suggest.toLowerCase().replace(/[^a-z0-9_]/g, '')" class="field font-mono" maxlength="31" placeholder="carriers" spellcheck="false" autocapitalize="none">
                        <label class="mt-2 flex items-center gap-2 font-semibold" x-show="field.suggest"><input type="checkbox" x-model="field.suggest_new" class="size-4 accent-[var(--brand)]">{{ __('builder.suggest_new') }}</label>
                    </div>
                    <div x-show="field.type === 'number'" class="space-y-3 rounded-xl bg-soft p-3">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label class="label" for="b-unit">{{ __('builder.unit') }}</label><input id="b-unit" x-model="field.unit" class="field" maxlength="10" placeholder="°C" autocomplete="off"></div>
                            <div><label class="label" for="b-max">{{ __('builder.max') }}</label><input id="b-max" x-model="field.max" class="field" inputmode="decimal" maxlength="12" placeholder="6" autocomplete="off"></div>
                        </div>
                        <label class="flex items-center gap-2 font-semibold" x-show="String(field.max).trim() !== ''"><input type="checkbox" x-model="field.flag_over" class="size-4 accent-[var(--brand)]">{{ __('builder.flag_over') }}</label>
                        <p class="hint">{{ __('builder.limit_hint') }}</p>
                    </div>
                    <div x-show="field.type === 'document'" class="space-y-3 rounded-xl bg-soft p-3">
                        <div>
                            <label class="label" for="b-prefixes">{{ __('builder.prefixes') }}<span class="hint">{{ __('builder.prefixes_hint') }}</span></label>
                            <input id="b-prefixes" x-model="field.prefixes" class="field font-mono" maxlength="80" placeholder="ΤΔΑ, ΔΑΠ" spellcheck="false">
                        </div>
                        <div>
                            <label class="label" for="b-docsite">{{ __('builder.document_site') }}<span class="hint">{{ __('builder.document_site_hint') }}</span></label>
                            <select id="b-docsite" x-model="field.site_field" class="field">
                                <option value="">—</option>
                                <template x-for="f in fieldsOfTypes(['site'])" :key="f._id"><option :value="f.key" x-text="tr(f.label) || f.key" :selected="f.key === field.site_field"></option></template>
                            </select>
                        </div>
                    </div>
                    <p class="hint -mt-2" x-show="field.type === 'checklist'">{{ __('builder.confirm_all_hint') }}</p>
                    <p class="hint -mt-2" x-show="field.carry">{{ __('builder.carry_hint') }}</p>

                    {{-- Options of a choice --}}
                    <div x-show="['choice','multi'].includes(field.type)">
                        <span class="label">{{ __('builder.options') }}</span>
                        <div class="space-y-1.5">
                            <template x-for="(o, oi) in field.options" :key="o._id">
                                <div class="flex flex-wrap items-center gap-1.5 sm:flex-nowrap">
                                    <input data-option-input x-model="o.label.el" @input="optionChanged(field, o)" class="field min-h-10 min-w-0 flex-1 basis-32 text-[15px]" placeholder="{{ __('builder.option') }}" :aria-label="@js(__('builder.option')) + ' ' + (oi + 1) + ' (ΕΛ)'">
                                    <input x-model="o.label.en" @input="optionChanged(field, o)" class="field min-h-10 min-w-0 flex-1 basis-32 text-sm" placeholder="English" :aria-label="@js(__('builder.option')) + ' ' + (oi + 1) + ' (EN)'">
                                    <button type="button" class="icon-btn shrink-0" @click="moveOption(field, oi, -1)" :disabled="oi === 0" aria-label="{{ __('builder.move_up') }}">{!! icon_svg('chevron-up', 'size-4') !!}</button>
                                    <button type="button" class="icon-btn shrink-0 hover:!text-bad" @click="field.options.splice(oi, 1)" aria-label="{{ __('builder.remove') }}">{!! icon_svg('x', 'size-4') !!}</button>
                                </div>
                            </template>
                        </div>
                        <button type="button" class="btn-ghost btn-sm mt-1" @click="addOption(field)">{!! icon_svg('plus', 'size-4') !!}{{ __('builder.add_option') }}</button>
                    </div>

                    {{-- Checks of a checklist --}}
                    <div x-show="field.type === 'checklist'">
                        <span class="label">{{ __('builder.items') }}<span class="hint">{{ __('builder.items_hint') }}</span></span>
                        <div class="space-y-1.5">
                            <template x-for="(it, ii) in field.items" :key="it._id">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <input x-model="it.n" class="field min-h-10 w-14 shrink-0 text-center text-sm font-bold" inputmode="numeric" maxlength="3" :placeholder="ii + 1" :aria-label="@js(__('builder.item_n'))" title="{{ __('builder.item_n') }}">
                                    <input data-item-input x-model="it.label.el" @input="itemChanged(field, it)" class="field min-h-10 min-w-0 flex-1 basis-40 text-[15px]" placeholder="{{ __('builder.item') }}" :aria-label="@js(__('builder.item')) + ' ' + (ii + 1) + ' (ΕΛ)'">
                                    <input x-model="it.label.en" @input="itemChanged(field, it)" class="field min-h-10 min-w-0 flex-1 basis-40 text-sm" placeholder="English" :aria-label="@js(__('builder.item')) + ' ' + (ii + 1) + ' (EN)'">
                                    <button type="button" class="icon-btn shrink-0" @click="moveItem(field, ii, -1)" :disabled="ii === 0" aria-label="{{ __('builder.move_up') }}">{!! icon_svg('chevron-up', 'size-4') !!}</button>
                                    <button type="button" class="icon-btn shrink-0" @click="moveItem(field, ii, 1)" :disabled="ii === field.items.length - 1" aria-label="{{ __('builder.move_down') }}">{!! icon_svg('chevron-down', 'size-4') !!}</button>
                                    <button type="button" class="icon-btn shrink-0 hover:!text-bad" @click="field.items.splice(ii, 1)" aria-label="{{ __('builder.remove') }}">{!! icon_svg('x', 'size-4') !!}</button>
                                </div>
                            </template>
                        </div>
                        <button type="button" class="btn-ghost btn-sm mt-1" @click="addItem(field)">{!! icon_svg('plus', 'size-4') !!}{{ __('builder.add_item') }}</button>
                    </div>

                    {{-- Required when a check is answered NO --}}
                    <div x-show="['text','textarea'].includes(field.type)" class="rounded-xl bg-soft p-3">
                        <label class="flex items-center gap-2 font-semibold">
                            <input type="checkbox" :checked="!!field.required_when_flagged" @change="toggleFlagged(field, $event.target.checked)" :disabled="!field.required_when_flagged && !checklistSources().length" class="size-4 accent-[var(--brand)]">
                            {!! icon_svg('triangle-alert', 'size-4') !!}{{ __('builder.flagged') }}
                        </label>
                        <p x-show="!field.required_when_flagged && !checklistSources().length" class="hint">{{ __('builder.flagged_none') }}</p>
                        <div x-show="field.required_when_flagged" class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                            <span>{{ __('builder.flagged_pick') }}</span>
                            <select class="field min-h-10 w-auto max-w-full flex-1 text-sm" x-model="field.required_when_flagged" aria-label="{{ __('builder.flagged_pick') }}">
                                <option value="*" :selected="field.required_when_flagged === '*'">{{ __('builder.flagged_any') }}</option>
                                <template x-for="src in checklistSources()" :key="src._id"><option :value="src.key" x-text="tr(src.label) || src.key" :selected="src.key === field.required_when_flagged"></option></template>
                            </select>
                        </div>
                    </div>

                    {{-- Condition --}}
                    <div class="rounded-xl bg-soft p-3">
                        <label class="flex items-center gap-2 font-semibold">
                            <input type="checkbox" :checked="!!field.when" @change="toggleCondition(field, $event.target.checked)" :disabled="!field.when && !conditionSources().length" class="size-4 accent-[var(--brand)]">
                            {!! icon_svg('git-branch', 'size-4') !!}{{ __('builder.condition') }}
                        </label>
                        <p x-show="!field.when && !conditionSources().length" class="hint">{{ __('builder.condition_none') }}</p>
                        <template x-if="field.when">
                            <div class="mt-2 space-y-2">
                                <div class="flex flex-wrap items-center gap-2 text-sm">
                                    <span>{{ __('builder.when_show') }}</span>
                                    <select class="field min-h-10 w-auto max-w-full flex-1 text-sm" :value="field.when.field" @change="field.when = { field: $event.target.value, in: [], not: null }" aria-label="{{ __('builder.when_field') }}">
                                        <template x-for="src in conditionSources()" :key="src._id"><option :value="src.key" x-text="tr(src.label) || src.key" :selected="src.key === field.when.field"></option></template>
                                    </select>
                                    <select class="field min-h-10 w-auto text-sm" :value="whenOp(field)" @change="setWhenOp(field, $event.target.value)" aria-label="{{ __('builder.when_op') }}">
                                        <option value="in" :selected="whenOp(field) === 'in'">{{ __('builder.when_in') }}</option>
                                        <option value="not" :selected="whenOp(field) === 'not'">{{ __('builder.when_not') }}</option>
                                    </select>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="o in (fieldByKey(field.when.field)?.options || [])" :key="o._id">
                                        <button type="button" :class="whenValues(field).includes(o.value) ? 'chip-on' : 'chip'" @click="toggleWhenValue(field, o.value)" :aria-pressed="whenValues(field).includes(o.value)" x-text="tr(o.label) || o.value"></button>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div>
                        <label class="label" :for="'key-' + field._id">{{ __('builder.field_key') }}<span class="hint">{{ __('builder.field_key_hint') }}</span></label>
                        <input :id="'key-' + field._id" x-model="field.key" @input="field._keyTouched = true" class="field font-mono text-sm" maxlength="40" spellcheck="false" autocapitalize="off">
                    </div>
                </div>
            </template>
        </div>
    </aside>
</section>
