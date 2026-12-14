{{-- Global page-render preloader (theme-aware, dark/light safe, zero-stuck failsafe). --}}
<noscript><style>#erp-preloader{display:none!important}</style></noscript>
<div id="erp-preloader"
     class="erp-preloader"
     role="status"
     aria-live="polite"
     aria-label="Loading page">
    <div class="erp-preloader-card">
        <div class="erp-preloader-spinner" aria-hidden="true">
            <span class="erp-preloader-ring"></span>
            <span class="erp-preloader-core"></span>
        </div>
        <span class="erp-preloader-label">Loading {{ config('app.name') }}…</span>
    </div>
</div>
<script>
    (() => {
        const el = document.getElementById('erp-preloader');
        if (!el) return;

        const hide = () => el.classList.add('is-hidden');
        const show = () => el.classList.remove('is-hidden');

        if (document.readyState === 'interactive' || document.readyState === 'complete') {
            requestAnimationFrame(hide);
        } else {
            document.addEventListener('DOMContentLoaded', () => requestAnimationFrame(hide), { once: true });
        }

        window.addEventListener('load', hide, { once: true });
        window.addEventListener('pageshow', hide);
        setTimeout(hide, 1200);

        document.addEventListener('click', (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            const link = event.target.closest('a[href]');
            if (!link || link.hasAttribute('download') || link.hasAttribute('data-no-preloader') || link.target === '_blank') {
                return;
            }
            const href = link.getAttribute('href') || '';
            if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) {
                return;
            }
            try {
                const url = new URL(link.href, window.location.origin);
                if (url.origin !== window.location.origin) return;
                if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) return;
            } catch {
                return;
            }
            show();
            setTimeout(hide, 2500);
        });
    })();
</script>
