import { createInertiaApp } from '@inertiajs/vue3';
import { Heading, Quote, Text } from '@lucide/vue';
import { registerIcons } from '@oriel/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import OrielDemoLayout from '@/layouts/OrielDemoLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
// vue-sonner's stylesheet is no longer imported here: @oriel/vue3/oriel.css
// folds it in (ADR-0010 D6), and the starter kit's own Sonner.vue imports it
// for non-Oriel pages.

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// ADR-0024 D3's host-extension path, used for real by the ADR-0043 B1 Builder
// demo: a Block's icon() is an author-supplied name, and the core registry is a
// deliberately small curated set, so the names this app's own blocks use are
// registered here rather than added upstream.
registerIcons({ heading: Heading, text: Text, quote: Quote });

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
                return null;
            case name === 'OrielPage':
                return OrielDemoLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
