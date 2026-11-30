<script setup lang="ts">
import type { OrielEnvelope, OrielNode } from '@orielphp/vue3';
import { OrielPage } from '@orielphp/vue3';
import { registry } from '@/lib/orielRegistry';

// `regions` is optional: a page with none sends no such prop. A page that declares one renders its
// placeholder blank until this wrapper passes it through, the one wiring step regions ask of a
// host.
defineProps<{
    envelope: OrielEnvelope;
    title?: string;
    regions?: Record<string, OrielNode[]>;
}>();
</script>

<template>
    <OrielPage
        :envelope="envelope"
        :title="title"
        :regions="regions"
        :registry="registry"
    />
</template>
