<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

// The dashboard demo. Three things are under test here that nothing below this layer can reach:
// the poll as a request on a timer with its stop conditions (the server renders an identical page
// whether the client polled or not), the chart's data at the accessible fallback (a canvas has no
// assertable content at all), and the composition itself, which is a Page holding a Grid and no
// widget container anywhere.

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

/**
 * Records every Inertia partial-reload header the page sends, so a poll is
 * asserted as the request it is rather than as the DOM it happens to leave
 * behind. Idempotent, because script() may be evaluated more than once and
 * re-wrapping an already-wrapped setter recurses until the stack gives out.
 */
function recordPartials(): string
{
    return <<<'JS'
        window.__orielPartials = [];
        if (!window.__orielHeaderProbe) {
            window.__orielHeaderProbe = XMLHttpRequest.prototype.setRequestHeader;
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                if (String(name).toLowerCase() === 'x-inertia-partial-data') {
                    window.__orielPartials.push(value);
                }
                return window.__orielHeaderProbe.call(this, name, value);
            };
        }
    JS;
}

// ---------------------------------------------------------------------------
// The stats, and the composition
// ---------------------------------------------------------------------------

it('renders the stat values the server computed, in a grid with no container above them', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Dashboard')
        ->assertSee('Projects')
        ->assertSee('Budget committed');

    // The value is the rendered thing, not a label that happens to sit near it.
    $values = $page->script(
        "Array.from(document.querySelectorAll('[data-slot=\"stat-value\"]')).map(function (e) { return e.textContent.trim(); })"
    );

    expect($values)->toContain('2')
        ->and($values)->toContain('3')
        ->and($values)->toContain('$184,500');

    // The composition finding, asserted rather than asserted about: between a
    // tile and its grid there is exactly ONE element, the column-span wrapper
    // every grid child gets, and no widget container of any kind.
    $depth = $page->script(<<<'JS'
        (function () {
            var tile = document.querySelector('[data-slot="stat"]');
            var grid = tile.closest('.grid');
            var steps = 0;

            for (var node = tile.parentElement; node !== grid; node = node.parentElement) {
                steps += 1;
            }

            return { steps: steps, gridSlot: grid.getAttribute('data-slot') };
        })()
    JS);

    expect($depth['steps'])->toBe(1)
        ->and($depth['gridSlot'])->toBeNull();
});

it('links a stat value rather than its card, so nothing nests two controls', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    // The anchor is on the value. A card-wide anchor would swallow any action the tile also
    // carried.
    $shape = $page->script(<<<'JS'
        (function () {
            var value = document.querySelector('[data-slot="stat-value"]');
            var card = value.closest('[data-slot="stat"]');
            return {
                tag: value.tagName,
                href: value.getAttribute('href'),
                cardIsAnchor: card.tagName === 'A' || card.closest('a') !== null,
            };
        })()
    JS);

    expect($shape['tag'])->toBe('A')
        ->and($shape['href'])->toContain('/oriel-projects')
        ->and($shape['cardIsAnchor'])->toBeFalse();
});

it('marks the sparkline canvas decorative, as v5 marks its own', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    expect($page->script("document.querySelector('[data-slot=\"stat-chart\"] canvas').getAttribute('aria-hidden')"))
        ->toBe('true');
});

// ---------------------------------------------------------------------------
// The chart, asserted at its fallback
// ---------------------------------------------------------------------------

