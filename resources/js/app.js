import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

/**
 * Theme store — 'light' | 'dark'. Persisted in localStorage and mirrored
 * onto <html class="dark"> so Tailwind's dark: variants switch instantly.
 */
Alpine.store('theme', {
    mode: 'light',

    init() {
        const stored = localStorage.getItem('erp-theme');
        const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

        this.mode = stored ?? (prefersDark ? 'dark' : 'light');
        this.apply();
    },

    apply() {
        document.documentElement.classList.toggle('dark', this.mode === 'dark');
        document.documentElement.style.colorScheme = this.mode;
    },

    toggle() {
        this.mode = this.mode === 'dark' ? 'light' : 'dark';
        localStorage.setItem('erp-theme', this.mode);
        this.apply();
    },
});

Alpine.start();
