<?php

use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Support\LazyChunkPreloads;

// The root template's head: what every first response carries before the renderer runs.

it('describes the site for search engines', function () {
    expect($this->get('/')->assertOk()->getContent())
        ->toContain('<meta name="description" content="Oriel playground: ');
});

it('sends the axe recorder to the browser suite and never to production', function () {
    expect($this->get('/')->getContent())->toContain('window.__orielScanState');

    $this->app['env'] = 'production';

    expect($this->get('/')->assertOk()->getContent())->not->toContain('__orielScanState');
});

it('preloads the on demand chunks the first tree draws beside the entry, and nothing the entry loads', function () {
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
    $chunk = collect($manifest)->first(fn (array $chunk, string $key): bool => str_ends_with($key, 'dist/components/OrielDatePicker2.vue.js'));
    $entry = $manifest['resources/js/app.ts'];
    $preloads = fn (string $url): array => preg_match_all('/<link rel="modulepreload" href="[^"]*\/build\/([^"]+)">/', $this->get($url)->assertOk()->getContent(), $found) ? $found[1] : [];
    $expected = [$chunk['file'], ...array_map(fn (string $key): string => $manifest[$key]['file'], array_diff($chunk['imports'], $entry['imports']))];

    // The orders list's date filters draw date pickers; the welcome page draws none.
    expect(array_intersect($preloads('/shop/orders'), $expected))->toEqualCanonicalizing($expected)
        ->and(array_intersect($preloads('/shop/orders'), array_map(fn (string $key): string => $manifest[$key]['file'], $entry['imports'])))->toBe([])
        ->and(array_filter($preloads('/'), fn (string $file): bool => str_contains($file, 'Picker')))->toBe([]);
});

it('preloads the rich editor\'s chunk, which carries Tiptap, only for an editor the first paint draws, never for one in a modal', function () {
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
    $editor = collect($manifest)->first(fn (array $chunk, string $key): bool => str_ends_with($key, 'dist/components/OrielRichEditor2.vue.js'))['file'];
    $preloads = fn (string $url): array => preg_match_all('/<link rel="modulepreload" href="[^"]*\/build\/([^"]+)">/', $this->get($url)->assertOk()->getContent(), $found) ? $found[1] : [];
    $order = Order::factory()->create();
    Customer::factory()->create();

    // The order's notes are drawn with the page; the customers list's editor sits in each row's Send email modal.
    expect($preloads("/shop/orders/{$order->id}/edit"))->toContain($editor)
        ->and($preloads('/shop/customers'))->not->toContain($editor);
});

it('ships Chart.js and the colour helper its outlines darken with as one chunk, so a chart costs one request, which a page drawing charts preloads', function () {
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
    $closure = function (array $keys) use (&$closure, $manifest): array {
        $files = [];

        foreach ($keys as $key) {
            $files = [...$files, $manifest[$key]['file'], ...$closure($manifest[$key]['imports'] ?? [])];
        }

        return array_values(array_unique($files));
    };
    // What the renderer's chart loader imports on demand: Chart.js itself, or the renderer's module that carries it.
    $loads = array_keys(array_filter($manifest, fn (array $chunk, string $key): bool => ($chunk['isDynamicEntry'] ?? false) && (str_contains($key, 'node_modules/chart.js/') || str_ends_with($key, 'dist/lib/chartRuntime.js')), ARRAY_FILTER_USE_BOTH));

    $chunk = array_values(array_diff($closure($loads), $closure($manifest['resources/js/app.ts']['imports'])));
    $preloads = fn (string $url): array => preg_match_all('/<link rel="modulepreload" href="[^"]*\/build\/([^"]+)">/', $this->get($url)->assertOk()->getContent(), $found) ? $found[1] : [];

    // The dashboards' first paints hold lazy charts' placeholders, so they announce the chunk; the welcome page draws none.
    expect($loads)->not->toBe([])
        ->and($chunk)->toHaveCount(1)
        ->and(array_values(array_intersect($preloads('/shop'), $chunk)))->toBe($chunk)
        ->and(array_values(array_intersect($preloads('/hr'), $chunk)))->toBe($chunk)
        ->and(array_intersect($preloads('/'), $chunk))->toBe([]);
});

// P2-17: the preload list is a hand copy of the renderer's lazy modules, keyed on build output names, so a rename drops a preload silently unless each tail is checked.
it('names a built chunk for every on demand type the preload list holds', function () {
    $manifest = array_keys(json_decode(file_get_contents(public_path('build/manifest.json')), true));
    $modules = (new ReflectionClass(LazyChunkPreloads::class))->getReflectionConstant('MODULES')->getValue();

    expect($modules)->not->toBe([]);

    foreach ($modules as $type => $tail) {
        expect(array_filter($manifest, fn (string $key): bool => str_ends_with($key, $tail)))->not->toBe([], "no built chunk ends with {$tail} for {$type}");
    }
});
