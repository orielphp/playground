import { createDefaultRegistry } from '@orielphp/vue3';
import PlaygroundAddressField from '@/components/PlaygroundAddressField.vue';
import PlaygroundCallout from '@/components/PlaygroundCallout.vue';
import PlaygroundFeatureCategories from '@/components/PlaygroundFeatureCategories.vue';
import PlaygroundProgressBar from '@/components/PlaygroundProgressBar.vue';
import PlaygroundStatCard from '@/components/PlaygroundStatCard.vue';

// The application's own node types, spread over the core types, so `playground:stat-card` and
// `playground:callout` resolve here while every core type resolves as before. Built once at module
// scope: the registry never changes, and a new object per render would re-provide it and re-render
// the tree. `playground:deliberately-unregistered` is absent on purpose, so the tolerant runtime's
// notice fires beside rendering neighbours.
export const registry = createDefaultRegistry({
    'playground:stat-card': PlaygroundStatCard,
    'playground:callout': PlaygroundCallout,
    'playground:feature-categories': PlaygroundFeatureCategories,
    // A `CustomColumn`'s component: the table cell twin of the node types above.
    'playground:progress-bar': PlaygroundProgressBar,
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
