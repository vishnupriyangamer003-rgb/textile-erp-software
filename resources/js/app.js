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

/**
 * Lottie animations are opt-in.
 *
 * The player is ~375 kB, so it is code-split and only pulled in on pages that
 * actually contain a <lottie-player> element. Vite emits it as a separate chunk,
 * meaning the landing page, login screen and dashboard never pay for it.
 *
 * Runs after DOM parse because app.js is loaded as a module (deferred), so the
 * custom elements are already in the document by this point.
 */
if (document.querySelector('lottie-player')) {
    import('@lottiefiles/lottie-player').catch((error) => {
        // Decorative only — a failed animation must never break the page.
        console.warn('[lottie] player failed to load', error);
    });
}
