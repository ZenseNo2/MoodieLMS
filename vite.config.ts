import { defineConfig, lazyPlugins } from 'vite-plus';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            // chat.js, calendar.js and whiteboard.js load only on their pages.
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/chat.js', 'resources/js/calendar.js', 'resources/js/whiteboard.js'],
            refresh: true,
        }),
        tailwindcss(),
    ]),
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
