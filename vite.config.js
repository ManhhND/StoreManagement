import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath, URL } from 'node:url';

// Vitest starts a Vite dev server, which laravel-vite-plugin refuses to run
// when CI is set; unit tests do not need the Laravel plugin anyway.
const isVitest = Boolean(process.env.VITEST);

export default defineConfig({
    plugins: [
        !isVitest &&
            laravel({
                input: ['resources/js/app.js'],
                refresh: true,
            }),
        vue({
            template: {
                transformAssetUrls: { base: null, includeAbsolute: false },
            },
        }),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
    test: {
        environment: 'node',
        include: ['resources/js/**/*.test.js'],
    },
});
