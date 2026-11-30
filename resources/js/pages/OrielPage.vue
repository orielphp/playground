<script setup lang="ts">
import type { OrielEnvelope, OrielNode } from '@orielphp/vue3';
import { createDefaultRegistry, OrielPage } from '@orielphp/vue3';
import PlaygroundAddressField from '@/components/PlaygroundAddressField.vue';
import PlaygroundAvatar from '@/components/PlaygroundAvatar.vue';
import PlaygroundCallout from '@/components/PlaygroundCallout.vue';
import PlaygroundFeatureCategories from '@/components/PlaygroundFeatureCategories.vue';
import PlaygroundStatCard from '@/components/PlaygroundStatCard.vue';

// `regions` is optional: a page with none sends no such prop. A page that declares one renders its
// placeholder blank until this wrapper passes it through, the one wiring step regions ask of a
// host.
defineProps<{
    envelope: OrielEnvelope;
    title?: string;
    regions?: Record<string, OrielNode[]>;
}>();

// The application's own node types, spread over the core types, so `playground:stat-card` and
// `playground:callout` resolve here while every core type resolves as before. Built once at module
// scope: the registry never changes, and a new object per render would re-provide it and re-render
// the tree. `playground:deliberately-unregistered` is absent on purpose, so the tolerant runtime's
// notice fires beside rendering neighbours.
const registry = createDefaultRegistry({
    'playground:stat-card': PlaygroundStatCard,
    'playground:callout': PlaygroundCallout,
    'playground:feature-categories': PlaygroundFeatureCategories,
    'playground:avatar': PlaygroundAvatar,
    // The application's own field, registered as an entry rather than a bare component because a
    // field also owes the form its initial value. The resolver reads the node, as every core
    // field's does, so the server's `default()` seeds it; ignoring the argument would overwrite
    // that with an empty object.
    'playground:address': {
        component: PlaygroundAddressField,
        fieldDefault: (node) =>
            (node.props?.default as Record<string, string> | undefined) ?? {},
    },
});
</script>

<template>
    <OrielPage
        :envelope="envelope"
        :title="title"
        :regions="regions"
        :registry="registry"
    />
</template>
