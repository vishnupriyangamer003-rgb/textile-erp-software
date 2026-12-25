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

function showDevToolsWarning(show) {
    let banner = document.getElementById('erp-devtools-warning');

    if (! show) {
        document.body?.classList.remove('erp-devtools-detected');
        if (banner) {
            banner.remove();
        }
        return;
    }

    document.body?.classList.add('erp-devtools-detected');
    if (banner) {
        return;
    }

    banner = document.createElement('div');
    banner.id = 'erp-devtools-warning';
    banner.className = 'erp-devtools-warning';
    banner.setAttribute('role', 'alert');
    banner.innerHTML =
        '<span>Developer inspection tools detected. Source code and UI assets are protected by copyright.</span>' +
        '<button type="button" class="erp-devtools-dismiss" aria-label="Dismiss warning">Dismiss</button>';

    banner.querySelector('.erp-devtools-dismiss')?.addEventListener('click', () => {
        banner.dataset.dismissed = '1';
        banner.style.display = 'none';
        document.body?.classList.remove('erp-devtools-detected');
    });

    document.body?.appendChild(banner);
}

export function initSourceProtection() {
    if (window.__erpProtectionInitialized) {
        return;
    }
    window.__erpProtectionInitialized = true;

    const cfg = window.__ERP_PROTECTION__ || {};

    if (cfg.rightClickProtection !== false) {
        document.addEventListener('contextmenu', (event) => {
            if (isEditableTarget(event.target)) {
                return;
            }
            event.preventDefault();
        });
    }

    if (cfg.devtoolsShortcutProtection !== false) {
        document.addEventListener('keydown', (event) => {
            const key = (event.key || '').toUpperCase();
            const ctrlOrCmd = event.ctrlKey || event.metaKey;

            const isF12 = event.key === 'F12' || event.keyCode === 123;
            const isInspectShortcut =
                ctrlOrCmd && event.shiftKey && (key === 'I' || key === 'J' || key === 'C' || key === 'S');
            const isMacInspectShortcut =
                event.metaKey && event.altKey && (key === 'I' || key === 'J' || key === 'C');
            const isViewSourceOrSave =
                ctrlOrCmd && ! event.shiftKey && ! event.altKey && (key === 'U' || key === 'S');

            if (isF12 || isInspectShortcut || isMacInspectShortcut || isViewSourceOrSave) {
                event.preventDefault();
                event.stopPropagation();
            }
        });
    }

    if (cfg.textSelectionProtection !== false && document.body) {
        document.body.classList.add('erp-no-select');
    }

    if (cfg.imageDragProtection !== false) {
        document.addEventListener('dragstart', (event) => {
            const target = event.target;
            if (!(target instanceof Element)) {
                return;
            }
            if (target.closest('img, svg, [data-no-drag]')) {
                event.preventDefault();
            }
        });
    }

    if (cfg.devtoolsDetection !== false) {
        let lastDetected = false;
        let resizeTimer = null;

        const checkDevTools = () => {
            if (window.innerWidth < 768) {
                if (lastDetected) {
                    lastDetected = false;
                    showDevToolsWarning(false);
                }
                return;
            }

            const widthGap = window.outerWidth - window.innerWidth;
            const heightGap = window.outerHeight - window.innerHeight;
            const firebugActive = Boolean(
                window.Firebug && window.Firebug.chrome && window.Firebug.chrome.isInitialized
            );
            const detected = firebugActive || widthGap > 240 || heightGap > 240;

            const existing = document.getElementById('erp-devtools-warning');
            if (existing?.dataset?.dismissed === '1' && detected) {
                return;
            }

            if (detected !== lastDetected) {
                lastDetected = detected;
                showDevToolsWarning(detected);
            }
        };

        window.addEventListener('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(checkDevTools, 250);
        });

        window.setInterval(checkDevTools, 2500);
    }
}
