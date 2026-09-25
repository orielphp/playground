<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { OrielGlobalSearch, OrielModalHost, OrielToaster } from '@oriel/vue3';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';

// The shared demo nav (N1): one top bar across the four Oriel pages, the single
// home for the appearance toggle (retired from every page), and the single
// OrielModalHost/OrielToaster instance the pages used to each mount. A
// persistent Inertia layout, so it survives navigation between the pages.
const NAV = [
    { href: '/oriel-check', label: 'Check' },
    { href: '/oriel-dashboard', label: 'Dashboard' },
    { href: '/oriel-form', label: 'Form' },
    { href: '/oriel-actions', label: 'Actions' },
    { href: '/oriel-users', label: 'Users' },
    { href: '/oriel-projects', label: 'Projects' },
    { href: '/oriel-notifications', label: 'Notifications' },
    { href: '/oriel-profile', label: 'Profile' },
    // Two pages with no other link INTO them (routes/web.php registers both,
    // but nothing on any page ever hrefs to either), so the top nav was their
    // only possible way in and they were unreachable. Appended rather than
    // interleaved so the seven pre-existing entries keep their order exactly.
    { href: '/oriel-reactive', label: 'Reactive' },
    { href: '/oriel-wizard', label: 'Wizard' },
    // Two more with the same defect, found by auditing every registered GET
    // route against this list rather than by noticing one of them (2026-08-08).
    // Filters shipped with ADR-0051 and was never linked; Query builder is
    // ADR-0054's demo. The audit's other candidates are deliberately absent:
    // /oriel-teams/{team}, /oriel-users/{user} and /oriel-projects-owners/{user}
    // need a record to address and are reached from their tables, and
    // /oriel-projects-stack-options and /oriel/search are endpoints rather than
    // pages.
    { href: '/oriel-filter-placement', label: 'Filters' },
    { href: '/oriel-query-builder', label: 'Query builder' },
    { href: '/oriel-workspace-settings', label: 'Workspace' },
    // ADR-0070's interplay demo, appended for the same reason the two audits
    // above appended theirs: a registered GET route nothing hrefs to is a page
    // nobody can reach.
    { href: '/oriel-deferred', label: 'Deferred' },
    { href: '/oriel-container-chrome', label: 'Chrome' },
    { href: '/oriel-group-report', label: 'Groups' },
    // ADR-0099's demo, appended for the same reason as the entries above.
    { href: '/oriel-defer-loading', label: 'Defer loading' },
    // ADR-0100 D4's demo, appended for the same reason as the entries above.
    { href: '/oriel-pagination', label: 'Pagination' },
    // ADR-0100 D3's demo, appended for the same reason as the entries above.
    { href: '/oriel-custom-data', label: 'Custom data' },
    // ADR-0103's demo, appended for the same reason as the entries above.
    { href: '/oriel-form-deferral', label: 'Section deferral' },
    // ADR-0104's demo, appended for the same reason as the entries above.
    { href: '/oriel-team-membership', label: 'Team membership' },
    { href: '/oriel-slider', label: 'Slider' },
];

const page = usePage();
const currentPath = computed(() => page.url.split('?')[0]);

// ADR-0035 N5/DB5: the app-level unread badge, and every line of it is
// application code. Oriel ships no bell, because a bell lives in the shell,
// outside any envelope, and Oriel has deliberately never had a shell. This is
// the honest answer to "where does the bell go": an app shares its own count
// (HandleInertiaRequests) and paints its own badge, here.
const unreadNotifications = computed(() => {
    const count = page.props.unreadNotifications;

    return typeof count === 'number' ? count : 0;
});

function isActive(href: string): boolean {
    return currentPath.value === href;
}

const { resolvedAppearance, updateAppearance } = useAppearance();

// Toaster placement (ADR-0071). Oriel has no core surface for the toaster, so
// where the toasts sit is the host's call, which is why this reads a page prop
// here rather than arriving on the wire. Filament v5's equivalent is a service
// provider calling Notifications::alignment(); this layout is the playground's
// equivalent of that one global decision, with the notification-breadth demo
// able to override it per visit so both axes are drivable.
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
                flex-wrap, not overflow-x-auto: nine demo links plus the
                appearance toggle do not fit one row at 390px (seven already
                measured 670 against a 390 viewport before Reactive and Wizard
                joined the list), so every demo page inherited a horizontal
                scrollbar and every narrow-width visual pass was polluted by
                it. Wrapping keeps every link reachable where a scroll strip
                would hide the tail behind a gesture; at nine links it now
                costs two extra rows at 390px instead of one.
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
                <!-- ADR-0052 D2: the third host-mounted surface, and it lives
                HERE rather than on a page for the reason the record gives, that
                a per-page search box cannot outlive its page. The persistent
                layout is what makes one instance serve every demo page. -->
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
