import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import formBuilder, { slug } from './form-builder';
import inspectionForm from './inspection-form';
import profileSignature from './profile-signature';

Alpine.plugin(collapse);

import { send } from './http';

Alpine.data('toast', () => ({
    open: false,
    text: '',
    timer: null,
    show(text) {
        this.text = text;
        this.open = true;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => (this.open = false), 2600);
    },
}));

// Theme: system → light → dark. Saved in this browser and, when signed in, on the account.
Alpine.data('themeToggle', (url, signedIn) => ({
    pref: document.documentElement.dataset.themePref || 'system',
    labels: {},
    init() {
        this.labels = JSON.parse(this.$el.dataset.labels || '{}');
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => this.apply());
    },
    apply() {
        const dark = this.pref === 'dark' || (this.pref === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        document.documentElement.dataset.themePref = this.pref;
        window.dispatchEvent(new CustomEvent('themechange'));
    },
    cycle() {
        const order = ['system', 'light', 'dark'];
        this.pref = order[(order.indexOf(this.pref) + 1) % order.length];
        try {
            localStorage.setItem('theme', this.pref);
        } catch (e) {
            /* private mode */
        }
        this.apply();
        if (signedIn) send(url, 'POST', { theme: this.pref }).catch(() => {});
    },
}));

Alpine.data('inspectionForm', inspectionForm);
Alpine.data('formBuilder', formBuilder);
Alpine.data('profileSignature', profileSignature);
window.formKeySlug = (text) => slug(text).replace(/_/g, '-');

window.Alpine = Alpine;
Alpine.start();