it('names the chart canvas and carries the same numbers in a real table', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Projects created');

    // The short description: role plus an accessible name. axe cannot see a
    // bare canvas at all, so this is asserted directly rather than left to the
    // scan; adding the role is also what makes axe's role-img-alt guard the
    // name from here on.
    $canvas = $page->script(<<<'JS'
        (function () {
            var canvas = document.querySelector('[data-slot="chart-canvas"] canvas');
            return { role: canvas.getAttribute('role'), label: canvas.getAttribute('aria-label') };
        })()
    JS);

    expect($canvas['role'])->toBe('img')
        ->and($canvas['label'])->toBe('Projects created. The last six months, by month created.');

    // The long description, which is where a canvas's data becomes assertable at all. Two projects
    // were seeded, one this month and one last, so the series is a real reading of the database
    // rather than a fixture echo. Scoped to the first chart: the page renders a second one in the
    // opted-in posture, and an unscoped query would read both series as one.
    $cells = $page->script(
        "Array.from(document.querySelectorAll('[data-slot=\"chart\"]')[0].querySelectorAll('[data-slot=\"chart-table\"] tbody tr td')).map(function (e) { return e.textContent.trim(); })"
    );

    expect($cells)->toHaveCount(6)
        ->and(array_sum(array_map('intval', $cells)))->toBe(2)
        ->and($cells[5])->toBe('1')
        ->and($cells[4])->toBe('1');
});

// The data table is visually opt-in. The page renders one chart in each posture, so the
// suppression assertion and its positive control sit on the same render rather than in different
// runs.
it('leaves the default chart with no visible disclosure while keeping its numbers in the document', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    $posture = $page->script(<<<'JS'
        (function () {
            var chart = document.querySelectorAll('[data-slot="chart"]')[0];
            var table = chart.querySelector('[data-slot="chart-table"]');

            return {
                summaries: chart.querySelectorAll('summary').length,
                details: chart.querySelectorAll('details').length,
                tagName: table === null ? null : table.tagName,
                screenReaderOnly: table === null ? null : table.classList.contains('sr-only'),
                painted: table === null ? null : Math.round(table.getBoundingClientRect().height),
                cells: Array.from(chart.querySelectorAll('[data-slot="chart-table"] tbody tr td')).map(function (e) {
                    return e.textContent.trim();
                }),
            };
        })()
    JS);

    // The suppressed half: no disclosure control anywhere on this chart.
    expect($posture['summaries'])->toBe(0)
        ->and($posture['details'])->toBe(0);

    // The positive control, in three parts, because "absent" and "present but
    // screen-reader-only" are indistinguishable to a presence assertion. The
    // table is in the DOM, it is the sr-only wrapper rather than a details, and
    // it still carries every number the canvas plots.
    expect($posture['tagName'])->toBe('DIV')
        ->and($posture['screenReaderOnly'])->toBeTrue()
        ->and($posture['cells'])->toHaveCount(6)
        ->and(array_sum(array_map('intval', $posture['cells'])))->toBe(2);

    // sr-only is a clip, not a display:none, so it occupies no row: the visible geometry is what
    // changed, and geometry is what is asserted.
    expect($posture['painted'])->toBeLessThanOrEqual(1);
});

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

// ---------------------------------------------------------------------------
// The poll: a request on a timer, and its stop conditions
// ---------------------------------------------------------------------------

it('reloads only its own region on the declared interval, and nothing wider', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Open tasks');

    $page->script(recordPartials());

    // The property under test IS a timer, so the wait reaches past the 5s interval, and it still
    // ends on the request rather than on any resulting DOM or elapsed time.
    eventually(fn () => expect($page->script('window.__orielPartials'))->toBe(['regions.live']), 10_000);
});

it('makes NO further request once the polling region leaves the page', function () {
    // THE stop condition, and the one a naive implementation leaks: an interval
    // that outlives the component that owns it keeps requesting forever while
    // every DOM assertion in this file stays green.
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Open tasks');

    $page->script(recordPartials());

    // The positive control: without this the assertion below passes just as
    // happily on a poll that never started.
    eventually(fn () => expect($page->script('window.__orielPartials.length'))->toBeGreaterThan(0), 10_000);

    // Navigate away, which unmounts the region and every widget inside it. The
    // probe survives, because it is patched onto the prototype rather than onto
    // any component.
    $page->click('a[href="/oriel-check"]')->assertSee('Oriel link check');
    $page->script(recordPartials());

    // A bounded wait, kept on purpose: what is asserted is that NO tick comes, so two whole 5s
    // intervals of silence are the behaviour itself, and no later signal could stand in for them.
    $page->wait(12);

    expect($page->script('window.__orielPartials'))->toBe([]);
});

