{{-- Mistakes found after the inspection. Admins add and void; reviewers and the inspector only read. --}}
@php($canAdd = auth()->user()->can('addFinding', $submission))
@if ($findings->isNotEmpty() || $canAdd)
    <section id="findings" class="mt-5" x-data="{ adding: {{ $errors->hasAny(['category_id', 'note']) ? 'true' : 'false' }} }">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="eyebrow">{{ __('ui.finding.title') }}</h2>
                <p class="text-sm text-muted">{{ __('ui.finding.lead') }}</p>
            </div>
            @if ($canAdd)
                <button type="button" class="btn btn-sm" @click="adding = !adding" :aria-expanded="adding">{!! icon_svg('flag', 'size-4') !!}{{ __('ui.finding.add') }}</button>
            @endif
        </div>

        @if ($canAdd)
            <form method="POST" action="{{ route('findings.store', $submission) }}" class="card mt-3 space-y-3 !p-4" x-show="adding" x-cloak>
                @csrf
                <div>
                    <label class="label" for="finding-category">{{ __('ui.finding.category') }}</label>
                    <select id="finding-category" name="category_id" class="field" required>
                        <option value="">{{ __('ui.finding.choose') }}</option>
                        @foreach ($findingCategories as $c)<option value="{{ $c->id }}" @selected(old('category_id') == $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                    @error('category_id')<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="finding-note">{{ __('ui.finding.note') }}</label>
                    <textarea id="finding-note" name="note" rows="3" maxlength="1000" class="field" placeholder="{{ __('ui.finding.note_hint') }}" required>{{ old('note') }}</textarea>
                    @error('note')<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                </div>
                <button class="btn-primary w-full sm:w-auto">{{ __('ui.finding.save') }}</button>
            </form>
        @endif

        @if ($findings->isNotEmpty())
            <ul class="card mt-3 divide-y divide-line !p-0">
                @foreach ($findings as $f)
                    <li class="p-4" x-data="{ voiding: false }">
                        <div @class(['opacity-60' => $f->isVoided()])>
                            <p @class(['font-bold', 'line-through' => $f->isVoided()])>{{ $f->category->name }}</p>
                            <p class="pre-line">{{ $f->note }}</p>
                            <p class="mt-1 text-xs text-muted">{{ $f->createdBy?->name ?? '—' }} · {{ local_dt($f->created_at) }}</p>
                        </div>
                        @if ($f->isVoided())
                            <p class="mt-1 text-xs font-semibold text-muted">{{ __('ui.finding.voided', ['name' => $f->voidedBy?->name ?? '—', 'date' => local_dt($f->voided_at), 'reason' => $f->void_reason]) }}</p>
                        @elseif ($canAdd)
                            <button type="button" class="mt-2 min-h-11 text-sm font-bold text-muted underline" @click="voiding = !voiding" x-show="!voiding">{{ __('ui.finding.void') }}</button>
                            <form method="POST" action="{{ route('findings.void', [$submission, $f]) }}" class="mt-2 flex flex-wrap items-end gap-2" x-show="voiding" x-cloak>
                                @csrf
                                <label class="min-w-0 flex-1 basis-48"><span class="label">{{ __('ui.finding.void_reason') }}</span><input name="void_reason" maxlength="500" class="field" required></label>
                                <button class="btn-danger btn-sm">{{ __('ui.finding.void') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
