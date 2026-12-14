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