it('stops polling while the tab is hidden, where Livewire only throttles', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Open tasks');

    $page->script(recordPartials());

    // Hide the tab before the first tick can land.
    $page->script(<<<'JS'
        Object.defineProperty(document, 'visibilityState', { configurable: true, get: function () { return 'hidden'; } });
        document.dispatchEvent(new Event('visibilitychange'));
    JS);

    // Bounded for the same reason as above: the silence across two intervals is the behaviour.
    $page->wait(12);

    expect($page->script('window.__orielPartials'))->toBe([]);

    // The positive control, without which "nothing happened" passes just as
    // happily on a poll that was never installed: the same page, the same
    // timer, and the only thing that changed is the tab coming back.
    $page->script(<<<'JS'
        Object.defineProperty(document, 'visibilityState', { configurable: true, get: function () { return 'visible'; } });
        document.dispatchEvent(new Event('visibilitychange'));
    JS);

    eventually(fn () => expect($page->script('window.__orielPartials'))->toBe(['regions.live']), 10_000);
});

it('recounts the polled stat against the database rather than replaying the first render', function () {
    $project = seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Open tasks');

    // Two open tasks were seeded; the polled tile says so.
    $openTasks = "Array.from(document.querySelectorAll('[data-slot=\"stat\"]')).filter(function (e) { return e.textContent.indexOf('Open tasks') !== -1; })[0].querySelector('[data-slot=\"stat-value\"]').textContent.trim()";

    expect($page->script($openTasks))->toBe('2');

    Task::factory()->count(2)->create(['project_id' => $project->id, 'done' => false]);

    // Nothing navigates. The next tick reads the database again, which is the
    // only reason a poll is worth anything: a client that replayed its first
    // render would still say two.
    eventually(fn () => expect($page->script($openTasks))->toBe('4'), 10_000);
});

// ---------------------------------------------------------------------------
// The canvas actually paints (one level past a layout flag)
// ---------------------------------------------------------------------------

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

    $page->click('[data-testid="appearance-toggle"]');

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

// ---------------------------------------------------------------------------
// Accessibility and geometry
// ---------------------------------------------------------------------------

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

// The chart's collapse and its empty state. Both assert geometry or a resolved state rather than
// presence.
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

it('draws a chart with nothing to plot as an empty state rather than a blank canvas', function () {
    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    $empty = $page->script(
        '(() => {'
        .' const cards = [...document.querySelectorAll(\'[data-slot="chart"]\')];'
        .' const card = cards.find((c) => c.textContent.includes("Invoices raised"));'
        .' const other = cards.find((c) => c.textContent.includes("Projects created"));'
        .' return {'
        .'  state: !!card.querySelector(\'[data-slot="chart-empty-state"]\'),'
        .'  icon: !!card.querySelector(\'[data-slot="chart-empty-icon"]\'),'
        .'  canvas: !!card.querySelector("canvas"),'
        .'  heading: card.querySelector(\'[data-slot="chart-empty-state"] p\').textContent.trim(),'
        .'  otherCanvas: !!other.querySelector("canvas"),'
        .'  otherState: !!other.querySelector(\'[data-slot="chart-empty-state"]\'),'
        .' };'
        .' })()',
    );

    expect($empty['state'])->toBeTrue()
        ->and($empty['icon'])->toBeTrue()
        ->and($empty['heading'])->toBe('No invoices yet')
        // The canvas is skipped ENTIRELY rather than drawn blank: a blank canvas
        // with an accessible name announces a chart that is not there.
        ->and($empty['canvas'])->toBeFalse()
        // POSITIVE CONTROL: a sibling chart with points draws its canvas and no
        // empty state, so this is the data rather than a dashboard that renders
        // no charts at all.
        ->and($empty['otherCanvas'])->toBeTrue()
        ->and($empty['otherState'])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});
