import { createInertiaApp } from '@inertiajs/vue3';
import { Heading, Quote, Text, User } from '@lucide/vue';
import { registerIcons } from '@oriel/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import OrielDemoLayout from '@/layouts/OrielDemoLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
// vue-sonner's stylesheet comes from @oriel/vue3/oriel.css; the starter kit's Sonner.vue imports
// it for non-Oriel pages.

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// The host-extension path for icons: the Builder demo's blocks and the project view's owner entry
// name their own icons, and the core registry is a small curated set, so the names are registered
// here.
registerIcons({ heading: Heading, text: Text, quote: Quote, user: User });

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
