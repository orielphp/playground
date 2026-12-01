<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { OrielEnvelope } from '@orielphp/vue3';
import { OrielSimplePage } from '@orielphp/vue3';
import { registry } from '@/lib/orielRegistry';
import { home } from '@/routes';

// Core's SimplePage (the Sign in page): Oriel's centred card with the brand the sidebar's header draws, and no shell.
// hasLogo defaults to true, as core sends it only when false; a bare optional boolean would read false.
withDefaults(
    defineProps<{
        envelope: OrielEnvelope;
        title?: string;
        heading?: string;
        subheading?: string;
        hasLogo?: boolean;
        maxWidth?: string;
        fullWidthFormActions?: boolean;
        formActionsAlignment?: string;
    }>(),
    { hasLogo: true },
);
</script>

<template>
    <OrielSimplePage
        :envelope="envelope"
        :title="title"
        :heading="heading"
        :subheading="subheading"
        :has-logo="hasLogo"
        :max-width="maxWidth"
        :full-width-form-actions="fullWidthFormActions"
        :form-actions-alignment="formActionsAlignment"
        :registry="registry"
    >
        <template #brand>
            <Link :href="home()" class="flex items-center gap-3">
                <span
                    class="flex aspect-square size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-base font-semibold text-primary-foreground"
                    aria-hidden="true"
                    >O</span
                >
                <span class="grid text-start leading-tight">
                    <span class="truncate text-sm font-semibold text-foreground"
                        >Oriel</span
                    >
                    <span
                        class="truncate text-xs font-normal text-muted-foreground"
                        >Playground</span
                    >
                </span>
            </Link>
        </template>
    </OrielSimplePage>
</template>
