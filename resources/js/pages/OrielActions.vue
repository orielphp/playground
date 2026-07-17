<script setup lang="ts">
import { useAppearance } from '@/composables/useAppearance';
import { Head } from '@inertiajs/vue3';
import type { OrielEnvelope } from '@oriel/vue3';
import { OrielModalHost, OrielRenderer, OrielToaster } from '@oriel/vue3';

defineProps<{
    envelope: OrielEnvelope;
}>();

const { resolvedAppearance, updateAppearance } = useAppearance();

function toggleAppearance(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}
</script>

<template>
    <Head title="Oriel Actions" />

    <div class="min-h-screen bg-background p-8 text-foreground">
        <div class="mx-auto flex max-w-2xl flex-col gap-6">
            <button
                type="button"
                data-testid="appearance-toggle"
                class="self-end rounded-md border border-border px-3 py-1 text-sm text-muted-foreground hover:text-foreground"
                @click="toggleAppearance"
            >
                {{ resolvedAppearance === 'dark' ? 'Light' : 'Dark' }} mode
            </button>

            <OrielRenderer :envelope="envelope" />
        </div>
    </div>

    <OrielModalHost />
    <OrielToaster :theme="resolvedAppearance" />
</template>
