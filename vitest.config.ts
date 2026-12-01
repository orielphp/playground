import vue from '@vitejs/plugin-vue';
import path from 'node:path';
import { defineConfig } from 'vitest/config';

// The app's build resolves `@` through laravel-vite-plugin and dedupes the packages the linked
// renderer also resolves (vite.config.ts); the tests resolve them the same way, without the
// Laravel plugins.
export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: { '@': path.resolve(import.meta.dirname, 'resources/js') },
        dedupe: ['vue', 'reka-ui', '@inertiajs/vue3', 'vue-sonner'],
    },
    test: {
        environment: 'happy-dom',
        include: ['tests/js/**/*.test.ts'],
    },
});
