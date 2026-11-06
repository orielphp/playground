<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    OrielGlobalSearch,
    OrielModalHost,
    OrielToaster,
} from '@orielphp/vue3';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';

// The shared demo nav: one top bar across the Oriel pages, the one home for the appearance toggle,
// and the single OrielModalHost/OrielToaster instance. A persistent Inertia layout, so it survives
// navigation. Every demo page's GET route belongs here, or nothing links to it; routes that need a
// record, and endpoints, are reached otherwise.
const NAV = [
    { href: '/oriel-check', label: 'Check' },
    { href: '/oriel-dashboard', label: 'Dashboard' },
    { href: '/oriel-form', label: 'Form' },
    { href: '/oriel-actions', label: 'Actions' },
    { href: '/oriel-users', label: 'Users' },
    { href: '/oriel-projects', label: 'Projects' },
    { href: '/oriel-notifications', label: 'Notifications' },
    { href: '/oriel-profile', label: 'Profile' },
    { href: '/oriel-reactive', label: 'Reactive' },
    { href: '/oriel-wizard', label: 'Wizard' },
    { href: '/oriel-filter-placement', label: 'Filters' },
    { href: '/oriel-query-builder', label: 'Query builder' },
    { href: '/oriel-workspace-settings', label: 'Workspace' },
    { href: '/oriel-deferred', label: 'Deferred' },
    { href: '/oriel-container-chrome', label: 'Chrome' },
    { href: '/oriel-group-report', label: 'Groups' },
    { href: '/oriel-defer-loading', label: 'Defer loading' },
    { href: '/oriel-pagination', label: 'Pagination' },
    { href: '/oriel-custom-data', label: 'Custom data' },
    { href: '/oriel-form-deferral', label: 'Section deferral' },
    { href: '/oriel-team-membership', label: 'Team membership' },
    { href: '/oriel-slider', label: 'Slider' },
    { href: '/oriel-rich-tail', label: 'Rich editor tail' },
    { href: '/oriel-table-select', label: 'Table select' },
    { href: '/oriel-inline-label', label: 'Inline labels' },
    { href: '/oriel-docs-gallery', label: 'Docs gallery' },
    { href: '/oriel-tasks', label: 'Tasks' },
];

const page = usePage();
const currentPath = computed(() => page.url.split('?')[0]);

// The app-level unread badge, all application code: a bell lives in the shell, outside any
// envelope, and Oriel has no shell, so the app shares its own count (HandleInertiaRequests) and
// paints its own badge here.
const unreadNotifications = computed(() => {
    const count = page.props.unreadNotifications;

    return typeof count === 'number' ? count : 0;
});

function isActive(href: string): boolean {
    return currentPath.value === href;
}

const { resolvedAppearance, updateAppearance } = useAppearance();

// Toaster placement is the host's call, since Oriel has no core surface for the toaster, so it
// reads a page prop rather than the wire. This layout is the playground's equivalent of v5's
// global Notifications::alignment(), and the notification-breadth page overrides it per visit so
// both axes are drivable.
const toasterPlacement = computed(
    () =>
        (page.props.toasterPlacement as
            { alignment?: string; verticalAlignment?: string } | undefined) ??
        {},
);

function toggleAppearance(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <header class="border-b border-border">
            <!--
              flex-wrap, not overflow-x-auto: the demo links plus the appearance toggle do not fit
              one row at 390px, and a scroll strip would hide the tail behind a gesture and give
              every demo page a horizontal scrollbar.
            -->
            <nav
                class="mx-auto flex max-w-5xl flex-wrap items-center gap-x-1 gap-y-2 px-4 py-3"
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
                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground data-[active]:bg-muted data-[active]:text-foreground"
                >
                    {{ item.label }}
                    <span
                        v-if="
                            item.href === '/oriel-notifications' &&
                            unreadNotifications > 0
                        "
                        data-testid="unread-badge"
                        class="inline-flex min-w-5 items-center justify-center rounded-full bg-primary px-1.5 py-0.5 text-xs leading-none font-medium text-primary-foreground tabular-nums"
                    >
                        {{ unreadNotifications }}
                        <span class="sr-only">unread notifications</span>
                    </span>
                </Link>
                <!--
                  The host-mounted global search lives in the persistent layout, because a
                  per-page search box cannot outlive its page.
                -->
                <OrielGlobalSearch
                    url="/oriel/search"
                    class="w-full max-w-none sm:ml-auto sm:max-w-xs"
                    :key-bindings="['meta+k', 'ctrl+k']"
                    key-binding-suffix
                />
                <button
                    type="button"
                    data-testid="appearance-toggle"
                    class="rounded-md border border-border px-3 py-1 text-sm text-muted-foreground hover:text-foreground"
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
        <OrielToaster
            :theme="resolvedAppearance"
            :alignment="(toasterPlacement.alignment as never) ?? undefined"
            :vertical-alignment="
                (toasterPlacement.verticalAlignment as never) ?? undefined
            "
        />
    </div>
</template>
