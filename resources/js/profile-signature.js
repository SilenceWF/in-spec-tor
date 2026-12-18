/** The signature pad on the profile page: draw once, or upload a picture. The server re-draws it as a small PNG. */
export default () => ({
    mode: 'draw',
    drawn: '',
    drawing: false,
    init() {
        this.$nextTick(() => this.fit());
        window.addEventListener('resize', () => this.fit());
    },
    pad() {
        return this.$refs.pad;
    },
    fit() {
        const c = this.pad();
        if (!c || c.offsetWidth === 0) return;
        const dpr = window.devicePixelRatio || 1;
        const w = Math.round(c.offsetWidth * dpr);
        const h = Math.round(c.offsetHeight * dpr);
        if (c.width === w && c.height === h) return;
        c.width = w;
        c.height = h;
        this.clear();
    },
    clear() {
        const c = this.pad();
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, c.width, c.height);
        this.drawn = '';
    },
    point(e) {
        const c = this.pad();
        const r = c.getBoundingClientRect();
        return { x: ((e.clientX - r.left) / r.width) * c.width, y: ((e.clientY - r.top) / r.height) * c.height };
    },
    start(e) {
        const c = this.pad();
        c.setPointerCapture(e.pointerId);
        this.drawing = true;
        const ctx = c.getContext('2d');
        ctx.lineWidth = 2.4 * (window.devicePixelRatio || 1);
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#111';
        const p = this.point(e);
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
        ctx.lineTo(p.x + 0.01, p.y + 0.01);
        ctx.stroke();
    },
    move(e) {
        if (!this.drawing) return;
        const ctx = this.pad().getContext('2d');
        const p = this.point(e);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
    },
    end() {
        if (!this.drawing) return;
        this.drawing = false;
        this.drawn = this.pad().toDataURL('image/png');
    },
    beforeSubmit() {
        if (this.mode !== 'draw') this.drawn = '';
    },
});
