import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import path from 'node:path';
import { defineConfig, searchForWorkspaceRoot } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ],
    resolve: {
        // The @orielphp/vue3 symlink must not pull in second copies of vue,
        // reka-ui, or @inertiajs/vue3: both this app's shadcn components and
        // the linked package resolve them, and realpath resolution would
        // otherwise load two module instances. A second Inertia instance in
        // particular leaves OrielForm's useForm disconnected from the app's
        // page context (submit reads an undefined page url).
        dedupe: ['vue', 'reka-ui', '@inertiajs/vue3', 'vue-sonner'],
    },
    optimizeDeps: {
        exclude: ['@orielphp/vue3'],
    },
    server: {
        fs: {
            allow: [searchForWorkspaceRoot(process.cwd()), path.resolve(import.meta.dirname, '../oriel-vue3')],
        },
        watch: {
            // node_modules is ignored by default; re-enable the linked package so
            // dist rebuilds from `vite build --watch` trigger reloads.
            ignored: ['!**/node_modules/@orielphp/vue3/**'],
        },
    },
});
