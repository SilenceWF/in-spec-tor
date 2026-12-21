import { toast } from './http';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/** Shrink a phone photo before it is sent: long side 1600px, JPEG. Falls back to the original file. */
async function shrink(file, maxSide = 1600, quality = 0.82) {
    if (!file.type.startsWith('image/') || file.type === 'image/gif') return file;
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
        const w = Math.round(bitmap.width * scale);
        const h = Math.round(bitmap.height * scale);
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        canvas.getContext('2d').drawImage(bitmap, 0, 0, w, h);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
        if (!blob || blob.size >= file.size) return file;
        return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
    } catch (e) {
        return file;
    }
}

/** Text to compare while typing in a dropdown: no case, no accents. */
const lookFor = (s) => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();

const GREEK_LATIN = { Α: 'A', Β: 'B', Ε: 'E', Ζ: 'Z', Η: 'H', Ι: 'I', Κ: 'K', Μ: 'M', Ν: 'N', Ο: 'O', Ρ: 'P', Τ: 'T', Υ: 'Y', Χ: 'X' };

/** "The same value" the way the server sees it: no spaces or dashes, Greek capitals that look Latin become Latin (plates). */
const sameKey = (s) =>
    s
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toUpperCase()
        .replace(/[\s.\-_/]+/g, '')
        .replace(/[ΑΒΕΖΗΙΚΜΝΟΡΤΥΧ]/g, (c) => GREEK_LATIN[c]);
const sameValue = (a, b) => sameKey(a) === sameKey(b);

/**
 * The inspection form: one step per screen, a checklist of big tap targets, photos taken with the
 * camera, a signature pad, and a draft kept on the server (and in this browser) so nothing is lost
 * on a weak connection. The server checks everything again on submit.
 */
