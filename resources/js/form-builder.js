import Sortable from 'sortablejs';
import { send, toast } from './http';

/**
 * Admin → Forms → editor. Edits the draft definition in the browser, saves it a moment after
 * every change and shows what the server's check (App\Forms\Schema) still finds wrong.
 */

const GREEK = {
    α: 'a', ά: 'a', β: 'v', γ: 'g', δ: 'd', ε: 'e', έ: 'e', ζ: 'z', η: 'i', ή: 'i', θ: 'th', ι: 'i', ί: 'i', ϊ: 'i', ΐ: 'i',
    κ: 'k', λ: 'l', μ: 'm', ν: 'n', ξ: 'x', ο: 'o', ό: 'o', π: 'p', ρ: 'r', σ: 's', ς: 's', τ: 't', υ: 'y', ύ: 'y', ϋ: 'y',
    ΰ: 'y', φ: 'f', χ: 'ch', ψ: 'ps', ω: 'o', ώ: 'o',
};

/** "Ημερομηνία παράδοσης" → "imerominia_paradosis" */
export function slug(text, max = 40) {
    const s = String(text ?? '')
        .toLowerCase()
        .replace(/ου|ού/g, 'ou')
        .replace(/([αε])[υύ](?=[αάεέηήιίοόυύωώβγδζλμνρ])/g, (m, v) => `${GREEK[v]}v`)
        .replace(/([αε])[υύ]/g, (m, v) => `${GREEK[v]}f`)
        .split('')
        .map((c) => GREEK[c] ?? c)
        .join('')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '');
    return s.slice(0, max).replace(/_+$/, '');
}

let seq = 0;
const uid = () => `u${Date.now().toString(36)}${(seq++).toString(36)}`;

const tx = (v) => {
    if (v && typeof v === 'object' && !Array.isArray(v)) return { el: v.el ?? '', en: v.en ?? '', ...v };
    return { el: v == null ? '' : String(v), en: '' };
};

/** Strip editor-only properties (those starting with "_") before saving. */
const clean = (o) => JSON.parse(JSON.stringify(o, (k, v) => (k.startsWith('_') ? undefined : v)));

/** Types whose answer is typed or chosen, and so can be required, half width, shown under a condition… */
const INPUT_TYPES = ['text', 'textarea', 'number', 'date', 'datetime', 'choice', 'multi', 'document', 'site'];
const WIDE_TYPES = ['textarea', 'choice', 'multi', 'checklist', 'photos', 'signature', 'note', 'document'];

