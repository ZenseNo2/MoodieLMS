import { defineConfig, lazyPlugins } from 'vite-plus';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            // chat.js and calendar.js load only on their pages. Member B: add resources/js/whiteboard.js here.
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/chat.js', 'resources/js/calendar.js'],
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
