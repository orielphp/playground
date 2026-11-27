<?php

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
