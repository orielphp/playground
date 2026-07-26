<script setup lang="ts">
import type { OrielEnvelope, OrielNode } from '@oriel/vue3';
import { OrielPage } from '@oriel/vue3';

// `regions` is optional (ADR-0039): a page declaring none sends no such prop, so
// forwarding it costs nothing and every existing page keeps working untouched. A
// page that DOES declare one renders its placeholder as a permanent blank until
// the wrapper passes it through, which is the single wiring step regions ask of
// a host application.
defineProps<{
    envelope: OrielEnvelope;
    title?: string;
    regions?: Record<string, OrielNode[]>;
}>();
</script>

<template>
    <OrielPage :envelope="envelope" :title="title" :regions="regions" />
</template>
