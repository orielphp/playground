<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import type { OrielEnvelope } from '@oriel/vue3';
import { OrielRenderer } from '@oriel/vue3';

defineProps<{
    envelope: OrielEnvelope;
}>();
</script>

<template>
    <Head title="Oriel Actions" />

    <OrielRenderer :envelope="envelope" />
</template>
