// Every package the renderer imports bare and this app also declares. When the renderer is linked
// (composer dev:link), Vite follows the @orielphp/vue3 symlink to the sibling checkout, so without a dedupe entry a name resolves from
// that checkout's node_modules and the bundle carries a second copy (for the tiptap family, a
// second ProseMirror). vue, reka-ui, @inertiajs/vue3 and vue-sonner must stay single for
// context to work: a second Inertia instance leaves OrielForm's useForm disconnected from the
// app's page context (submit reads an undefined page url).
export const dedupe = [
    'vue',
    'reka-ui',
    '@inertiajs/vue3',
    'vue-sonner',
    '@lucide/vue',
    '@vueuse/core',
    'chart.js',
    'class-variance-authority',
    'clsx',
    'cropperjs',
    'easymde',
    'nouislider',
    'tailwind-merge',
    'vue-currency-input',
    '@tiptap/core',
    '@tiptap/extension-details',
    '@tiptap/extension-highlight',
    '@tiptap/extension-image',
    '@tiptap/extension-subscript',
    '@tiptap/extension-superscript',
    '@tiptap/extension-table',
    '@tiptap/extension-text-align',
    '@tiptap/pm',
    '@tiptap/starter-kit',
    '@tiptap/suggestion',
];