export default (cfg) => ({
    step: 0,
    data: {},
    missing: [],
    photos: {},
    sig: {},
    messages: cfg.messages,
    combo: {}, // per dropdown field: { open, items, loaded, loading, canAdd }
    method: {}, // per checklist: '' (not answered yet), 'all' (everything compliant, one tap) or 'items' (item by item)
    profileSignature: cfg.profileSignature || null,
    erpState: '', // '', 'searching', 'found', 'none', 'error'
    erpMsg: '',
    erpLast: '',
    erpFilled: {},
    erpTimer: null,
    doc: { prefix: '', site: '', number: '' }, // the document number as three parts: prefix · site code · number
    busy: false,
    submitting: false,
    dirty: false,
    saveState: '', // '', 'saving', 'saved', 'offline'
    savedAt: '',
    draftUrl: cfg.draftUrl,
    createUrl: cfg.createUrl,
    photoUrl: cfg.photoUrl,
    submitUrl: cfg.submitUrl,
    storeUrl: cfg.storeUrl,
    restored: false,
    timer: null,
    localKey: `inspection:${cfg.key}:${cfg.reference || 'new'}`,

    init() {
        const start = { ...cfg.answers };
        let local = null;
        if (!cfg.reference && !cfg.preview) {
            try {
                local = JSON.parse(localStorage.getItem(this.localKey) || 'null');
            } catch (e) {
                local = null;
            }
        }
        for (const f of cfg.fields) {
            let v = (local && local.data && local.data[f.key] !== undefined ? local.data : start)[f.key];
            if (f.type === 'checklist') {
                v = { ...(v && typeof v === 'object' ? v : {}) };
                const saved = (local && local.methods && local.methods[f.key]) || cfg.methods[f.key];
                this.method[f.key] = !f.confirmAll ? 'items' : saved || (Object.keys(v).length ? 'items' : '');
            } else if (f.type === 'multi') {
                v = Array.isArray(v) ? v : [];
            } else if (f.type === 'photos') {
                this.photos[f.key] = [...(cfg.photos[f.key] || [])];
                continue;
            } else if (f.type === 'signature') {
                // A saved signature on the profile is ready to use: it is applied when the form is sent.
                this.sig[f.key] = { saved: cfg.signatures[f.key] || null, data: '', drawing: false, redo: false, profile: !cfg.signatures[f.key] && !!cfg.profileSignature };
                continue;
            } else {
                v = v ?? '';
                // A new inspection starts at the current local date and time.
                if (f.type === 'datetime' && v === '' && !cfg.reference) {
                    const d = new Date();
                    d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
                    v = d.toISOString().slice(0, 16);
                }
            }
            this.data[f.key] = v;
        }
        this.initDocument();
        for (const f of cfg.fields) if (f.suggest) this.combo[f.key] = { open: false, items: [], loaded: false, loading: false, canAdd: false, q: '' };
        this.restored = !!local && !!local.data;
        // Fields filled from the ERP and not touched since (kept for the record).
        for (const k of cfg.erpFilled || []) if (this.data[k]) this.erpFilled[k] = this.data[k];
        if (cfg.reference && cfg.documentKey) this.erpLast = String(this.data[cfg.documentKey] || '').trim();
        this.$watch('data', () => this.changed(), { deep: true });
        this.$watch('method', () => this.changed(), { deep: true });
        this.$watch('step', () => this.$nextTick(() => this.fitPads()));
        window.addEventListener('beforeunload', (e) => {
            if (this.dirty && !this.submitting && !cfg.preview) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
        window.addEventListener('resize', () => this.fitPads());
        this.$nextTick(() => this.fitPads());
        this.dirty = false;
    },

    // ── document number: prefix · site code · number ────────────────────────
    documentField() {
        return cfg.fields.find((f) => f.type === 'document');
    },
    initDocument() {
        const f = this.documentField();
        if (!f) return;
        const m = String(this.data[f.key] || '').match(/^([^-]+)-([^-]+)-(\d+)$/u);
        const known = cfg.sites.map((s) => s.code);
        let remembered = '';
        try {
            remembered = localStorage.getItem('inspector:site') || '';
        } catch (e) {
            /* private mode */
        }
        const have = m ? m[2] : this.data[f.siteField] || '';
        this.doc = {
            prefix: m ? m[1] : f.prefixes[0] || '',
            site: have || (known.includes(remembered) ? remembered : known.length === 1 ? known[0] : ''),
            number: m ? m[3] : '',
        };
        if (m && !f.prefixes.includes(m[1])) f.prefixes.push(m[1]); // a record keeps the prefix it was made with
        this.syncDocument(false);
        this.$watch('doc', () => this.syncDocument(true), { deep: true });
    },
    siteName(code) {
        return cfg.sites.find((s) => s.code === code)?.name ?? '';
    },
    syncDocument(search) {
        const f = this.documentField();
        const d = this.doc;
        this.data[f.key] = d.prefix && d.site && d.number ? `${d.prefix}-${d.site}-${d.number}` : '';
        if (f.siteField) this.data[f.siteField] = d.site;
        if (d.site) {
            try {
                localStorage.setItem('inspector:site', d.site);
            } catch (e) {
                /* private mode */
            }
        }
        if (search) {
            clearTimeout(this.erpTimer);
            this.erpTimer = setTimeout(() => this.lookupErp(), 700);
        }
    },

    // ── answers and conditions ──────────────────────────────────────────────
    field(k) {
        return cfg.fields.find((f) => f.key === k);
    },
    applies(k) {
        const w = this.field(k)?.when;
        if (!w) return true;
        const raw = this.data[w.field];
        const values = (Array.isArray(raw) ? raw : raw === '' || raw == null ? [] : [raw]).map(String);
        if (w.in) return values.some((v) => w.in.includes(v));
        return values.length > 0 && !values.some((v) => (w.not || []).includes(v));
    },
    answered(k) {
        return Object.values(this.data[k] || {}).filter(Boolean).length;
    },
    count(k, value) {
        return Object.values(this.data[k] || {}).filter((v) => v === value).length;
    },
    flagged(k) {
        // "*" = any deviation in the form: a "No" in a checklist, or a measurement over its limit.
        if (k === '*') return cfg.fields.some((f) => (f.type === 'checklist' && this.count(f.key, 'no') > 0) || (f.type === 'number' && this.isOver(f.key)));
        return this.count(k, 'no') > 0;
    },
    isOver(k) {
        const f = this.field(k);
        if (!f || f.max == null || !f.flagOver || !this.applies(k)) return false;
        const v = parseFloat(String(this.data[k] ?? '').replace(',', '.'));
        return !Number.isNaN(v) && v > Number(f.max);
    },
    isRequired(f) {
        return f.required || (f.flagged && this.flagged(f.flagged));
    },
    empty(f) {
        const v = this.data[f.key];
        if (f.type === 'checklist') return this.answered(f.key) < f.items;
        if (f.type === 'photos') return (this.photos[f.key] || []).filter((p) => p.id).length === 0;
        if (f.type === 'signature') return !(this.sig[f.key].data || this.sig[f.key].profile || (this.sig[f.key].saved && !this.sig[f.key].redo));
        return Array.isArray(v) ? v.length === 0 : String(v ?? '').trim() === '';
    },
    missingIn(i) {
        return cfg.fields
            .filter((f) => f.step === i && f.type !== 'note' && f.type !== 'user' && this.applies(f.key) && (f.type === 'checklist' || this.isRequired(f)) && this.empty(f))
            .map((f) => f.key);
    },
    done(i) {
        return this.missingIn(i).length === 0;
    },

    // ── navigation ──────────────────────────────────────────────────────────
    go(i) {
        this.step = Math.max(0, Math.min(cfg.steps - 1, i));
        this.missing = [];
        window.scrollTo({ top: 0, behavior: 'smooth' });
    },
    next() {
        this.missing = this.missingIn(this.step);
        if (this.missing.length) return this.warn();
        this.go(this.step + 1);
    },
    submit(e) {
        if (cfg.preview) return e.preventDefault();
        // "Save draft" skips the checks; everything else is checked here and again on the server.
        if (e.submitter?.value === 'draft') {
            this.submitting = true;
            this.forget();
            return;
        }
        for (let i = 0; i < cfg.steps; i++) {
            const m = this.missingIn(i);
            if (m.length) {
                e.preventDefault();
                this.step = i;
                this.missing = m;
                this.warn();
                return;
            }
        }
        this.submitting = true;
        this.forget();
    },
    warn() {
        const labels = this.missing.map((k) => this.field(k).label).join(' · ');
        toast(`${cfg.messages.missing}: ${labels}`);
        this.$nextTick(() => document.getElementById('f-' + this.missing[0])?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
    },

    // ── draft: browser backup + server autosave ─────────────────────────────
    changed() {
        this.dirty = true;
        if (cfg.preview) return;
        try {
            if (!cfg.reference) localStorage.setItem(this.localKey, JSON.stringify({ data: this.data, methods: this.method, at: Date.now() }));
        } catch (e) {
            /* private mode */
        }
        if (cfg.autosave) {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.save(), 1500);
        }
    },
    forget() {
        try {
            localStorage.removeItem(this.localKey);
        } catch (e) {
            /* ignore */
        }
    },
    discardRestored() {
        this.forget();
        window.location.reload();
    },
    payload() {
        const photos = {};
        for (const [k, list] of Object.entries(this.photos)) photos[k] = list.filter((p) => p.id).map((p) => p.id);
        return { data: this.data, photos, methods: this.method, erp: this.erpKeys() };
    },
    /** Save the draft on the server. Creates it the first time, then updates it. */
    async save() {
        if (cfg.preview || !cfg.autosave || this.busy) return null;
        this.busy = true;
        this.saveState = 'saving';
        try {
            const res = await fetch(this.draftUrl || this.createUrl, {
                method: this.draftUrl ? 'PUT' : 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(this.payload()),
            });
            if (!res.ok) throw new Error(String(res.status));
            const out = await res.json();
            if (!this.draftUrl) {
                // From now on the form belongs to this draft: final submit updates it instead of creating another.
                this.draftUrl = out.update_url;
                this.photoUrl = out.photo_url;
                this.submitUrl = out.submit_url;
                this.localKey = `inspection:${cfg.key}:${out.reference}`;
                history.replaceState(null, '', out.edit_url);
            }
            this.saveState = 'saved';
            this.savedAt = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            this.dirty = false;
            return out;
        } catch (e) {
            this.saveState = 'offline';
            return null;
        } finally {
            this.busy = false;
        }
    },

    // ── "everything compliant" ──────────────────────────────────────────────
    /** One tap for a whole checklist: 'all' records every item as ΝΑΙ; 'items' opens them (preset to ΝΑΙ) to change the exceptions. */
    setMethod(k, m) {
        const f = this.field(k);
        if (this.method[k] === m) return;
        if (m === 'all' && Object.values(this.data[k] || {}).some((v) => v === 'no' || v === 'na') && !window.confirm(cfg.messages.resetAll)) return;
        for (const ik of f.itemKeys) {
            if (m === 'all' || !this.data[k][ik]) this.data[k][ik] = 'yes';
        }
        this.method[k] = m;
    },

    // ── signature: saved on the profile or drawn ────────────────────────────
    useSaved(key) {
        this.sig[key].profile = true;
        this.sig[key].data = '';
    },
    drawInstead(key) {
        this.sig[key].profile = false;
        this.$nextTick(() => this.fitPads());
    },

    // ── ERP: type the document number, the rest fills in ────────────────────
    erpKeys() {
        return Object.keys(this.erpFilled).filter((k) => this.data[k] !== undefined && this.data[k] !== '' && this.data[k] === this.erpFilled[k]);
    },
    async lookupErp() {
        if (!cfg.erpUrl || !cfg.documentKey || cfg.preview) return;
        const n = String(this.data[cfg.documentKey] || '').trim();
        if (n === this.erpLast) return;
        // A document row is looked up only once the number looks complete.
        if (this.documentField() && this.doc.number.length < 4) {
            this.erpState = '';
            return;
        }
        if (!/^[\p{L}\p{N}][\p{L}\p{N}._\/ -]{2,39}$/u.test(n)) {
            this.erpState = '';
            return;
        }
        // A new number: take back what the previous one filled in, unless it was changed by hand.
        for (const k of this.erpKeys()) this.data[k] = '';
        this.erpFilled = {};
        this.erpLast = n;
        this.erpState = 'searching';
        this.erpMsg = cfg.messages.erpSearching;
        try {
            const res = await fetch(`${cfg.erpUrl}?number=${encodeURIComponent(n)}&form=${encodeURIComponent(cfg.erpForm)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) throw new Error(String(res.status));
            const out = await res.json();
            if (n !== String(this.data[cfg.documentKey] || '').trim()) return; // typed on meanwhile
            if (!out.enabled) {
                this.erpState = '';
                return;
            }
            if (out.error) {
                this.erpState = 'error';
                this.erpMsg = cfg.messages.erpError;
                this.erpLast = '';
                return;
            }
            if (!out.found) {
                this.erpState = 'none';
                this.erpMsg = cfg.messages.erpNone;
                return;
            }
            const names = [];
            for (const [k, v] of Object.entries(out.fields || {})) {
                if (String(this.data[k] ?? '') === '') {
                    this.data[k] = v;
                    this.erpFilled[k] = v;
                    names.push(this.field(k)?.label ?? k);
                }
            }
            this.erpState = 'found';
            this.erpMsg = cfg.messages.erpFound.replace(':fields', names.join(', ') || '—');
        } catch (e) {
            this.erpState = 'error';
            this.erpMsg = cfg.messages.erpError;
            this.erpLast = '';
        }
    },

    // ── dropdown with typing: known values (ERP + added by people), or type a new one ──
    /** typing = true narrows the list to what was typed; opening by tap or focus shows everything. */
    async comboOpen(k, force = false, typing = false) {
        const c = this.combo[k];
        if (!c) return;
        c.q = typing ? String(this.data[k] ?? '') : '';
        // Bring the field to the top, clear of the action bar, so the list that drops down is fully visible.
        const wasOpen = c.open;
        c.open = true;
        if (!wasOpen) setTimeout(() => document.getElementById('f-' + k)?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 80);
        if (!c.loaded && !c.loading && cfg.lookupUrl) await this.comboLoad(k, force);
    },
    comboAnyOpen() {
        return Object.values(this.combo).some((c) => c.open);
    },
    comboClose(k) {
        if (this.combo[k]) this.combo[k].open = false;
    },
    async comboLoad(k) {
        const c = this.combo[k];
        c.loading = true;
        try {
            const res = await fetch(`${cfg.lookupUrl}/${this.field(k).suggest}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (res.ok) {
                const out = await res.json();
                c.items = out.items || [];
                c.canAdd = !!out.can_add;
                c.loaded = true;
            }
        } catch (e) {
            /* the field still takes typed text */
        } finally {
            c.loading = false;
        }
    },
    comboShown(k) {
        const q = lookFor(this.combo[k].q);
        const items = this.combo[k].items;
        return (q ? items.filter((v) => lookFor(v).includes(q)) : items).slice(0, 100);
    },
    comboPick(k, v) {
        this.data[k] = v;
        this.combo[k].open = false;
    },
    comboCanAdd(k) {
        const c = this.combo[k];
        const v = String(this.data[k] ?? '').trim();
        return c.canAdd && c.loaded && v.length >= 2 && /^[\p{L}\p{N}][\p{L}\p{N} .\/-]*$/u.test(v) && !c.items.some((x) => sameValue(x, v));
    },
    async comboAdd(k) {
        const c = this.combo[k];
        const value = String(this.data[k] ?? '').trim();
        try {
            const res = await fetch(`${cfg.lookupUrl}/${this.field(k).suggest}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ value }),
            });
            if (!res.ok) throw new Error(String(res.status));
            const out = await res.json();
            if (!c.items.includes(out.value)) c.items = [...c.items, out.value].sort((a, b) => a.localeCompare(b));
            this.data[k] = out.value;
            c.open = false;
        } catch (e) {
            toast(this.messages.addFailed);
        }
    },

    // ── photos ──────────────────────────────────────────────────────────────
    async addPhotos(key, fileList) {
        if (cfg.preview) return;
        const files = Array.from(fileList || []);
        if (!files.length) return;
        // A photo needs a submission to belong to: make sure the draft exists first.
        if (!this.photoUrl) {
            clearTimeout(this.timer);
            const wait = async () => {
                for (let i = 0; i < 20 && this.busy; i++) await new Promise((r) => setTimeout(r, 150));
            };
            await wait();
            if (!this.photoUrl && !(await this.save())) return toast(cfg.messages.photoNeedsDraft);
        }
        for (const original of files) {
            const entry = { id: null, name: original.name, url: URL.createObjectURL(original), state: 'uploading' };
            this.photos[key].push(entry);
            const item = this.photos[key][this.photos[key].length - 1];
            try {
                const file = await shrink(original);
                const body = new FormData();
                body.append('field', key);
                body.append('photo', file, file.name);
                const res = await fetch(this.photoUrl, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                });
                if (!res.ok) {
                    let msg = '';
                    try {
                        msg = Object.values((await res.json()).errors || {}).flat()[0] || '';
                    } catch (e) {
                        /* not JSON */
                    }
                    throw new Error(msg || String(res.status));
                }
                const out = await res.json();
                item.id = out.id;
                item.state = 'done';
                this.dirty = true;
                this.changed();
            } catch (e) {
                this.photos[key].splice(this.photos[key].indexOf(item), 1);
                toast(`${cfg.messages.photoFailed}${e.message && !/^\d+$/.test(e.message) ? ': ' + e.message : ''}`);
            }
        }
    },
    /** A photo that has not finished uploading can be dropped; saved photos stay (only an admin removes those). */
    dropPending(key, item) {
        if (item.id) return;
        this.photos[key].splice(this.photos[key].indexOf(item), 1);
    },

    // ── signature pad ───────────────────────────────────────────────────────
    pad(key) {
        return this.$refs['pad-' + key];
    },
    fitPads() {
        for (const f of cfg.fields.filter((x) => x.type === 'signature')) {
            const c = this.pad(f.key);
            if (!c || !c.offsetWidth) continue;
            const dpr = window.devicePixelRatio || 1;
            const w = Math.round(c.offsetWidth * dpr);
            const h = Math.round(c.offsetHeight * dpr);
            if (c.width === w && c.height === h) continue;
            const keep = this.sig[f.key].data;
            c.width = w;
            c.height = h;
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, w, h);
            if (keep) {
                const img = new Image();
                img.onload = () => ctx.drawImage(img, 0, 0, w, h);
                img.src = keep;
            }
        }
    },
    startStroke(key, e) {
        if (cfg.preview) return;
        const c = this.pad(key);
        c.setPointerCapture(e.pointerId);
        const s = this.sig[key];
        s.drawing = true;
        const ctx = c.getContext('2d');
        const dpr = window.devicePixelRatio || 1;
        ctx.lineWidth = 2.4 * dpr;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#111';
        const p = this.point(c, e);
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
        ctx.lineTo(p.x + 0.01, p.y + 0.01);
        ctx.stroke();
    },
    moveStroke(key, e) {
        const s = this.sig[key];
        if (!s.drawing) return;
        const c = this.pad(key);
        const ctx = c.getContext('2d');
        const p = this.point(c, e);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
    },
    endStroke(key) {
        const s = this.sig[key];
        if (!s.drawing) return;
        s.drawing = false;
        s.data = this.pad(key).toDataURL('image/png');
        this.dirty = true;
    },
    point(c, e) {
        const r = c.getBoundingClientRect();
        return { x: ((e.clientX - r.left) / r.width) * c.width, y: ((e.clientY - r.top) / r.height) * c.height };
    },
    clearPad(key) {
        const c = this.pad(key);
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, c.width, c.height);
        this.sig[key].data = '';
    },
    redo(key) {
        this.sig[key].redo = true;
        this.$nextTick(() => this.fitPads());
    },
});
