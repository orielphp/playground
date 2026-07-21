<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { OrielModalHost, OrielToaster } from '@oriel/vue3';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';

// The shared demo nav (N1): one top bar across the four Oriel pages, the single
// home for the appearance toggle (retired from every page), and the single
// OrielModalHost/OrielToaster instance the pages used to each mount. A
// persistent Inertia layout, so it survives navigation between the pages.
const NAV = [
    { href: '/oriel-check', label: 'Check' },
    { href: '/oriel-form', label: 'Form' },
    { href: '/oriel-actions', label: 'Actions' },
    { href: '/oriel-users', label: 'Users' },
    { href: '/oriel-projects', label: 'Projects' },
    { href: '/oriel-profile', label: 'Profile' },
];

const page = usePage();
const currentPath = computed(() => page.url.split('?')[0]);

function isActive(href: string): boolean {
    return currentPath.value === href;
}

const { resolvedAppearance, updateAppearance } = useAppearance();

function toggleAppearance(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <header class="border-b border-border">
            <nav
                class="mx-auto flex max-w-5xl items-center gap-1 px-4 py-3"
                aria-label="Demo pages"
            >
                <span class="mr-4 font-semibold">Oriel</span>
                <Link
                    v-for="item in NAV"
                    :key="item.href"
                    :href="item.href"
                    :data-active="isActive(item.href) || undefined"
                    :aria-current="isActive(item.href) ? 'page' : undefined"
                    data-slot="demo-nav-link"
                    class="rounded-md px-3 py-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground data-[active]:bg-muted data-[active]:text-foreground"
                >
                    {{ item.label }}
                </Link>
                <button
                    type="button"
                    data-testid="appearance-toggle"
                    class="ml-auto rounded-md border border-border px-3 py-1 text-sm text-muted-foreground hover:text-foreground"
                    @click="toggleAppearance"
                >
                    {{ resolvedAppearance === 'dark' ? 'Light' : 'Dark' }} mode
                </button>
            </nav>
        </header>

        <main class="mx-auto max-w-5xl px-4 py-8">
            <slot />
        </main>

        <OrielModalHost />
        <OrielToaster :theme="resolvedAppearance" />
    </div>
</template>
