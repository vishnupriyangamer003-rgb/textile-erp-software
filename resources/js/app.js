/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

import './bootstrap';

import Alpine from 'alpinejs';
import Swal from 'sweetalert2/dist/sweetalert2.esm.min.js';
import { initSourceProtection } from './protection';

window.Alpine = Alpine;
window.Swal = Swal;

Alpine.data('erpNotificationCenter', (config = {}) => ({
    open: false,
    loading: false,
    search: '',
    unreadCount: Number(config.initialUnread || 0),
    items: [],
    indexUrl: config.indexUrl || '/notifications',
    readAllUrl: config.readAllUrl || '/notifications/read-all',
    readUrlTemplate: config.readUrlTemplate || '/notifications/__ID__/read',

    toggleModal() {
        if (this.open) {
            this.closeModal();
        } else {
            this.openModal();
        }
    },

    openModal() {
        this.open = true;
        this.load();
    },

    closeModal() {
        this.open = false;
    },

    async load() {
        this.loading = true;
        try {
            const url = new URL(this.indexUrl, window.location.origin);
            url.searchParams.set('format', 'json');
            if (this.search.trim() !== '') {
                url.searchParams.set('q', this.search.trim());
            }
            const res = await fetch(url.toString(), {
                headers: { Accept: 'application/json' },
            });
            if (res.ok) {
                const data = await res.json();
                this.unreadCount = Number(data.unread_count || 0);
                this.items = Array.isArray(data.items) ? data.items : [];
            }
        } catch (err) {
            console.warn('[notifications] load failed', err);
        } finally {
            this.loading = false;
        }
    },

    async markRead(item) {
        if (!item || item.is_read) return;
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const url = this.readUrlTemplate.replace('__ID__', String(item.id));
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
            },
        });
        if (res.ok) {
            item.is_read = true;
            this.unreadCount = Math.max(0, this.unreadCount - 1);
        }
    },

    async markAllRead() {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res = await fetch(this.readAllUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
            },
        });
        if (res.ok) {
            this.items.forEach((item) => {
                item.is_read = true;
            });
            this.unreadCount = 0;
        }
    },
}));

/**
 * Animated Super-Admin logout portal selector (SweetAlert2).
 */
window.erpSuperAdminLogoutPrompt = async (formId, redirectInputId, triggerEl = null) => {
    const form = document.getElementById(formId);
    const redirectInput = document.getElementById(redirectInputId);
    if (! form || ! redirectInput) return;

    const titleText = triggerEl?.dataset?.promptTitle || 'Where would you like to go?';
    const confirmButtonText = triggerEl?.dataset?.confirmLabel || 'Super-Admin Login';
    const denyButtonText = triggerEl?.dataset?.denyLabel || 'Admin / Company Login';

    const result = await Swal.fire({
        titleText,
        text: 'Choose which login portal to open after signing out.',
        icon: 'question',
        showCancelButton: true,
        showDenyButton: true,
        confirmButtonText,
        denyButtonText,
        cancelButtonText: 'Stay signed in',
        confirmButtonColor: '#4f46e5',
        denyButtonColor: '#0d9488',
        reverseButtons: false,
        customClass: {
            popup: 'rounded-2xl shadow-2xl border border-surface-line',
            confirmButton: 'rounded-lg px-4 py-2 text-sm font-semibold',
            denyButton: 'rounded-lg px-4 py-2 text-sm font-semibold',
            cancelButton: 'rounded-lg px-4 py-2 text-sm font-medium',
        },
    });

    if (result.isConfirmed) {
        redirectInput.value = 'superadmin';
        HTMLFormElement.prototype.submit.call(form);
    } else if (result.isDenied) {
        redirectInput.value = 'login';
        HTMLFormElement.prototype.submit.call(form);
    }
};

/**
 * Theme store — 'light' | 'dark'. Persisted in localStorage and mirrored
 * onto <html class="dark"> so Tailwind's dark: variants switch instantly.
 */
