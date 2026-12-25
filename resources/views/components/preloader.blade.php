{{--
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
--}}
{{-- Global page-render preloader + top navigation progress bar (theme-aware, non-blocking). --}}
<noscript><style>#erp-preloader,#erp-nav-progress{display:none!important}</style></noscript>
<div id="erp-nav-progress" class="erp-nav-progress" aria-hidden="true"></div>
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

        if (document.readyState === 'interactive' || document.readyState === 'complete') {
            requestAnimationFrame(hide);
        } else {
            document.addEventListener('DOMContentLoaded', () => requestAnimationFrame(hide), { once: true });
        }

        window.addEventListener('pageshow', hide);
        setTimeout(hide, 550);
    })();
</script>
