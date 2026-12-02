<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { resolveIcon } from '@orielphp/vue3';
import { useId } from 'vue';

/**
 * The demo's features overview cards (`resources/views/filament/widgets/features-overview.blade.php`
 * in filamentphp/demo, the demo's own view, not a Filament component), registered as
 * `playground:feature-categories` in resources/js/lib/orielRegistry.ts: the cards flow in CSS columns,
 * each under a coloured bar, and a feature's whole row is one link named by the feature. The demo's
 * gray-400 descriptions fail contrast, so the muted tokens stand in.
 */
type Feature = {
    name: string;
    description: string;
    url: string;
    resource: string;
};
type Category = {
    name: string;
    icon: string;
    color: keyof typeof palette;
    features: Feature[];
};

defineProps<{ categories?: Category[] }>();

// Literal classes, so Tailwind's scan finds them: the demo's gradient bar, icon tile and dot per colour.
const palette = {
    blue: {
        bar: 'from-blue-500 to-indigo-500',
        tile: 'bg-blue-50 text-blue-600 ring-blue-200/80 dark:bg-blue-500/10 dark:text-blue-400 dark:ring-blue-500/20',
        dot: 'bg-blue-500',
    },
    violet: {
        bar: 'from-violet-500 to-purple-500',
        tile: 'bg-violet-50 text-violet-600 ring-violet-200/80 dark:bg-violet-500/10 dark:text-violet-400 dark:ring-violet-500/20',
        dot: 'bg-violet-500',
    },
    amber: {
        bar: 'from-amber-500 to-orange-500',
        tile: 'bg-amber-50 text-amber-600 ring-amber-200/80 dark:bg-amber-500/10 dark:text-amber-400 dark:ring-amber-500/20',
        dot: 'bg-amber-500',
    },
    rose: {
        bar: 'from-rose-500 to-pink-500',
        tile: 'bg-rose-50 text-rose-600 ring-rose-200/80 dark:bg-rose-500/10 dark:text-rose-400 dark:ring-rose-500/20',
        dot: 'bg-rose-500',
    },
    emerald: {
        bar: 'from-emerald-500 to-teal-500',
        tile: 'bg-emerald-50 text-emerald-600 ring-emerald-200/80 dark:bg-emerald-500/10 dark:text-emerald-400 dark:ring-emerald-500/20',
        dot: 'bg-emerald-500',
    },
    cyan: {
        bar: 'from-cyan-500 to-sky-500',
        tile: 'bg-cyan-50 text-cyan-600 ring-cyan-200/80 dark:bg-cyan-500/10 dark:text-cyan-400 dark:ring-cyan-500/20',
        dot: 'bg-cyan-500',
    },
    gray: {
        bar: 'from-gray-500 to-slate-600',
        tile: 'bg-gray-100 text-gray-600 ring-gray-200/80 dark:bg-gray-500/10 dark:text-gray-400 dark:ring-gray-500/20',
        dot: 'bg-gray-500',
    },
};

const id = useId();
</script>

<template>
    <div
        data-slot="playground-feature-categories"
        class="columns-1 gap-6 space-y-6 md:columns-2 xl:columns-3"
    >
        <section
            v-for="(category, c) in categories"
            :key="category.name"
            data-slot="playground-feature-category"
            :aria-labelledby="`${id}-${c}`"
            class="break-inside-avoid overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-sm"
        >
            <div
                class="h-1 bg-gradient-to-r"
                :class="palette[category.color].bar"
            />
            <div class="flex items-center gap-3 px-5 pt-4 pb-3">
                <div
                    class="flex size-10 shrink-0 items-center justify-center rounded-lg ring-1"
                    :class="palette[category.color].tile"
                >
                    <component
                        :is="resolveIcon(category.icon)"
                        class="size-5"
                        aria-hidden="true"
                    />
                </div>
                <div class="min-w-0">
                    <h3 :id="`${id}-${c}`" class="text-sm font-semibold">
                        {{ category.name }}
                    </h3>
                    <p class="text-xs text-muted-foreground">
                        {{ category.features.length }}
                        {{
                            category.features.length === 1
                                ? 'feature'
                                : 'features'
                        }}
                    </p>
                </div>
            </div>
            <div class="mx-5 border-t border-border" />
            <ul class="p-2">
                <li
                    v-for="(feature, f) in category.features"
                    :key="feature.name"
                >
                    <Link
                        :href="feature.url"
                        :aria-labelledby="`${id}-${c}-${f}`"
                        :aria-describedby="`${id}-${c}-${f}-d`"
                        class="group flex items-center gap-3 rounded-lg px-3 py-2.5 transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <span
                            class="size-1.5 shrink-0 rounded-full opacity-40 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
                            :class="palette[category.color].dot"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span
                                    :id="`${id}-${c}-${f}`"
                                    class="truncate text-sm font-medium"
                                    >{{ feature.name }}</span
                                >
                                <span
                                    class="shrink-0 rounded-md bg-muted px-1.5 py-0.5 text-[10px] leading-tight font-medium text-foreground"
                                    >{{ feature.resource }}</span
                                >
                            </span>
                            <span
                                :id="`${id}-${c}-${f}-d`"
                                class="mt-0.5 block text-xs leading-relaxed text-muted-foreground"
                                >{{ feature.description }}</span
                            >
                        </span>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100 rtl:-scale-x-100"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
        </section>
    </div>
</template>