Alpine.store('theme', {
    mode: 'light',

    init() {
        const stored = localStorage.getItem('erp-theme');
        const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        // Phase 29 — company server-side default (set by the layout before
        // paint) beats the OS preference, but the user's own choice wins.
        const serverDefault = window.__ERP_DEFAULT_THEME || null;

        this.mode = stored
            ?? ((serverDefault === 'dark' || serverDefault === 'light') ? serverDefault : (prefersDark ? 'dark' : 'light'));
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
 * Motion / Fun-effects store — 'on' | 'off'. Persisted in localStorage and
 * mirrored onto <html class="no-motion"> so CSS & JS animations honour user
 * and OS reduced-motion preferences cleanly.
 */
Alpine.store('motion', {
    enabled: true,

    init() {
        const stored = localStorage.getItem('erp-motion');
        const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.enabled = stored ? stored !== 'off' : ! prefersReduced;
        this.apply();
    },

    apply() {
        document.documentElement.classList.toggle('no-motion', ! this.enabled);
    },

    toggle() {
        this.enabled = ! this.enabled;
        localStorage.setItem('erp-motion', this.enabled ? 'on' : 'off');
        this.apply();
        if (this.enabled) {
            launchTextileConfetti(18);
        }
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
        const stored = localStorage.getItem('erp-sidebar');
        // Phase 29 — sidebar_collapsed_default from the company theme applies
        // until the user collapses/expands it themselves (stored value wins).
        this.collapsed = stored === 'collapsed'
            || (stored !== 'expanded' && window.__ERP_SIDEBAR_DEFAULT === true);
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

/**
 * Flash messages reach us as JSON (see layouts/app.blade.php) rather than as
 * pre-rendered markup, because session messages routinely embed user input —
 * `Cannot delete "Acme"` — and SweetAlert2 parses its `title`/`text` params as
 * HTML. `titleText` is written with innerText, so the message stays inert text
 * while still wrapping naturally in the toast.
 *
 * Errors linger longer: they are the ones that need reading.
 */
/**
 * Zero-dependency textile-palette micro-confetti burst for mill milestones.
 * Self-cleans its <canvas> after ~1.5s and respects $store.motion.enabled.
 */
function launchTextileConfetti(count = 36) {
    if (document.documentElement.classList.contains('no-motion')) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const canvas = document.createElement('canvas');
    canvas.setAttribute('aria-hidden', 'true');
    canvas.style.cssText = 'position:fixed;inset:0;width:100vw;height:100vh;pointer-events:none;z-index:9999;';
    document.body.appendChild(canvas);

    const ctx = canvas.getContext('2d');
    if (! ctx) {
        canvas.remove();
        return;
    }

    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.floor(window.innerWidth * dpr);
    canvas.height = Math.floor(window.innerHeight * dpr);
    ctx.scale(dpr, dpr);

    const palette = ['#4f46e5', '#0d9488', '#f59e0b', '#e11d48', '#8b5cf6', '#06b6d4'];
    const cx = window.innerWidth * 0.5;
    const cy = window.innerHeight * 0.25;
    const pieces = Array.from({ length: count }, (_, i) => {
        const angle = (Math.PI * 2 * i) / count + (Math.random() - 0.5) * 0.4;
        const speed = 4 + Math.random() * 6;
        return {
            x: cx + (Math.random() - 0.5) * 80,
            y: cy + (Math.random() - 0.5) * 30,
            vx: Math.cos(angle) * speed,
            vy: Math.sin(angle) * speed - 3.5,
            size: 5 + Math.random() * 5,
            rot: Math.random() * Math.PI * 2,
            vr: (Math.random() - 0.5) * 0.25,
            color: palette[i % palette.length],
            life: 1,
        };
    });

    const start = performance.now();
    function frame(now) {
        const elapsed = now - start;
        ctx.clearRect(0, 0, window.innerWidth, window.innerHeight);

        let alive = false;
        for (const p of pieces) {
            p.x += p.vx;
            p.y += p.vy;
            p.vy += 0.24;
            p.vx *= 0.985;
            p.rot += p.vr;
            p.life = Math.max(0, 1 - elapsed / 1450);

            if (p.life > 0) {
                alive = true;
                ctx.save();
                ctx.globalAlpha = p.life;
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot);
                ctx.fillStyle = p.color;
                ctx.fillRect(-p.size / 2, -p.size / 3, p.size, p.size * 0.65);
                ctx.restore();
            }
        }

        if (alive && elapsed < 1500) {
            requestAnimationFrame(frame);
        } else {
            canvas.remove();
        }
    }

    requestAnimationFrame(frame);
}

/**
 * Smooth KPI count-up for numeric [data-countup] dashboard counters.
 */
function animateKpiCountUps() {
    if (document.documentElement.classList.contains('no-motion')) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    document.querySelectorAll('[data-countup]').forEach((el) => {
        const raw = (el.dataset.countup || '').trim();
        if (! raw || Number.isNaN(Number(raw))) return;

        const target = Number(raw);
        if (target === 0) return;

        const decimals = (raw.split('.')[1] || '').length;
        const duration = 550;
        const start = performance.now();

        function tick(now) {
            const progress = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);
            const current = target * eased;
            el.textContent = decimals > 0
                ? current.toFixed(decimals).replace(/\.?0+$/, '')
                : String(Math.round(current));

            if (progress < 1) {
                requestAnimationFrame(tick);
            } else {
                el.textContent = raw;
            }
        }

        requestAnimationFrame(tick);
    });
}

function showFlashToasts() {
    const payload = document.getElementById('erp-flash');
    if (! payload) return;

    let flash;
    try {
        flash = JSON.parse(payload.textContent || '{}');
    } catch {
        return; // Malformed payload — no toast beats a broken page.
    }

    const icons = ['success', 'error', 'info', 'warning'];
    let shouldCelebrate = Boolean(flash.celebrate);

    Object.entries(flash).forEach(([type, message]) => {
        if (type === 'celebrate') return;
        const text = String(message ?? '').trim();
        if (! text) return;

        if (type === 'success' && /\b(approved|posted|released|completed|dispatched|confirmed|created)\b/i.test(text)) {
            shouldCelebrate = true;
        }

        Swal.fire({
            toast: true,
            position: 'bottom-end', // clears the sticky top bar and account menu
            icon: icons.includes(type) ? type : 'info',
            titleText: text,
            showConfirmButton: false,
            timer: type === 'error' ? 8000 : 4500,
            timerProgressBar: true,
        });
    });

    if (shouldCelebrate) {
        launchTextileConfetti();
    }
}

/**
 * Destructive forms carry their question in `data-confirm` instead of an inline
 * `confirm()`. The dialog is async, so on accept the form is re-submitted with
 * the native submit() — which fires no submit event, so there is no loop — and
 * the pending flag stops a double-click from opening two dialogs.
 */
document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (! (form instanceof HTMLFormElement)) return;

    const question = form.dataset.confirm;
    if (! question) return;

    event.preventDefault();

    if (form.dataset.confirming === '1') return;
    form.dataset.confirming = '1';

    try {
        const { isConfirmed } = await Swal.fire({
            titleText: question, // innerText, never HTML
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, continue',
            cancelButtonText: 'Cancel',
            reverseButtons: true,
            focusCancel: true, // Escape/click-away are the safe default here
        });

        if (! isConfirmed) return;

        // Not form.requestSubmit(): that would re-fire submit and re-prompt.
        // Not form.submit(): an <input name="submit"> would shadow the method.
        HTMLFormElement.prototype.submit.call(form);
    } finally {
        delete form.dataset.confirming;
    }
});

showFlashToasts();
animateKpiCountUps();
initTabSessionIsolation();
initSoftNavigation();

Alpine.start();

/**
 * Smooth SPA-like soft navigation with hover prefetching, glowing top progress bar,
 * and adaptive brand skeleton shimmer inside #erp-main-content until URL content arrives.
 */
function initSoftNavigation() {
    const main = document.getElementById('erp-main-content');
    if (! main) return;

    const progressEl = document.getElementById('erp-nav-progress');
    const prefetchCache = new Map();
    const PREFETCH_TTL_MS = 15000;
    let activeController = null;
    let progressTimer = null;

    const isEligibleUrl = (rawHref, linkEl = null) => {
        if (! rawHref || rawHref.startsWith('#') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:') || rawHref.startsWith('javascript:')) {
            return null;
        }
        if (linkEl && (linkEl.hasAttribute('download') || linkEl.hasAttribute('data-no-soft-nav') || linkEl.target === '_blank')) {
            return null;
        }

        try {
            const url = new URL(rawHref, window.location.origin);
            if (url.origin !== window.location.origin) return null;

            const blockedPrefixes = ['/login', '/super-admin', '/logout', '/impersonation', '/reports/exports/'];
            if (blockedPrefixes.some((p) => url.pathname.startsWith(p))) return null;
            if (url.pathname.endsWith('/csv') || url.pathname.endsWith('/pdf') || url.pathname.endsWith('/export') || url.pathname.endsWith('/print')) {
                return null;
            }
            if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) {
                return null;
            }

            const eu = sessionStorage.getItem('erp-tab-user');
            if (eu && ! url.searchParams.has('_eu')) {
                url.searchParams.set('_eu', eu);
            }
            return url;
        } catch {
            return null;
        }
    };

    const startProgress = () => {
        if (! progressEl) return;
        clearInterval(progressTimer);
        progressEl.style.width = '18%';
        progressEl.classList.add('is-active');
        let pct = 18;
        progressTimer = setInterval(() => {
            pct = Math.min(88, pct + (90 - pct) * 0.16);
            progressEl.style.width = `${pct.toFixed(1)}%`;
        }, 120);
    };

    const finishProgress = () => {
        if (! progressEl) return;
        clearInterval(progressTimer);
        progressEl.style.width = '100%';
        setTimeout(() => {
            progressEl.classList.remove('is-active');
            setTimeout(() => {
                if (! progressEl.classList.contains('is-active')) {
                    progressEl.style.width = '0%';
                }
            }, 180);
        }, 120);
    };

    const renderSkeleton = (label) => {
        const safeLabel = (label || 'Loading page').replace(/[<>]/g, '').trim();
        main.innerHTML = `
            <div class="erp-nav-skeleton space-y-5" aria-busy="true" aria-label="Loading content">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="erp-skeleton-pill">
                        <span class="erp-skeleton-dot" aria-hidden="true"></span>
                        <span>Loading ${safeLabel}…</span>
                    </div>
                    <div class="erp-shimmer-line h-8 w-36"></div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="erp-shimmer-box p-4 space-y-3"><div class="erp-shimmer-line h-3 w-20"></div><div class="erp-shimmer-line h-7 w-28"></div></div>
                    <div class="erp-shimmer-box p-4 space-y-3"><div class="erp-shimmer-line h-3 w-24"></div><div class="erp-shimmer-line h-7 w-24"></div></div>
                    <div class="erp-shimmer-box p-4 space-y-3"><div class="erp-shimmer-line h-3 w-20"></div><div class="erp-shimmer-line h-7 w-32"></div></div>
                    <div class="erp-shimmer-box p-4 space-y-3"><div class="erp-shimmer-line h-3 w-24"></div><div class="erp-shimmer-line h-7 w-20"></div></div>
                </div>
                <div class="erp-shimmer-box p-5 space-y-3.5">
                    <div class="erp-shimmer-line h-5 w-48"></div>
                    <div class="erp-shimmer-line h-10 w-full"></div>
                    <div class="erp-shimmer-line h-10 w-full"></div>
                    <div class="erp-shimmer-line h-10 w-11/12"></div>
                    <div class="erp-shimmer-line h-10 w-4/5"></div>
                </div>
            </div>
        `;
    };

    const syncSidebarActive = (targetUrl) => {
        const sidebar = document.getElementById('erp-sidebar');
        if (! sidebar) return;
        const targetPath = targetUrl.pathname.replace(/\/+$/, '') || '/';

        sidebar.querySelectorAll('a.nav-item[href]').forEach((a) => {
            try {
                const linkPath = new URL(a.href, window.location.origin).pathname.replace(/\/+$/, '') || '/';
                const active = linkPath === targetPath || (linkPath !== '/dashboard' && targetPath.startsWith(linkPath + '/'));
                a.classList.toggle('is-active', active);
            } catch {
                // ignore malformed sidebar href
            }
        });
    };

    const prefetchUrl = (url) => {
        const key = url.toString();
        const existing = prefetchCache.get(key);
        if (existing && Date.now() - existing.ts < PREFETCH_TTL_MS) return;

        const promise = fetch(key, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'SoftNavPrefetch' },
        })
            .then(async (res) => {
                const type = res.headers.get('content-type') || '';
                if (! res.ok || res.redirected || ! type.includes('text/html')) {
                    return null;
                }
                return { html: await res.text(), finalUrl: res.url };
            })
            .catch(() => null);

        prefetchCache.set(key, { ts: Date.now(), promise });
    };

    let hoverTimer = null;
    document.addEventListener('pointerenter', (event) => {
        const link = event.target.closest?.('a[href]');
        if (! link) return;
        const url = isEligibleUrl(link.href, link);
        if (! url) return;
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => prefetchUrl(url), 65);
    }, true);

    const navigateTo = async (url, { push = true, label = '' } = {}) => {
        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();

        startProgress();
        renderSkeleton(label);

        try {
            const key = url.toString();
            const cached = prefetchCache.get(key);
            let payload = null;

            if (cached && Date.now() - cached.ts < PREFETCH_TTL_MS) {
                payload = await cached.promise;
                prefetchCache.delete(key);
            }

            if (! payload) {
                const res = await fetch(key, {
                    method: 'GET',
                    credentials: 'same-origin',
                    signal: activeController.signal,
                });

                const contentType = res.headers.get('content-type') || '';
                if (! res.ok || ! contentType.includes('text/html')) {
                    window.location.href = key;
                    return;
                }

                const finalUrl = new URL(res.url, window.location.origin);
                if (finalUrl.pathname === '/login' || finalUrl.pathname === '/super-admin') {
                    window.location.href = finalUrl.toString();
                    return;
                }

                payload = { html: await res.text(), finalUrl: finalUrl.toString() };
            }

            const doc = new DOMParser().parseFromString(payload.html, 'text/html');
            const nextMain = doc.getElementById('erp-main-content');
            if (! nextMain) {
                window.location.href = payload.finalUrl;
                return;
            }

            const nextHeader = doc.getElementById('erp-page-header');
            const currentHeader = document.getElementById('erp-page-header');
            if (currentHeader && nextHeader) {
                currentHeader.innerHTML = nextHeader.innerHTML;
            }

            document.title = doc.title || document.title;
            main.innerHTML = nextMain.innerHTML;
            main.classList.remove('animate-fade-up');
            void main.offsetWidth;
            main.classList.add('animate-fade-up');

            const resolvedUrl = new URL(payload.finalUrl, window.location.origin);
            if (push) {
                window.history.pushState({ softNav: true }, '', resolvedUrl.toString());
            }

            syncSidebarActive(resolvedUrl);

            if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                if (currentHeader) window.Alpine.initTree(currentHeader);
                window.Alpine.initTree(main);
                window.Alpine.store('sidebar')?.closeMobile?.();
            }

            // Re-run page-specific inline scripts inside #erp-main-content if any
            main.querySelectorAll('script:not([type="application/json"])').forEach((oldScript) => {
                const script = document.createElement('script');
                if (oldScript.src) {
                    script.src = oldScript.src;
                } else {
                    script.textContent = oldScript.textContent;
                }
                oldScript.replaceWith(script);
            });

            if (doc.querySelector('lottie-player')) {
                import('@lottiefiles/lottie-player').catch(() => {});
            }

            animateKpiCountUps();
            window.scrollTo({ top: 0, behavior: 'instant' });
            finishProgress();
        } catch (err) {
            if (err?.name === 'AbortError') return;
            window.location.href = url.toString();
        }
    };

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        const link = event.target.closest('a[href]');
        if (! link) return;

        const url = isEligibleUrl(link.href, link);
        if (! url) return;

        event.preventDefault();
        navigateTo(url, { push: true, label: link.textContent });
    });

    window.addEventListener('popstate', () => {
        const url = isEligibleUrl(window.location.href);
        if (! url) {
            window.location.reload();
            return;
        }
        navigateTo(url, { push: false, label: 'previous page' });
    });
}