export default ({ draft, rev, issues, published, urls, messages, openSubmissions }) => ({
    d: null,
    rev,
    issues,
    published,
    openSubmissions,
    tab: 'form',
    sel: null, // { step, field } or null
    stepSel: 0,
    status: 'saved', // saved | dirty | saving | error | conflict
    savedAt: '',
    timer: null,
    showIssues: false,
    preview: { open: false, html: '', loading: false },
    publishing: false,

    init() {
        this.d = this.shape(draft);
        this.$watch('d', () => this.changed(), { deep: true });
        window.addEventListener('beforeunload', (e) => {
            if (['dirty', 'saving'].includes(this.status)) e.preventDefault();
        });
    },

    /** Fill in every property the editor binds to, so inputs never see undefined. */
    shape(raw) {
        const d = JSON.parse(JSON.stringify(raw || {}));
        d.name = tx(d.name);
        d.description = tx(d.description);
        d.numbering ??= 'INS-{YYYY}-{####}';
        d.color ??= '#0F766E';
        d.title_field ??= '';
        d.site_field ??= '';
        d.document_field ??= '';
        d.date_field ??= '';
        d.steps = (d.steps || []).map((s) => ({
            _id: uid(),
            name: tx(s.name),
            fields: (s.fields || []).map((f) => this.shapeField(f)),
        }));
        d.record = { title: tx(d.record?.title), code: d.record?.code ?? '', edition: d.record?.edition ?? '', footer: tx(d.record?.footer) };
        return d;
    },

    shapeField(f) {
        const options = (f.options || []).map((o) =>
            o && typeof o === 'object' && 'value' in o ? { _id: uid(), value: String(o.value), label: tx(o.label ?? o.value) } : { _id: uid(), value: String(typeof o === 'object' ? o.el ?? '' : o), label: tx(o) },
        );
        const items = (f.items || []).map((i) => ({ _id: uid(), key: i.key ?? '', label: tx(i.label), n: i.n == null ? '' : String(i.n) }));
        return {
            _id: uid(),
            key: f.key ?? '',
            type: f.type ?? 'text',
            label: tx(f.label),
            hint: tx(f.hint),
            required: !!f.required,
            half: !!f.half,
            confirm_all: f.confirm_all ?? true,
            large: !!f.large,
            carry: !!f.carry,
            prefixes: Array.isArray(f.prefixes) ? f.prefixes.join(', ') : f.prefixes ?? '',
            site_field: f.site_field ?? '',
            suggest: f.suggest ?? '',
            suggest_new: !!f.suggest_new,
            unit: f.unit ?? '',
            max: f.max ?? '',
            flag_over: !!f.flag_over,
            options,
            items,
            when: f.when ? { field: f.when.field ?? '', in: f.when.in ?? null, not: f.when.not ?? null } : null,
            required_when_flagged: f.required_when_flagged ?? null,
        };
    },

    // ── Saving ──────────────────────────────────────────────────────────────
    changed() {
        if (this.status === 'conflict') return;
        this.status = 'dirty';
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), 1200);
    },

    async save() {
        if (this.status === 'conflict') return false;
        clearTimeout(this.timer);
        this.status = 'saving';
        try {
            const res = await send(urls.draft, 'PUT', { definition: clean(this.d), rev: this.rev });
            this.rev = res.rev;
            this.issues = res.issues;
            this.savedAt = res.saved_at;
            this.status = 'saved';
            return true;
        } catch (e) {
            this.status = e.status === 409 ? 'conflict' : 'error';
            toast(e.message);
            return false;
        }
    },

    get statusText() {
        return {
            saved: this.savedAt ? messages.savedAt.replace(':time', this.savedAt) : messages.draft,
            dirty: messages.unsaved,
            saving: messages.saving,
            error: messages.saveError,
            conflict: messages.conflict,
        }[this.status];
    },

    // ── Problems ────────────────────────────────────────────────────────────
    issuesAt(prefix) {
        return this.issues.filter((i) => i.path === prefix || i.path.startsWith(`${prefix}.`));
    },
    /** Issues that belong on the General tab (everything that is not about steps). */
    get generalIssues() {
        return this.issues.filter((i) => !i.path.startsWith('steps'));
    },
    goTo(issue) {
        const p = issue.path.split('.');
        this.showIssues = false;
        if (p[0] === 'steps') {
            this.tab = 'form';
            this.stepSel = +p[1] || 0;
            this.sel = p[2] === 'fields' ? { step: +p[1], field: +p[3] } : null;
        } else {
            this.tab = 'general';
        }
    },

    // ── General ─────────────────────────────────────────────────────────────
    get numberExample() {
        const y = String(new Date().getFullYear());
        return (this.d.numbering || '').replace('{YYYY}', y).replace('{YY}', y.slice(-2)).replace(/\{(#+)\}/, (m, h) => '1'.padStart(h.length, '0'));
    },
    get allFields() {
        return this.d.steps.flatMap((s, si) => s.fields.map((f, fi) => ({ f, si, fi })));
    },
    /** Fields that can be the title, the site or the date. */
    fieldsOfTypes(types) {
        return this.allFields.map((x) => x.f).filter((f) => types.includes(f.type));
    },

    // ── Steps and fields ────────────────────────────────────────────────────
    addStep() {
        this.d.steps.push({ _id: uid(), name: { el: messages.newStep.replace(':n', this.d.steps.length + 1), en: '' }, fields: [] });
        this.stepSel = this.d.steps.length - 1;
    },
    removeStep(i) {
        if (this.d.steps[i].fields.length && !window.confirm(messages.confirmStep)) return;
        const gone = this.d.steps[i].fields.map((f) => f.key);
        this.d.steps.splice(i, 1);
        this.dropReferences(gone);
        this.sel = null;
        this.stepSel = Math.max(0, Math.min(this.stepSel, this.d.steps.length - 1));
    },
    moveStep(i, by) {
        const j = i + by;
        if (j < 0 || j >= this.d.steps.length) return;
        const [s] = this.d.steps.splice(i, 1);
        this.d.steps.splice(j, 0, s);
        this.stepSel = j;
        this.sel = null;
    },
    addField(type, step = this.stepSel) {
        if (!this.d.steps.length) this.addStep();
        step = Math.min(step, this.d.steps.length - 1);
        const label = messages.types[type];
        const f = this.shapeField({ type, label: { el: label, en: '' } });
        f._new = true;
        f.key = this.uniqueKey(slug(label) || 'field');
        this.prepareType(f);
        this.d.steps[step].fields.push(f);
        this.sel = { step, field: this.d.steps[step].fields.length - 1 };
    },
    uniqueKey(base, except = null) {
        const taken = this.allFields.map((x) => x.f).filter((f) => f !== except).map((f) => f.key);
        let key = /^[a-z]/.test(base) ? base : `f_${base}`;
        key = key.slice(0, 36);
        let n = 2;
        const root = key;
        while (taken.includes(key)) key = `${root}_${n++}`;
        return key;
    },
    get field() {
        return this.sel && this.sel.field !== undefined ? this.d.steps[this.sel.step]?.fields[this.sel.field] : null;
    },
    select(step, field) {
        this.sel = { step, field };
        this.stepSel = step;
    },
    labelChanged(f) {
        if (f._new && !f._keyTouched) f.key = this.uniqueKey(slug(f.label.el || f.label.en) || 'field', f);
    },
    duplicateField() {
        const f = JSON.parse(JSON.stringify(this.field));
        f._id = uid();
        f._new = true;
        f._keyTouched = false;
        f.key = this.uniqueKey(`${f.key}_2`);
        f.options.forEach((o) => (o._id = uid()));
        f.items.forEach((i) => (i._id = uid()));
        this.d.steps[this.sel.step].fields.splice(this.sel.field + 1, 0, f);
        this.sel = { step: this.sel.step, field: this.sel.field + 1 };
    },
    removeField() {
        const key = this.field.key;
        const used = this.allFields.filter((x) => x.f.when?.field === key);
        if (used.length && !window.confirm(messages.confirmFieldUsed.replace(':n', used.length))) return;
        this.d.steps[this.sel.step].fields.splice(this.sel.field, 1);
        this.dropReferences([key]);
        this.sel = null;
    },
    /** Forget everything that pointed at removed fields: conditions, flags and the title/site/date choices. */
    dropReferences(keys) {
        for (const x of this.allFields) {
            if (keys.includes(x.f.when?.field)) x.f.when = null;
            if (keys.includes(x.f.required_when_flagged)) x.f.required_when_flagged = null;
            if (keys.includes(x.f.site_field)) x.f.site_field = '';
        }
        for (const k of ['title_field', 'site_field', 'document_field', 'date_field']) if (keys.includes(this.d[k])) this.d[k] = '';
    },
    setType(f, type) {
        f.type = type;
        this.prepareType(f);
    },
    /** Make the field fit its type: items for a checklist, options for a choice, no flags where they make no sense. */
    prepareType(f) {
        const type = f.type;
        if (['choice', 'multi'].includes(type) && !f.options.length) {
            f.options = [1, 2].map((n) => ({ _id: uid(), _new: true, value: `option_${n}`, label: { el: `${messages.option} ${n}`, en: '' } }));
        }
        if (type === 'checklist' && !f.items.length) this.addItem(f, false);
        if (WIDE_TYPES.includes(type)) f.half = false;
        if (['note', 'user'].includes(type)) f.required = false;
        if (!['text', 'textarea'].includes(type)) f.required_when_flagged = null;
        if (type !== 'document') {
            f.prefixes = '';
            f.site_field = '';
        }
        if (type !== 'number') {
            f.unit = '';
            f.max = '';
            f.flag_over = false;
        }
        if (type !== 'text') {
            f.large = false;
            f.suggest = '';
            f.suggest_new = false;
        }
        if (!['text', 'choice', 'checklist', 'number', 'multi', 'site'].includes(type)) f.carry = false;
    },
    addOption(f) {
        const n = f.options.length + 1;
        f.options.push({ _id: uid(), _new: true, value: `option_${n}`, label: { el: '', en: '' } });
        this.$nextTick(() => this.$root.querySelector('[data-option-input]:last-of-type')?.focus());
    },
    optionChanged(f, o) {
        if (!o._new) return;
        let v = slug(o.label.el || o.label.en, 40) || `option_${f.options.indexOf(o) + 1}`;
        const taken = f.options.filter((x) => x !== o).map((x) => x.value);
        let n = 2;
        const root = v;
        while (taken.includes(v)) v = `${root}_${n++}`;
        o.value = v;
    },
    moveOption(f, i, by) {
        const j = i + by;
        if (j < 0 || j >= f.options.length) return;
        const [o] = f.options.splice(i, 1);
        f.options.splice(j, 0, o);
    },

    // ── Checklist items ─────────────────────────────────────────────────────
    itemKey(f, except = null) {
        const taken = f.items.filter((i) => i !== except).map((i) => i.key);
        let n = f.items.length + 1;
        let key;
        do key = `c${String(n++).padStart(2, '0')}`;
        while (taken.includes(key));
        return key;
    },
    addItem(f, focus = true) {
        f.items.push({ _id: uid(), _new: true, key: this.itemKey(f), label: { el: '', en: '' } });
        if (focus) this.$nextTick(() => this.$root.querySelector('[data-item-input]:last-of-type')?.focus());
    },
    /** A new item's key follows its label; once saved with a key, the key stays put. */
    itemChanged(f, item) {
        if (!item._new) return;
        let k = slug(item.label.el || item.label.en, 36) || this.itemKey(f, item);
        if (!/^[a-z]/.test(k)) k = `c_${k}`;
        const taken = f.items.filter((i) => i !== item).map((i) => i.key);
        let n = 2;
        const root = k;
        while (taken.includes(k)) k = `${root}_${n++}`;
        item.key = k;
    },
    moveItem(f, i, by) {
        const j = i + by;
        if (j < 0 || j >= f.items.length) return;
        const [it] = f.items.splice(i, 1);
        f.items.splice(j, 0, it);
    },

    // ── Conditions ──────────────────────────────────────────────────────────
    /** The fields before the selected one that satisfy a predicate. */
    earlier(pred) {
        const out = [];
        for (const x of this.allFields) {
            if (x.f === this.field) break;
            if (pred(x.f)) out.push(x.f);
        }
        return out;
    },
    /** Earlier choice fields a condition can depend on. */
    conditionSources() {
        return this.earlier((f) => ['choice', 'multi'].includes(f.type));
    },
    /** Earlier checklists a "required when NO" rule can point at. */
    checklistSources() {
        return this.earlier((f) => f.type === 'checklist');
    },
    fieldByKey(key) {
        return this.allFields.find((x) => x.f.key === key)?.f;
    },
    toggleCondition(f, on) {
        const sources = this.conditionSources();
        const src = sources[sources.length - 1];
        f.when = on && src ? { field: src.key, in: [], not: null } : null;
    },
    toggleFlagged(f, on) {
        const sources = this.checklistSources();
        // With several checklists the usual choice is "any of them": a deviation in either one asks for the text.
        f.required_when_flagged = on && sources.length ? (sources.length > 1 ? '*' : sources[0].key) : null;
    },
    whenOp(f) {
        return f.when?.not ? 'not' : 'in';
    },
    setWhenOp(f, op) {
        const values = f.when.in ?? f.when.not ?? [];
        f.when = { field: f.when.field, in: op === 'in' ? values : null, not: op === 'not' ? values : null };
    },
    whenValues(f) {
        return f.when?.in ?? f.when?.not ?? [];
    },
    toggleWhenValue(f, v) {
        const op = this.whenOp(f);
        const values = [...this.whenValues(f)];
        const i = values.indexOf(v);
        i === -1 ? values.push(v) : values.splice(i, 1);
        f.when = { field: f.when.field, in: op === 'in' ? values : null, not: op === 'not' ? values : null };
    },
    whenText(f) {
        if (!f.when) return '';
        const src = this.fieldByKey(f.when.field);
        const labels = this.whenValues(f).map((v) => this.tr(src?.options.find((o) => o.value === v)?.label) || v);
        return `${this.tr(src?.label) || f.when.field} ${this.whenOp(f) === 'not' ? '≠' : '='} ${labels.join(' / ') || '…'}`;
    },
    /** Can this field take the "required" and "half width" settings? */
    canRequire(f) {
        return !['note', 'user'].includes(f.type);
    },
    canHalf(f) {
        return !WIDE_TYPES.includes(f.type);
    },
    isInput(f) {
        return INPUT_TYPES.includes(f.type);
    },

    // ── Lists: drag to reorder ──────────────────────────────────────────────
    /**
     * Sortable moves DOM nodes, but Alpine owns them: put the node back where it was and change
     * the array instead, so Alpine re-renders. `list(el)` returns the array an element shows.
     */
    sortable(el, list, group = null) {
        Sortable.create(el, {
            group: group ?? undefined,
            handle: '[data-handle]',
            draggable: '[data-sort]',
            animation: 150,
            ghostClass: 'opacity-40',
            onEnd: (e) => {
                const { from, to, item, oldDraggableIndex: oldIndex, newDraggableIndex: newIndex } = e;
                if (from === to && oldIndex === newIndex) return;
                to.removeChild(item);
                const ref = [...from.querySelectorAll(':scope > [data-sort]')][oldIndex] ?? null;
                from.insertBefore(item, ref);
                const source = list(from);
                const target = list(to);
                const [moved] = source.splice(oldIndex, 1);
                target.splice(newIndex, 0, moved);
                this.afterSort(moved);
            },
        });
    },
    afterSort(moved) {
        // Keep the selection on whatever was moved.
        for (const [si, s] of this.d.steps.entries()) {
            const fi = s.fields.indexOf(moved);
            if (fi !== -1) {
                this.sel = { step: si, field: fi };
                this.stepSel = si;
                return;
            }
        }
    },

    // ── Preview ─────────────────────────────────────────────────────────────
    async openPreview() {
        this.preview = { open: true, html: '', loading: true };
        try {
            const res = await fetch(urls.preview, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ definition: clean(this.d) }),
            });
            this.preview.html = res.ok ? await res.text() : `<p class="text-bad">HTTP ${res.status}</p>`;
        } catch (e) {
            this.preview.html = `<p class="text-bad">${messages.saveError}</p>`;
        }
        this.preview.loading = false;
    },

    // ── Publishing ──────────────────────────────────────────────────────────
    get changes() {
        if (!this.published) return null;
        const keys = (steps) => steps.flatMap((s) => s.fields.map((f) => f.key));
        const now = keys(this.d.steps);
        const before = keys(this.published.steps || []);
        return {
            fieldsAdded: now.filter((k) => !before.includes(k)).length,
            fieldsRemoved: before.filter((k) => !now.includes(k)).length,
        };
    },
    async publish(form) {
        this.publishing = true;
        if (this.status !== 'saved' && !(await this.save())) {
            this.publishing = false;
            return;
        }
        if (this.issues.length) {
            this.publishing = false;
            this.showIssues = true;
            return;
        }
        this.status = 'saved';
        form.submit();
    },

    tr(v) {
        if (!v) return '';
        return (typeof v === 'string' ? v : v[messages.locale] || v.el || v.en || Object.values(v).find(Boolean)) || '';
    },
});
