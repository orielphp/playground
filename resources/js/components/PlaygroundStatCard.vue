<script setup lang="ts">
import { TrendingDown, TrendingUp } from '@lucide/vue';
import { computed } from 'vue';

/**
 * The Vue half of `App\Schema\StatCard`, registered as `playground:stat-card` in
 * resources/js/lib/orielRegistry.ts. Application-owned, so it lives in the application,
 * deliberately plain: the wire carried data and this file did the rendering. Every expected prop
 * is declared, because a prop the server sends and this file does not declare is dropped before
 * mount.
 */
type Trend = { direction: 'up' | 'down'; percentage: number };

const props = defineProps<{
    heading?: string;
    value?: string;
    trend?: Trend;
}>();

const rising = computed(() => props.trend?.direction === 'up');
</script>

<template>
    <article
        data-slot="playground-stat-card"
        class="flex flex-col gap-1 rounded-lg border border-border bg-card p-4 text-card-foreground"
    >
        <p class="text-sm text-muted-foreground">{{ heading }}</p>
        <p class="text-2xl font-semibold tabular-nums">{{ value }}</p>
        <p
            v-if="trend"
            class="flex items-center gap-1 text-sm text-muted-foreground"
        >
            <component
                :is="rising ? TrendingUp : TrendingDown"
                class="size-4 shrink-0"
                aria-hidden="true"
            />
            <span
                >{{ rising ? 'Up' : 'Down' }} {{ trend.percentage }}% on last
                month</span
            >
        </p>
        <slot />
    </article>
</template>
