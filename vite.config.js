import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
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
