<script setup lang="ts">
import type { OrielEnvelope } from '@oriel/vue3';
import { OrielPage } from '@oriel/vue3';

defineProps<{
    envelope: OrielEnvelope;
    title?: string;
}>();
</script>

<template>
    <OrielPage :envelope="envelope" :title="title" />
</template>
