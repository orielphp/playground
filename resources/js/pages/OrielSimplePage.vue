<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { OrielEnvelope } from '@orielphp/vue3';
import { OrielSimplePage } from '@orielphp/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { registry } from '@/lib/orielRegistry';
import { home } from '@/routes';

// Core's SimplePage (the Sign in page): Oriel's centred card with the playground's logo as the brand, and no shell.
// hasLogo defaults to true, as core sends it only when false; a bare optional boolean would read false.
withDefaults(
    defineProps<{
        envelope: OrielEnvelope;
        title?: string;
        heading?: string;
        subheading?: string;
        hasLogo?: boolean;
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
        :registry="registry"
    >
        <template #brand>
            <Link :href="home()" class="flex items-center justify-center">
                <AppLogoIcon
                    class="size-9 fill-current text-foreground"
                    aria-hidden="true"
                />
                <span class="sr-only">Home</span>
            </Link>
        </template>
    </OrielSimplePage>
</template>
