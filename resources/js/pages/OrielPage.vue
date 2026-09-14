<script setup lang="ts">
import type { OrielEnvelope, OrielNode } from '@oriel/vue3';
import { createDefaultRegistry, OrielPage } from '@oriel/vue3';
import PlaygroundAddressField from '@/components/PlaygroundAddressField.vue';
import PlaygroundCallout from '@/components/PlaygroundCallout.vue';
import PlaygroundStatCard from '@/components/PlaygroundStatCard.vue';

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

// The application's own node types (ADR-0077). This is the OTHER wiring step,
// and it is the one the component hatch asks for: the map is spread over the
// core types, so `playground:stat-card` and `playground:callout` resolve here
// and nowhere else, while every core type keeps resolving as before.
//
// Built once at module scope rather than per render, because the registry is
// immutable for this application's lifetime and a new object every render
// would re-provide a new value and re-render the whole tree.
//
// `playground:deliberately-unregistered` is ABSENT on purpose, and the absence
// is the point: it is the sibling that proves the tolerant runtime's notice
// still fires while its neighbours render (ADR-0077 D4).
const registry = createDefaultRegistry({
    'playground:stat-card': PlaygroundStatCard,
    'playground:callout': PlaygroundCallout,
    // The application's own FIELD (ADR-0079). It registers as an ENTRY rather
    // than a bare component, because a field owes the form one more thing than
    // a display node does: the value to seed when the page first renders. The
    // resolver reads the NODE, exactly as every core field's does, so the
    // server's `default()` is what seeds it; a resolver ignoring its argument
    // would quietly overwrite that with an empty object.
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
