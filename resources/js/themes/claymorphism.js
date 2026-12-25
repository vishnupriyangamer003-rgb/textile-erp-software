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

// Theme runtime: Claymorphism (tactile 3D spring press feedback)
document.documentElement.dataset.themeRuntime = 'claymorphism';

document.addEventListener('pointerdown', (event) => {
    const btn = event.target.closest('.btn, .btn-primary, .btn-secondary');
    if (btn) {
        btn.style.transform = 'scale(0.97)';
    }
});

document.addEventListener('pointerup', (event) => {
    const btn = event.target.closest('.btn, .btn-primary, .btn-secondary');
    if (btn) {
        btn.style.transform = '';
    }
});
