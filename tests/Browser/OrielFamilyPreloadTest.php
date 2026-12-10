<?php

declare(strict_types=1);

use App\Models\Project;

// The first response names the table family's chunk, so it downloads beside the entry script
// rather than after it has run. The server side is pinned in core's PreloadFamiliesTest; this is
// the browser's side: it started the fetch while the entry's own files were still arriving, and
// fetched it once.
//
// The assertion is the chunk's start against the end of the entry's static closure (the entry and
// every chunk it imports), because the entry cannot run before that closure has landed: a chunk
// the entry asks for itself starts after it, and one the head announces starts with it, on every
// run, so no margin tuned to a machine is needed. `initiatorType` cannot tell them apart, since
// Chromium reports a module preload as a script either way.

it('starts fetching the table family chunk before the entry has run, once, on a hard load of a page with a table', function () {
    Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active']);

    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
    $closure = function (string $key) use (&$closure, $manifest): array {
        return [$manifest[$key]['file'], ...array_merge(...array_map($closure, $manifest[$key]['imports'] ?? []))];
    };
    $chunk = collect($manifest)->first(fn (array $entry, string $key): bool => str_ends_with($key, '/dist/families/table.js'))['file'];
    $entry = json_encode(array_values(array_unique($closure('resources/js/app.ts'))));

    $page = visit('/oriel-projects')->inLightMode();
    awaitMounted($page);

    $timings = eventually(function () use ($page, $chunk, $entry): array {
        $timings = $page->script(<<<JS
            (() => {
                const resources = performance.getEntriesByType('resource');
                const files = {$entry};
                const closure = resources.filter((entry) => files.some((file) => entry.name.endsWith('/build/' + file)));
                const chunk = resources.filter((entry) => entry.name.endsWith('/build/{$chunk}'));

                return { chunks: chunk.length, closure: closure.length, started: chunk[0]?.startTime ?? null, entryLanded: Math.max(...closure.map((entry) => entry.responseEnd)) };
            })()
            JS);

        expect($timings['chunks'])->toBeGreaterThan(0);

        return $timings;
    });

    expect($timings['chunks'])->toBe(1)
        ->and($timings['closure'])->toBe(count(json_decode($entry, true)))
        ->and($timings['started'])->toBeLessThan($timings['entryLanded']);

    // No script was fetched twice: the preload and the import that follows share one request.
    expect($page->script(<<<'JS'
        (() => {
            const names = performance.getEntriesByType('resource').filter((entry) => entry.name.includes('/build/assets/') && entry.name.endsWith('.js')).map((entry) => entry.name);

            return names.filter((name, index) => names.indexOf(name) !== index);
        })()
        JS))->toBe([]);

    $page->assertNoJavaScriptErrors();
});

// The page's content is in the first paint with the shell, not a frame or two after it. The first
// largest-contentful-paint candidate is the first thing the browser painted that counts: when the
// shell paints alone, that is a shell element, and the content's heading is a later candidate. The
// property is ordering (which element was painted first), not a duration, so a loaded machine
// moves every time but never the order: the content draws in the task that mounts the shell once
// the chunk is ready, and a frame can only separate them when it is not.
it('paints the page content in the first contentful paint, not after the shell', function () {
    Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active']);

    $page = visit('/oriel-projects')->inLightMode();
    awaitMounted($page);

    $candidates = settledScript($page, <<<'JS'
        new Promise((resolve) => {
            new PerformanceObserver((list, observer) => {
                observer.disconnect();
                resolve(list.getEntries().map((entry) => ({
                    tag: entry.element?.tagName ?? null,
                    inContent: entry.element?.closest('[data-slot="shell-content-limit"]') != null,
                })));
            }).observe({ type: 'largest-contentful-paint', buffered: true });
        })
        JS);

    expect($candidates)->not->toBeEmpty()
        ->and($candidates[0]['inContent'])->toBeTrue();
});
