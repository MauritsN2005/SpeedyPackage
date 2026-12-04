// Vite bundelt hier de CSS, JavaScript en het lettertype dat de Blade-layout gebruikt.
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    // Ik laat Vite opnieuw laden bij wijzigingen in de bron. Gecompileerde Blade-views laat ik buiten de
    // watcher.
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
