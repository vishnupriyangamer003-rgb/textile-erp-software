import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/superadmin.css',
                'resources/js/app.js',
                'resources/css/themes/default.css',
                'resources/css/themes/flat.css',
                'resources/css/themes/claymorphism.css',
                'resources/css/themes/soft_ui.css',
                'resources/css/themes/dimensional.css',
                'resources/js/themes/default.js',
                'resources/js/themes/flat.js',
                'resources/js/themes/claymorphism.js',
                'resources/js/themes/soft_ui.js',
                'resources/js/themes/dimensional.js',
            ],
            refresh: true,
        }),
    ],
    server: {
        // Windows: the compiled Blade cache in storage/framework/views is
        // rewritten constantly (by artisan and by the test suite), which makes
        // chokidar throw EBUSY and kill the dev server mid-run.
        watch: {
            ignored: ['**/storage/**', '**/vendor/**'],
        },
    },
});
