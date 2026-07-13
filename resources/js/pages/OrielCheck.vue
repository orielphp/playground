<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ORIEL_VUE_VERSION, OrielBadge } from '@oriel/vue3';

defineProps<{
    coreVersion: string;
}>();
</script>

<template>
    <Head title="Oriel Check" />

    <div class="flex min-h-screen flex-col items-center justify-center gap-6 bg-background p-8 text-foreground">
        <h1 class="text-2xl font-semibold">Oriel link check</h1>

        <dl class="grid grid-cols-[auto_auto] gap-x-6 gap-y-2 text-sm">
            <dt class="font-medium text-muted-foreground">Core (oriel/oriel)</dt>
            <dd data-testid="core-version">{{ coreVersion }}</dd>

            <dt class="font-medium text-muted-foreground">Renderer (@oriel/vue3)</dt>
            <dd data-testid="renderer-version">{{ ORIEL_VUE_VERSION }}</dd>
        </dl>

        <OrielBadge data-testid="oriel-badge">Rendered by @oriel/vue3</OrielBadge>
    </div>
</template>
