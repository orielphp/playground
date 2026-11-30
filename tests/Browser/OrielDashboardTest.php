<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

// The dashboard demo, kept to what only a browser shows: real canvas paint, painted geometry, the
// native data table disclosure and the collapsed fold. The poll's request is pinned in
// OrielDeferredRegionTest, the values and series in Feature/OrielDashboardReadingsTest.

function seedDashboard(): Project
{
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'status' => 'active',
        'budget' => 120000,
        'is_featured' => true,
        // Today, not a few days ago: on the first days of a month `subDays(3)` lands in last
        // month, and the chart assertion below counts one project per month.
        'created_at' => now(),
    ]);

    Project::factory()->create([
        'name' => 'Renderer audit',
        'status' => 'planned',
        'budget' => 64500,
        'is_featured' => false,
        'created_at' => now()->subMonthNoOverflow(),
    ]);

    Task::factory()->count(3)->create(['project_id' => $project->id, 'done' => true]);
    Task::factory()->count(2)->create(['project_id' => $project->id, 'done' => false]);

    return $project;
}

// The data table is visually opt-in. The page renders one chart in each posture, so the
// suppression assertion and its positive control sit on the same render rather than in different
// runs.
it('opens the opted-in chart\'s data table on demand and leaves it out of the way when closed', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    // The second chart called ->dataTable(), so it renders the disclosure. Closed by default: an
    // affordance, not a second chart.
    $opened = $page->script(<<<'JS'
        (function () {
            var chart = document.querySelectorAll('[data-slot="chart"]')[1];
            var table = chart.querySelector('[data-slot="chart-table"]');

            return { tagName: table.tagName, open: table.open, summary: chart.querySelector('summary').textContent.trim() };
        })()
    JS);

    expect($opened['tagName'])->toBe('DETAILS')
        ->and($opened['open'])->toBeFalse()
        ->and($opened['summary'])->toBe('View as data table');

    // Exactly one summary exists on the page: the default chart above contributes none.
    expect($page->script('document.querySelectorAll("summary").length'))->toBe(1);

    $page->click('[data-slot="chart-table"] summary');

    $after = $page->script(<<<'JS'
        (function () {
            var chart = document.querySelectorAll('[data-slot="chart"]')[1];
            var table = chart.querySelector('[data-slot="chart-table"]');

            return {
                open: table.open,
                caption: table.querySelector('table caption').textContent.trim(),
                painted: Math.round(table.querySelector('table').getBoundingClientRect().height),
            };
        })()
    JS);

    expect($after['open'])->toBeTrue()
        ->and($after['caption'])->toContain('Tasks completed')
        ->and($after['painted'])->toBeGreaterThan(1);
});

// A canvas that is present, correctly named, axe-clean and sitting beside a data table full of the
// right numbers can still be blank, because presence never implies paint: a first draw from an
// immediate watcher runs before the template ref exists, returns early, and nothing triggers it
// again.

it('paints the chart canvas rather than leaving it at its default size', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Projects created');

    // chart.js arrives through a dynamic import, so the first paint is one
    // network round trip after mount: the read waits on the paint itself.
    eventually(fn () => dashboardExpectPainted($page->script(<<<'JS'
        (function () {
            var canvas = document.querySelector('[data-slot="chart-canvas"] canvas');
            if (canvas === null) { return null; }
            var pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
            var opaque = 0;

            for (var i = 3; i < pixels.length; i += 4) {
                if (pixels[i] > 0) {
                    opaque += 1;
                }
            }

            var box = canvas.getBoundingClientRect();

            return { cssHeight: Math.round(box.height), backingHeight: canvas.height, opaque: opaque };
        })()
    JS), 224));
});

/**
 * The CSS box is the declared one; the backing store is that times the device pixel ratio, which
 * is 2 under Playwright. 150 is Chart.js's own default and is what an un-resized canvas reports.
 */
function dashboardExpectPainted(?array $painted, int $cssHeight): void
{
    expect($painted)->not->toBeNull()
        ->and($painted['cssHeight'])->toBe($cssHeight)
        ->and($painted['backingHeight'])->not->toBe(150)
        ->and($painted['opaque'])->toBeGreaterThan(0);
}

it('paints the stat sparkline into its own box', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    eventually(fn () => dashboardExpectPainted($page->script(<<<'JS'
        (function () {
            var canvas = document.querySelector('[data-slot="stat-chart"] canvas');
            if (canvas === null) { return null; }
            var pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
            var opaque = 0;

            for (var i = 3; i < pixels.length; i += 4) {
                if (pixels[i] > 0) {
                    opaque += 1;
                }
            }

            var box = canvas.getBoundingClientRect();

            return { cssHeight: Math.round(box.height), backingHeight: canvas.height, opaque: opaque };
        })()
    JS), 40));
});

