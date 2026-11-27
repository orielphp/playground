import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { local } from 'laravel-vite-plugin/fonts';
import path from 'node:path';
import { defineConfig, searchForWorkspaceRoot } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            // Local woff2 files: the plugin writes one @font-face per format for a remote family,
            // so every page also downloaded the three woff fallbacks. Only the body weight is
            // preloaded, so the other two do not compete with the scripts for the first paint.
            fonts: [
                local('Instrument Sans', {
                    preload: [{ weight: 400 }],
                    variants: [400, 500, 600].map((weight) => ({
                        src: `resources/fonts/instrument-sans/instrument-sans-${weight}-normal.woff2`,
                        weight,
                    })),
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
    build: {
        // A reader downloads only the one line comment; the maps load when devtools open.
        sourcemap: true,
        rolldownOptions: {
            output: {
                // Rolldown merges every statically imported module into the entry, one script on the
                // critical path. Two initial groups download in parallel instead, and the on demand
                // chunks (the rich editor, charts, the markdown editor) stay out of them.
                codeSplitting: {
                    groups: [
                        {
                            name: 'vendor',
                            test: /node_modules/,
                            tags: ['$initial'],
                            priority: 2,
                        },
                        {
                            name: 'oriel',
                            test: /oriel-vue3/,
                            tags: ['$initial'],
                            priority: 1,
                        },
                    ],
                },
            },
        },
    },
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
            allow: [
                searchForWorkspaceRoot(process.cwd()),
                path.resolve(import.meta.dirname, '../oriel-vue3'),
            ],
        },
        watch: {
            // node_modules is ignored by default; re-enable the linked package so
            // dist rebuilds from `vite build --watch` trigger reloads.
            ignored: ['!**/node_modules/@orielphp/vue3/**'],
        },
    },
});
