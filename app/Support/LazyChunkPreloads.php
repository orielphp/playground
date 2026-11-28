<?php

namespace App\Support;

use Illuminate\Support\Facades\Vite;

/**
 * The renderer loads its heaviest components on demand, so a page whose first tree holds one
 * fetched its chunk only after the entry ran. The page's props name every node type it draws, so
 * the first response can announce those chunks beside the entry and the browser fetches them in
 * parallel with it.
 */
final class LazyChunkPreloads
{
    /** Each on demand node type, by the tail of the renderer module its chunk is built from. */
    private const array MODULES = [
        'rich-editor' => 'dist/components/OrielRichEditor2.vue.js',
        'date-picker' => 'dist/components/OrielDatePicker2.vue.js',
        'date-time-picker' => 'dist/components/OrielDateTimePicker2.vue.js',
        'time-picker' => 'dist/components/OrielTimePicker2.vue.js',
        'color-picker' => 'dist/components/OrielColorPicker2.vue.js',
        'rule-builder' => 'dist/components/OrielRuleBuilder2.vue.js',
        'currency' => 'dist/components/fields/OrielCurrencyControl2.vue.js',
        'chart' => 'dist/lib/chartRuntime.js',
        'markdown-editor' => 'easymde/src/js/easymde.js',
        'slider' => 'nouislider/dist/nouislider.mjs',
    ];

    /** The on demand types the renderer fetches only once drawn (its `preload: false`): the rich editor's chunk carries Tiptap. */
    private const array DRAWN_ONLY = ['rich-editor'];

    /**
     * The node types a value holds outside an action's or a bulk action's own nodes, which are its
     * modal: the types the first paint draws.
     *
     * @return list<string>
     */
    private static function drawnTypes(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $type = $value['type'] ?? null;

        if ($type === 'action' || $type === 'bulk-action') {
            return [];
        }

        $types = is_string($type) ? [$type] : [];

        foreach ($value as $child) {
            array_push($types, ...self::drawnTypes($child));
        }

        return $types;
    }

    /**
     * The built URLs to preload for a page: each on demand chunk its props name, with every chunk
     * that chunk statically imports, minus what the entry already loads. Empty under the dev server or with
     * no build.
     *
     * @param  array<string, mixed>  $page
     * @return list<string>
     */
    public static function for(array $page, string $entry = 'resources/js/app.ts'): array
    {
        $path = public_path('build/manifest.json');

        if (Vite::isRunningHot() || ! is_file($path)) {
            return [];
        }

        /** @var array<string, array{file: string, imports?: list<string>}> $manifest */
        $manifest = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $props = (string) json_encode($page['props'] ?? []);
        preg_match_all('/"type":"([a-z-]+)"/', $props, $types);
        $types = array_diff($types[1], self::DRAWN_ONLY);
        // A lazy widget's placeholder shaped as a chart is a chart the band's request draws next.
        if (str_contains($props, '"shape":"chart"')) {
            $types[] = 'chart';
        }
        // The renderer fetches these only once one is drawn, so a closed modal's names none.
        array_push($types, ...array_intersect(self::DRAWN_ONLY, self::drawnTypes($page['props'] ?? [])));
        $wanted = array_intersect_key(self::MODULES, array_flip($types));

        if ($wanted === []) {
            return [];
        }

        $loaded = self::closure($manifest, [$entry], except: []);
        $starts = array_values(array_filter(array_keys($manifest), fn (string $key): bool => array_any($wanted, fn (string $tail): bool => str_ends_with($key, $tail))));

        return array_map(
            fn (string $key): string => asset('build/'.$manifest[$key]['file']),
            self::closure($manifest, $starts, except: $loaded),
        );
    }

    /**
     * The chunks $starts reach through their static imports, never entering a chunk in $except.
     * A chunk's own dynamic imports are left to it, as the renderer's preload on tree arrival
     * leaves them.
     *
     * @param  array<string, array{file: string, imports?: list<string>}>  $manifest
     * @param  list<string>  $starts
     * @param  list<string>  $except
     * @return list<string>
     */
    private static function closure(array $manifest, array $starts, array $except): array
    {
        $seen = array_fill_keys($except, false);
        $queue = $starts;

        while ($queue !== []) {
            $key = array_shift($queue);

            if (isset($seen[$key]) || ! isset($manifest[$key])) {
                continue;
            }

            $seen[$key] = true;
            array_push($queue, ...$manifest[$key]['imports'] ?? []);
        }

        return array_keys(array_filter($seen));
    }
}
