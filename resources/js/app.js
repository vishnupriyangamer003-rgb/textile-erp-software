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

/**
 * Sidebar store — desktop mini-rail collapse persisted in localStorage, plus
 * mobile slide-over drawer state.
 */
Alpine.store('sidebar', {
    collapsed: false,
    mobileOpen: false,

    init() {
        this.collapsed = localStorage.getItem('erp-sidebar') === 'collapsed';
        this.syncHtmlClass();
    },

    syncHtmlClass() {
        document.documentElement.classList.toggle('sidebar-collapsed', this.collapsed);
    },

    toggleDesktop() {
        this.collapsed = ! this.collapsed;
        localStorage.setItem('erp-sidebar', this.collapsed ? 'collapsed' : 'expanded');
        this.syncHtmlClass();
    },

    toggleMobile() {
        this.mobileOpen = ! this.mobileOpen;
    },

    closeMobile() {
        this.mobileOpen = false;
    },
});

/**
 * Global form modal store — fetches existing create/edit views and handles
 * inline validation (422) + reload-on-success without leaving the index page.
 */
Alpine.store('formModal', {
    isOpen: false,
    loading: false,
    submitting: false,
    url: '',
    title: '',
    subtitle: '',
    size: '3xl',
    errorBanner: '',
    unmatchedErrors: [],

    bodyEl() {
        return document.getElementById('erp-form-modal-body');
    },

    async open(url, { title = 'Form', subtitle = '', size = '3xl' } = {}) {
        this.url = url;
        this.title = title || 'Form';
        this.subtitle = subtitle || '';
        this.size = size || '3xl';
        this.errorBanner = '';
        this.unmatchedErrors = [];
        this.submitting = false;
        this.loading = true;
        this.isOpen = true;
        document.body.classList.add('overflow-y-hidden');

        const body = this.bodyEl();
        if (body) {
            body.innerHTML = '';
        }

        try {
            const response = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'text/html',
                },
            });

            if (! response.ok) {
                this.errorBanner = 'Unable to load the form. Please try opening the page directly.';
                this.loading = false;
                return;
            }

            const html = await response.text();
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            const fragment = parsed.querySelector('[data-modal-content]');

            if (! fragment) {
                if (response.redirected && response.url) {
                    window.location.assign(response.url);
                    return;
                }
                this.errorBanner = 'Unable to display this form inside a modal.';
                this.loading = false;
                return;
            }

            if (body) {
                body.innerHTML = '';
                body.appendChild(document.importNode(fragment, true));

                body.querySelectorAll('a.btn-ghost').forEach((anchor) => {
                    if (anchor.textContent.trim().toLowerCase() === 'cancel') {
                        anchor.addEventListener('click', (event) => {
                            event.preventDefault();
                            this.close();
                        });
                    }
                });

                Alpine.initTree(body);
                this.loading = false;

                requestAnimationFrame(() => {
                    const firstField = body.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
                    firstField?.focus();
                });
            } else {
                this.loading = false;
            }
        } catch {
            this.errorBanner = 'Network error while loading the form.';
            this.loading = false;
        }
    },

    close() {
        this.isOpen = false;
        this.loading = false;
        this.submitting = false;
        this.errorBanner = '';
        this.unmatchedErrors = [];
        document.body.classList.remove('overflow-y-hidden');

        const body = this.bodyEl();
        if (body) {
            body.innerHTML = '';
        }
    },

    clearFieldErrors(container) {
        container.querySelectorAll('.modal-field-error').forEach((el) => el.remove());
        container.querySelectorAll('[data-modal-invalid]').forEach((el) => {
            el.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500/30');
            el.removeAttribute('data-modal-invalid');
        });
    },

    inputNameFromKey(key) {
        const parts = key.split('.');
        return parts[0] + parts.slice(1).map((part) => `[${part}]`).join('');
    },

    findField(container, key) {
        const candidates = [this.inputNameFromKey(key), key];
        if (key === 'options' || key.startsWith('options.')) {
            candidates.push('options_text');
        }

        for (const name of candidates) {
            const escaped = window.CSS?.escape ? CSS.escape(name) : name.replace(/"/g, '\\"');
            const el = container.querySelector(`[name="${escaped}"]:not([type="hidden"])`);
            if (el) return el;
        }

        return null;
    },

    renderFieldErrors(container, errors) {
        const unmatched = [];
        let firstInvalid = null;

        for (const [key, rawMessages] of Object.entries(errors || {})) {
            const messages = Array.isArray(rawMessages) ? rawMessages : [String(rawMessages)];
            const field = this.findField(container, key);

            if (! field) {
                unmatched.push(...messages);
                continue;
            }

            if (! firstInvalid) firstInvalid = field;
            field.setAttribute('data-modal-invalid', '1');
            field.classList.add('border-rose-500', 'ring-1', 'ring-rose-500/30');

            const errorNode = document.createElement('p');
            errorNode.className = 'modal-field-error mt-1 text-xs font-medium text-rose-600 dark:text-rose-400';
            errorNode.textContent = messages[0];

            const targetParent = field.closest('div') || field.parentElement;
            targetParent?.appendChild(errorNode);
        }

        this.unmatchedErrors = unmatched;
        firstInvalid?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        firstInvalid?.focus();
    },

    async handleSubmit(event) {
        const form = event.target;
        if (! (form instanceof HTMLFormElement)) return;
        if ((form.method || 'GET').toUpperCase() === 'GET') return;

        event.preventDefault();
        if (this.submitting) return;

        const body = this.bodyEl();
        const submitButtons = [...form.querySelectorAll('button[type="submit"]'), ...document.querySelectorAll(`button[form="${form.id}"][type="submit"]`)];

        this.submitting = true;
        this.errorBanner = '';
        this.unmatchedErrors = [];
        if (body) this.clearFieldErrors(body);
        submitButtons.forEach((btn) => { btn.disabled = true; });

        try {
            const formData = new FormData(form);
            if (event.submitter?.name) {
                formData.append(event.submitter.name, event.submitter.value || '');
            }

            const response = await fetch(form.action, {
                method: 'POST',
                body: formData,
                redirect: 'manual',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (response.status === 422) {
                const payload = await response.json().catch(() => ({}));
                this.errorBanner = payload.message || 'Please fix the highlighted errors.';
                if (body) this.renderFieldErrors(body, payload.errors);
                return;
            }

            if (response.status === 403 || response.status >= 400) {
                const payload = await response.json().catch(() => ({}));
                this.errorBanner = payload.message || 'This action could not be completed.';
                return;
            }

            if (form.hasAttribute('data-modal-stay')) {
                await this.open(this.url, {
                    title: this.title,
                    subtitle: this.subtitle,
                    size: this.size,
                });
                return;
            }

            this.close();
            window.location.reload();
        } catch {
            this.errorBanner = 'Network error while saving. Please try again.';
        } finally {
            this.submitting = false;
            submitButtons.forEach((btn) => { btn.disabled = false; });
        }
    },
});

document.addEventListener('click', (event) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
        return;
    }

    const link = event.target.closest('a[data-modal-form]');
    if (! link) return;

    event.preventDefault();
    Alpine.store('formModal').open(link.href, {
        title: link.dataset.modalTitle || link.textContent.trim(),
        subtitle: link.dataset.modalSubtitle || '',
        size: link.dataset.modalSize || '3xl',
    });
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