it('repaints the chart when the reader flips the theme', function () {
    // A canvas holds painted literals, since the colour is resolved out of the cascade at draw
    // time and no CSS custom property reaches inside a canvas. So a chart drawn in light mode
    // keeps its light-mode colours in dark unless it repaints, and every assertion above stays
    // green.
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Projects created');

    // The MEAN of every opaque pixel rather than one sampled point: a single
    // coordinate can land on a grid line or on transparent background, where
    // both themes read identically and the assertion would pass on a chart
    // that never repainted.
    $sample = <<<'JS'
        (function () {
            var canvas = document.querySelector('[data-slot="chart-canvas"] canvas');
            var pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
            var red = 0, green = 0, blue = 0, seen = 0;

            for (var i = 0; i < pixels.length; i += 4) {
                if (pixels[i + 3] > 0) {
                    red += pixels[i];
                    green += pixels[i + 1];
                    blue += pixels[i + 2];
                    seen += 1;
                }
            }

            return seen === 0 ? [0, 0, 0] : [Math.round(red / seen), Math.round(green / seen), Math.round(blue / seen)];
        })()
    JS;

    // Chart.js animates every draw, so a sample is read once it holds still across five frames:
    // the settled paint, which is what the reader compares.
    $settled = '(async () => { const read = () => { try { return '.$sample.'; } catch (error) { return null; } };'
        .' const first = read(); for (let i = 0; i < 5; i++) { await new Promise((resolve) => requestAnimationFrame(resolve)); }'
        .' const second = read(); return JSON.stringify(first) === JSON.stringify(second) ? first : null; })()';

    $light = eventually(function () use ($page, $settled): array {
        $sampled = $page->script($settled);
        expect($sampled)->not->toBeNull()->and(array_sum((array) $sampled))->toBeGreaterThan(0);

        return $sampled;
    });

    // The theme button cycles from the unstored system choice: light first, then dark.
    $page->click('[data-slot="shell-theme-switcher"]');
    $page->assertAttribute('[data-slot="shell-theme-switcher"]', 'data-appearance', 'light');
    $page->click('[data-slot="shell-theme-switcher"]');
    $page->assertAttribute('[data-slot="shell-theme-switcher"]', 'data-appearance', 'dark');

    $dark = eventually(function () use ($page, $settled, $light): array {
        $sampled = $page->script($settled);
        expect($sampled)->not->toBeNull()->not->toBe($light);

        return $sampled;
    });

    // The property the reader describes: the painted pixel, not the class on the root element,
    // which is correct either way.
    expect($dark)->not->toBe($light);

    // A positive control on the sample itself: something was actually painted
    // in both readings, so "they differ" is not two empty canvases disagreeing
    // about nothing.
    expect(array_sum($light))->toBeGreaterThan(0)
        ->and(array_sum($dark))->toBeGreaterThan(0);
});

it('passes accessibility with the chart and its data table open, in light mode', function () {
    seedDashboard();

    withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->click('[data-slot="chart-table"] summary')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the chart and its data table open, in dark mode', function () {
    seedDashboard();

    withoutMotion(visit('/oriel-dashboard')->inDarkMode())
        ->click('[data-slot="chart-table"] summary')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes accessibility in its default state in both modes', function () {
    seedDashboard();

    withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-dashboard')->inDarkMode())
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('keeps the dashboard inside the viewport at 390 and stacks its tiles', function () {
    seedDashboard();

    $page = resizeAndSettle(withoutMotion(visit('/oriel-dashboard')->inLightMode()), 390, 844);

    // Resolved geometry, not the presence of a grid class. A bare columns(3) means three tracks
    // from lg up and one below, so a stats row stacks on a phone rather than crushing three cards
    // into 390px.
    $tracks = $page->script(
        "getComputedStyle(document.querySelector('[data-slot=\"stat\"]').closest('.grid')).gridTemplateColumns.split(' ').length"
    );

    expect($tracks)->toBe(1);

    $extent = $page->script('(() => { const d = document.documentElement;'
        .' return { scrollWidth: d.scrollWidth, clientWidth: d.clientWidth }; })()');

    expect($extent['scrollWidth'])->toBe($extent['clientWidth']);

    // The positive control for the track count above: the same grid resolves to
    // three at desktop, so the probe reads a real value rather than always one.
    resizeAndSettle($page, 1280, 900);

    $wide = $page->script(
        "getComputedStyle(document.querySelector('[data-slot=\"stat\"]').closest('.grid')).gridTemplateColumns.split(' ').length"
    );

    expect($wide)->toBe(3);
});

it('keeps the chart canvas inside its declared box', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    // maxHeight('14rem') is a layout flag, so it is measured rather than
    // asserted present: a canvas that ignored it would pass every other check
    // in this file while pushing the page down by several hundred pixels.
    $box = $page->script(
        "Math.round(document.querySelector('[data-slot=\"chart-canvas\"]').getBoundingClientRect().height)"
    );

    expect($box)->toBe(224);
});

it('folds a collapsible chart away and names the control from its heading', function () {
    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    $before = $page->script(
        '(() => {'
        .' const trigger = document.querySelector(\'[data-slot="chart-collapse-trigger"]\');'
        .' const body = document.getElementById(trigger.getAttribute("aria-controls"));'
        .' return {'
        .'  name: trigger.textContent.trim(),'
        .'  expanded: trigger.getAttribute("aria-expanded"),'
        .'  height: Math.round(body.getBoundingClientRect().height),'
        .' };'
        .' })()',
    );

    // The heading is the control's accessible name, which a chart satisfies by construction: its
    // heading is the canvas's only name too.
    expect($before['name'])->toContain('Tasks completed')
        ->and($before['expanded'])->toBe('true')
        ->and($before['height'])->toBeGreaterThan(0);

    $page->click('[data-slot="chart-collapse-trigger"]');

    $after = static fn (): array => $page->script(
        '(() => {'
        .' const trigger = document.querySelector(\'[data-slot="chart-collapse-trigger"]\');'
        .' const body = document.getElementById(trigger.getAttribute("aria-controls"));'
        .' return { expanded: trigger.getAttribute("aria-expanded"), height: body === null ? 0 : Math.round(body.getBoundingClientRect().height) };'
        .' })()',
    );

    // Folded means the body takes NO space, not that a class changed. Read once the fold is drawn,
    // not after a fixed pause.
    eventually(fn () => expect($after()['expanded'])->toBe('false')
        ->and($after()['height'])->toBe(0));

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});
