<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell, LogIn } from '@lucide/vue';
import { OrielShell } from '@orielphp/vue3';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { login, logout } from '@/routes';

// The Oriel pages' persistent layout: Oriel's default shell, fed by the orielNavigation prop the
// pages and resources declare (HandleInertiaRequests). A signed in reader (or the `?as=` demo reader)
// gets the shell's user menu with Sign out and its database notifications bell; a guest gets the
// playground's bell linking the demo account's notifications and a Sign in row that returns to this
// page. Both get the theme button.
const page = usePage();

// Typed non-null by the starter kit, but the demo pages are public, so a guest is the usual reader.
const user = computed(() => page.props.auth.user ?? null);

const shellUser = computed(() =>
    user.value === null
        ? undefined
        : {
              name: user.value.name,
              items: [
                  { label: 'Profile', url: '/oriel-profile', icon: 'user' },
              ],
              signOutUrl: logout().url,
          },
);

const unreadNotifications = computed(() => {
    const count = page.props.unreadNotifications;

    return typeof count === 'number' ? count : 0;
});

const { appearance, updateAppearance } = useAppearance();

// A page opts into the top navigation with `?shell=top`, so the browser tests can reach it.
const topNavigation = computed(() => page.url.includes('shell=top'));

// Toaster placement is the host's call, since Oriel has no core surface for it, so it reads a page
// prop rather than the wire: the playground's equivalent of v5's global Notifications::alignment(),
// which the notification-breadth page overrides per visit so both axes are drivable.
const toasterPlacement = computed(
    () =>
        (page.props.toasterPlacement as
            | {
                  alignment?: 'start' | 'left' | 'center' | 'end' | 'right';
                  verticalAlignment?: 'start' | 'center' | 'end';
              }
            | undefined) ?? {},
);

const rowClass =
    'group flex items-center gap-2 rounded-md text-left text-sm text-sidebar-foreground outline-hidden hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring data-[state=open]:bg-sidebar-accent';

// In the rail the row is the 32px tile alone, on the items' column.
const rowSize = (collapsed: boolean) =>
    collapsed ? 'size-8 justify-center p-0' : 'h-12 w-full p-2';
</script>

<template>
    <OrielShell
        brand-name="Oriel"
        brand-subtitle="Playground"
        home-url="/oriel-dashboard"
        search-url="/oriel/search"
        :default-open="page.props.sidebarOpen"
        :appearance="appearance"
        :top-navigation="topNavigation"
        :user="shellUser"
        :toaster="toasterPlacement"
        @update:appearance="updateAppearance"
    >
        <template v-if="user === null" #bell>
            <Link
                href="/oriel-notifications"
                :aria-label="
                    unreadNotifications > 0
                        ? `Notifications, ${unreadNotifications} unread`
                        : 'Notifications'
                "
                data-testid="notification-bell"
                class="relative inline-flex size-8 items-center justify-center rounded-md text-foreground outline-hidden hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 max-md:size-11 [&_svg]:size-4"
            >
                <Bell aria-hidden="true" />
                <span
                    v-if="unreadNotifications > 0"
                    data-testid="unread-badge"
                    aria-hidden="true"
                    class="absolute -top-1 -right-1 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[0.625rem] leading-none font-medium text-primary-foreground tabular-nums"
                >
                    {{ unreadNotifications }}
                </span>
            </Link>
        </template>

        <template v-if="user === null" #user="{ collapsed }">
            <Link
                :href="login({ query: { redirect: page.url } })"
                :aria-label="collapsed ? 'Sign in' : undefined"
                :class="[rowClass, rowSize(collapsed)]"
                data-testid="user-login"
            >
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-sidebar-accent text-sidebar-accent-foreground"
                    aria-hidden="true"
                >
                    <LogIn class="size-4" />
                </span>
                <span v-if="!collapsed" class="grid flex-1 leading-tight">
                    <span class="truncate font-medium">Guest</span>
                    <span
                        class="truncate text-xs text-muted-foreground group-hover:text-sidebar-accent-foreground"
                        >Sign in</span
                    >
                </span>
            </Link>
        </template>

        <slot />
    </OrielShell>
</template>
