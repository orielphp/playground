<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell, ChevronsUpDown, LogIn } from '@lucide/vue';
import { OrielShell } from '@orielphp/vue3';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useAppearance } from '@/composables/useAppearance';
import { login } from '@/routes';

// The Oriel pages' persistent layout: Oriel's default shell, fed by the orielNavigation prop the
// pages and resources declare (HandleInertiaRequests). The shell draws no user row and no bell, so
// both are the playground's own content in its slots.
const page = usePage();

// Typed non-null by the starter kit, but the demo pages are public, so a guest is the usual reader.
const user = computed(() => page.props.auth.user ?? null);

const unreadNotifications = computed(() => {
    const count = page.props.unreadNotifications;

    return typeof count === 'number' ? count : 0;
});

const { appearance, updateAppearance } = useAppearance();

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
        :toaster="toasterPlacement"
        @update:appearance="updateAppearance"
    >
        <template #bell>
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

        <template #user="{ collapsed }">
            <DropdownMenu v-if="user !== null">
                <DropdownMenuTrigger
                    :class="[rowClass, rowSize(collapsed)]"
                    data-testid="user-menu"
                >
                    <UserInfo :user="user" :show-email="!collapsed" />
                    <ChevronsUpDown
                        v-if="!collapsed"
                        class="ml-auto size-4"
                        aria-hidden="true"
                    />
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    class="min-w-56 rounded-lg"
                    side="top"
                    align="start"
                    :side-offset="4"
                >
                    <UserMenuContent :user="user" />
                </DropdownMenuContent>
            </DropdownMenu>
            <Link
                v-else
                :href="login()"
                :aria-label="collapsed ? 'Log in' : undefined"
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
                        >Log in</span
                    >
                </span>
            </Link>
        </template>

        <slot />
    </OrielShell>
</template>
