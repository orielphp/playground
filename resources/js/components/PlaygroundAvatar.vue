<script setup lang="ts">
import { computed } from 'vue';

/**
 * v5's default user avatar at the account widget's `lg` size: the name's initials in a circle. Registered as
 * `playground:avatar` in resources/js/pages/OrielPage.vue, as core has no avatar node.
 */
const props = defineProps<{ name?: string }>();

const initials = computed(() =>
    (props.name ?? '')
        .split(/\s+/)
        .filter((part) => part !== '')
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join(''),
);
</script>

<template>
    <span
        role="img"
        :aria-label="name"
        class="flex size-10 items-center justify-center rounded-full bg-muted text-sm font-medium text-foreground"
        data-slot="playground-avatar"
        ><span aria-hidden="true">{{ initials }}</span></span
    >
</template>
