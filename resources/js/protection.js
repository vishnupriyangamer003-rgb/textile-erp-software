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

const EDITABLE_SELECTOR = 'input, textarea, select, [contenteditable="true"], [contenteditable=""]';

function isEditableTarget(target) {
    return target instanceof Element && Boolean(target.closest(EDITABLE_SELECTOR));
}

function toggleDevToolsLock(show) {
    let overlay = document.getElementById('erp-devtools-lock');

    if (! show) {
        document.body?.classList.remove('erp-devtools-detected');
        if (overlay) {
            overlay.remove();
        }
        return;
    }

    document.body?.classList.add('erp-devtools-detected');
    if (overlay) {
        return;
    }

    overlay = document.createElement('div');
    overlay.id = 'erp-devtools-lock';
    overlay.className = 'erp-devtools-lock';
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.innerHTML =
        '<div class="erp-devtools-lock-card">' +
        '<div class="erp-devtools-lock-title">Developer Inspection Locked</div>' +
        '<p class="erp-devtools-lock-text">Developer tools are disabled to protect application source code. Close Developer Tools to resume.</p>' +
        '</div>';

    document.body?.appendChild(overlay);
}

export function initSourceProtection() {
    if (window.__erpProtectionInitialized) {
        return;
    }
    window.__erpProtectionInitialized = true;

    const cfg = window.__ERP_PROTECTION__ || {};

    if (cfg.rightClickProtection !== false) {
        window.addEventListener(
            'contextmenu',
            (event) => {
                event.preventDefault();
                event.stopPropagation();
            },
            { capture: true }
        );
    }

    if (cfg.devtoolsShortcutProtection !== false) {
        window.addEventListener(
            'keydown',
            (event) => {
                const key = (event.key || '').toUpperCase();
                const ctrlOrCmd = event.ctrlKey || event.metaKey;

                const isF12 = event.key === 'F12' || event.keyCode === 123;
                const isInspectShortcut =
                    ctrlOrCmd &&
                    event.shiftKey &&
                    ['I', 'J', 'C', 'K', 'E', 'M', 'S'].includes(key);
                const isMacInspectShortcut =
                    event.metaKey &&
                    event.altKey &&
                    ['I', 'J', 'C', 'K', 'E', 'M'].includes(key);
                const isViewSourceOrSave =
                    ctrlOrCmd && ! event.shiftKey && ! event.altKey && (key === 'U' || key === 'S');

                if (isF12 || isInspectShortcut || isMacInspectShortcut || isViewSourceOrSave) {
                    event.preventDefault();
                    event.stopPropagation();
                }
            },
            { capture: true }
        );
    }

    if (cfg.textSelectionProtection !== false) {
        if (document.body) {
            document.body.classList.add('erp-no-select');
        }

        document.addEventListener(
            'selectstart',
            (event) => {
                if (isEditableTarget(event.target)) {
                    return;
                }
                event.preventDefault();
            },
            { capture: true }
        );

        document.addEventListener(
            'copy',
            (event) => {
                if (isEditableTarget(event.target)) {
                    return;
                }
                event.preventDefault();
            },
            { capture: true }
        );

        document.addEventListener(
            'cut',
            (event) => {
                if (isEditableTarget(event.target)) {
                    return;
                }
                event.preventDefault();
            },
            { capture: true }
        );
    }

    if (cfg.imageDragProtection !== false) {
        document.addEventListener(
            'dragstart',
            (event) => {
                const target = event.target;
                if (! (target instanceof Element)) {
                    return;
                }
                if (target.closest('img, svg, [data-no-drag]')) {
                    event.preventDefault();
                }
            },
            { capture: true }
        );
    }

    if (cfg.devtoolsDetection !== false) {
        let lastDetected = false;
        let resizeTimer = null;

        const checkDevTools = () => {
            if (window.innerWidth < 768) {
                if (lastDetected) {
                    lastDetected = false;
                    toggleDevToolsLock(false);
                }
                return;
            }

            const widthGap = window.outerWidth - window.innerWidth;
            const heightGap = window.outerHeight - window.innerHeight;
            const firebugActive = Boolean(
                window.Firebug && window.Firebug.chrome && window.Firebug.chrome.isInitialized
            );
            const detected = firebugActive || widthGap > 200 || heightGap > 200;

            if (detected !== lastDetected) {
                lastDetected = detected;
                toggleDevToolsLock(detected);
            }
        };

        checkDevTools();
        window.addEventListener('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(checkDevTools, 200);
        });

        window.setInterval(checkDevTools, 2000);
    }
}
