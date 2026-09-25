<script setup lang="ts">
/**
 * The Vue half of a node the Check page writes with `Custom::make()` rather than a class of its
 * own. The holder and the base produce the same `{type, props, children}` shape, so registration
 * is the same for both. `body` renders as text: a prop is data, so a string with tags arrives as
 * those characters, which the Check page's test asserts.
 */
defineProps<{
    tone?: 'note' | 'caution';
    body?: string;
}>();
</script>

<template>
    <p
        data-slot="playground-callout"
        :data-tone="tone"
        class="rounded-md border border-border bg-muted/40 p-3 text-sm text-foreground"
    >
        {{ body }}
    </p>
</template>
