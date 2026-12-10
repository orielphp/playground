<script setup lang="ts">
import { computed } from 'vue';

/**
 * The Vue half of a `CustomColumn`, registered as `playground:progress-bar` in
 * resources/js/lib/orielRegistry.ts. The renderer passes the cell state as `value`, the row's key
 * as `rowKey` and each `props()` entry as a prop of its own; only declared props arrive.
 */
const props = defineProps<{
    value: number | null;
    rowKey: string;
    max?: number;
}>();

const percent = computed(() => {
    const max = props.max ?? 100;

    return max > 0
        ? Math.min(100, Math.max(0, ((props.value ?? 0) / max) * 100))
        : 0;
});
</script>

<template>
    <div
        data-slot="playground-progress-bar"
        :data-row-key="rowKey"
        class="flex items-center justify-end gap-2"
    >
        <div
            class="h-2 w-20 overflow-hidden rounded-full bg-muted"
            role="progressbar"
            :aria-valuenow="value ?? 0"
            aria-valuemin="0"
            :aria-valuemax="max ?? 100"
            aria-label="Progress"
        >
            <div
                class="h-full rounded-full bg-primary"
                :style="{ width: `${percent}%` }"
            />
        </div>
        <span class="text-foreground tabular-nums">{{ value ?? 0 }}%</span>
    </div>
</template>