/**
 * Chrome-profile-style per-tab session isolation & cross-tab preference sync.
 * Each browser tab stores its own active user ID in sessionStorage (`erp-tab-user`)
 * and automatically attaches `_eu` / `X-Erp-User` to links, forms, and fetch requests
 * so multiple accounts (e.g. superadmin + admin + manager) run side-by-side without collision.
 */
function initTabSessionIsolation() {
    const clearMeta = document.querySelector('meta[name="erp-clear-tab-user"]');
    if (clearMeta?.content === '1') {
        sessionStorage.removeItem('erp-tab-user');
    }

    const bindMeta = document.querySelector('meta[name="erp-bind-tab-user"]');
    const bindUserId = bindMeta?.content?.trim() || '';
    const userMeta = document.querySelector('meta[name="erp-auth-user"]');
    const serverUserId = userMeta?.content?.trim() || '';
    const params = new URLSearchParams(window.location.search);
    const urlEu = params.get('_eu');

    if (bindUserId) {
        sessionStorage.setItem('erp-tab-user', bindUserId);
    } else if (serverUserId) {
        const storedTabUser = sessionStorage.getItem('erp-tab-user');

        if (! storedTabUser || (urlEu && urlEu === serverUserId)) {
            sessionStorage.setItem('erp-tab-user', serverUserId);
        } else if (storedTabUser !== serverUserId && ! urlEu) {
            // Re-lock this tab to its own vault account on F5 / reload.
            params.set('_eu', storedTabUser);
            window.location.replace(`${window.location.pathname}?${params.toString()}${window.location.hash}`);
            return;
        }
    }

    const activeTabUser = () => sessionStorage.getItem('erp-tab-user');

    // Attach _eu to same-origin <a> navigations so each tab keeps its own account.
    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (! link) return;

        const eu = activeTabUser();
        if (! eu) return;
        if (link.target === '_blank' || link.hasAttribute('download')) return;

        const rawHref = link.getAttribute('href') || '';
        if (rawHref.startsWith('#') || rawHref.startsWith('javascript:')) return;

        try {
            const target = new URL(link.href, window.location.origin);
            if (target.origin !== window.location.origin) return;
            if (target.pathname === '/login' || target.pathname === '/super-admin') return;
            if (! target.searchParams.has('_eu')) {
                target.searchParams.set('_eu', eu);
                link.href = target.toString();
            }
        } catch {
            // Leave malformed URLs untouched.
        }
    }, true);

    // Inject hidden _eu input into same-origin <form> submissions.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (! (form instanceof HTMLFormElement)) return;
        const eu = activeTabUser();
        if (! eu) return;

        let input = form.querySelector('input[name="_eu"]');
        if (! input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = '_eu';
            form.appendChild(input);
        }
        input.value = eu;
    }, true);

    // Attach X-Erp-User header on same-origin fetch() calls (modals, Ctrl+K search).
    const nativeFetch = window.fetch.bind(window);
    window.fetch = (resource, init = {}) => {
        const eu = activeTabUser();
        if (eu) {
            const headers = new Headers(init.headers || {});
            if (! headers.has('X-Erp-User')) {
                headers.set('X-Erp-User', eu);
            }
            init = { ...init, headers };
        }

        return nativeFetch(resource, init);
    };

    // Sync theme, motion, and sidebar toggles across open tabs in real time.
    window.addEventListener('storage', (event) => {
        if (localStorage.getItem('erp-sync-prefs') === 'off') return;
        if (event.key === 'erp-theme' && Alpine.store('theme')) {
            Alpine.store('theme').mode = event.newValue || 'light';
            Alpine.store('theme').apply();
        } else if (event.key === 'erp-motion' && Alpine.store('motion')) {
            Alpine.store('motion').enabled = event.newValue !== 'off';
            Alpine.store('motion').apply();
        } else if (event.key === 'erp-sidebar' && Alpine.store('sidebar')) {
            Alpine.store('sidebar').collapsed = event.newValue === 'collapsed';
            Alpine.store('sidebar').syncHtmlClass();
        }
    });
}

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

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSourceProtection);
} else {
    initSourceProtection();
}
