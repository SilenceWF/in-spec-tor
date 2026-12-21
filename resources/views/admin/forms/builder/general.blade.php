{{-- Builder → General: name, numbering, which fields are the title / site / date, colour, record texts. --}}
<section x-show="tab === 'general'" x-cloak class="mt-5 grid items-start gap-5 lg:grid-cols-2">
    <div class="card space-y-5">
        <template x-for="issue in generalIssues"><p class="rounded-xl border border-bad/40 bg-bad/10 px-3 py-2 text-sm" x-text="issue.message"></p></template>
        @include('admin.forms.builder._tr', ['m' => 'd.name', 'label' => __('builder.name'), 'required' => true])
        @include('admin.forms.builder._tr', ['m' => 'd.description', 'label' => __('builder.description'), 'area' => true])
        <div>
            <span class="label">{{ __('builder.key') }}</span>
            <p class="font-mono">{{ $form->key }}</p>
            <p class="hint">{{ __('builder.form_key_hint') }}</p>
        </div>
        @include('admin.forms.builder._tr', ['m' => 'd.record.title', 'label' => __('builder.record_title')])
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="label" for="b-code">{{ __('builder.record_code') }}</label>
                <input id="b-code" x-model="d.record.code" class="field" maxlength="20" placeholder="Ε13-1" autocomplete="off">
            </div>
            <div>
                <label class="label" for="b-edition">{{ __('builder.record_edition') }}</label>
                <input id="b-edition" x-model="d.record.edition" class="field" maxlength="40" placeholder="1_ 03/12/2026" autocomplete="off">
            </div>
            <p class="hint sm:col-span-2 -mt-1">{{ __('builder.record_identity_hint') }}</p>
        </div>
        @include('admin.forms.builder._tr', ['m' => 'd.record.footer', 'label' => __('builder.record_footer'), 'area' => true])
        <p class="hint -mt-3">{{ __('builder.record_footer_hint') }}</p>
    </div>
    <div class="card space-y-5">
        <div>
            <label class="label" for="b-numbering">{{ __('builder.numbering') }}<span class="hint">{{ __('builder.numbering_hint') }}</span></label>
            <input id="b-numbering" x-model="d.numbering" @input="d.numbering = d.numbering.toUpperCase()" class="field font-mono" maxlength="30" spellcheck="false" autocapitalize="characters">
            <p class="hint">{{ __('builder.example') }}: <b class="font-mono text-ink" x-text="numberExample"></b></p>
        </div>
        <div>
            <label class="label" for="b-title">{{ __('builder.title_field') }}<span class="hint">{{ __('builder.title_field_hint') }}</span></label>
            <select id="b-title" x-model="d.title_field" class="field">
                <option value="">{{ __('builder.none_option') }}</option>
                <template x-for="f in fieldsOfTypes(['text', 'textarea', 'choice', 'number'])" :key="f._id"><option :value="f.key" x-text="tr(f.label) || f.key" :selected="f.key === d.title_field"></option></template>
            </select>
        </div>
        <div>
            <label class="label" for="b-site">{{ __('builder.site_field') }}<span class="hint">{{ __('builder.site_field_hint') }}</span></label>
            <select id="b-site" x-model="d.site_field" class="field">
                <option value="">{{ __('builder.none_option') }}</option>
                <template x-for="f in fieldsOfTypes(['choice', 'text'])" :key="f._id"><option :value="f.key" x-text="tr(f.label) || f.key" :selected="f.key === d.site_field"></option></template>
            </select>
        </div>
        <div>
            <label class="label" for="b-doc">{{ __('builder.document_field') }}<span class="hint">{{ __('builder.document_field_hint') }}</span></label>
            <select id="b-doc" x-model="d.document_field" class="field">
                <option value="">{{ __('builder.none_option') }}</option>
                <template x-for="f in fieldsOfTypes(['text'])" :key="f._id"><option :value="f.key" x-text="tr(f.label) || f.key" :selected="f.key === d.document_field"></option></template>
            </select>
        </div>
        <div>
            <label class="label" for="b-date">{{ __('builder.date_field') }}<span class="hint">{{ __('builder.date_field_hint') }}</span></label>
            <select id="b-date" x-model="d.date_field" class="field">
                <option value="">{{ __('builder.automatic') }}</option>
                <template x-for="f in fieldsOfTypes(['datetime', 'date'])" :key="f._id"><option :value="f.key" x-text="tr(f.label) || f.key" :selected="f.key === d.date_field"></option></template>
            </select>
        </div>
        <div>
            <label class="label" for="b-color">{{ __('builder.color') }}</label>
            <div class="flex items-center gap-2">
                <input type="color" :value="d.color" @input="d.color = $event.target.value.toUpperCase()" class="h-11 w-14 cursor-pointer rounded-xl border border-line bg-surface p-1" aria-label="{{ __('builder.color') }}">
                <input id="b-color" x-model="d.color" class="field font-mono" maxlength="7">
            </div>
        </div>
    </div>
</section>
