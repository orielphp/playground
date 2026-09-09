<script setup lang="ts">
/**
 * The Vue half of a node the Check page writes with `Custom::make()` rather
 * than with a class of its own (ADR-0077 D3, the holder).
 *
 * Nothing here knows or cares which PHP surface wrote the node: the holder and
 * the base produce the same `{type, props, children}` shape, so a registered
 * component is registered the same way for both.
 *
 * `body` is rendered as TEXT, and that is the property the Check page's test
 * asserts with a markup payload: a prop is data, so a string containing tags
 * arrives as those characters rather than as elements.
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
