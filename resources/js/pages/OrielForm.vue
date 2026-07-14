<script setup lang="ts">
import { useAppearance } from '@/composables/useAppearance';
import { Head } from '@inertiajs/vue3';
import type { OrielEnvelope } from '@oriel/vue3';
import { OrielRenderer } from '@oriel/vue3';

defineProps<{
    envelope: OrielEnvelope;
    status?: string | null;
}>();

const { resolvedAppearance, updateAppearance } = useAppearance();

function toggleAppearance(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}
</script>

<template>
    <Head title="Oriel Form" />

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

            <div
                v-if="status"
                data-testid="flash-status"
                role="status"
                class="rounded-lg border border-primary/30 bg-primary/10 px-4 py-3 text-sm text-foreground"
            >
                {{ status }}
            </div>

            <OrielRenderer :envelope="envelope" />
        </div>
    </div>
</template>
