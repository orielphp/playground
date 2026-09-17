<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

// ADR-0009 layer 4 for ADR-0059: the dashboard demo. Three things are under
// test here that nothing below this layer can reach: the poll as a REQUEST ON A
// TIMER with its stop conditions (rule 9 — the server renders an identical page
// whether the client polled or not), the chart's data at the accessible
// fallback (a canvas has no assertable content at all), and the composition
// itself, which is a Page holding a Grid and no widget container anywhere.

function seedDashboard(): Project
{
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'status' => 'active',
        'budget' => 120000,
        'is_featured' => true,
        // TODAY, not a few days ago: on the first days of a month `subDays(3)`
        // lands in LAST month, and the chart assertion below counts one project
        // per month. Found red on 2026-09-03 with an unrelated change staged, and
        // attributed to the session-start commit before anything was touched.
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

    // ADR-0059: the anchor is on the value. A card-wide anchor would swallow
    // any action the tile also carried.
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

    // The long description, which is where a canvas's data becomes assertable
    // at all. Two projects were seeded, one this month and one last, so the
    // series is a real reading of the database rather than a fixture echo.
    // Scoped to the FIRST chart: the page renders a second one in the opted-in
    // posture (the 2026-08-11 amendment), and an unscoped query would read both
    // series as one.
    $cells = $page->script(
        "Array.from(document.querySelectorAll('[data-slot=\"chart\"]')[0].querySelectorAll('[data-slot=\"chart-table\"] tbody tr td')).map(function (e) { return e.textContent.trim(); })"
    );

    expect($cells)->toHaveCount(6)
        ->and(array_sum(array_map('intval', $cells)))->toBe(2)
        ->and($cells[5])->toBe('1')
        ->and($cells[4])->toBe('1');
});

// ADR-0059 amendment (2026-08-11): the data table is VISUALLY opt-in. The page
// renders one chart in each posture, so the suppression assertion and its
// positive control sit on the same render rather than in different runs.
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

    // sr-only is a clip, not a display:none, so it occupies no row: the visible
    // geometry is what changed, and geometry is what is asserted (rule 3(c)).
    expect($posture['painted'])->toBeLessThanOrEqual(1);
});

it('opens the opted-in chart\'s data table on demand and leaves it out of the way when closed', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    // The second chart called ->dataTable(), so it renders the ADR-0059
    // disclosure. Closed by default: an affordance, not a second chart.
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

    // Exactly one summary exists on the page, which is itself the amendment:
    // the default chart above contributes none.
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
// The poll: a request on a timer, and its stop conditions (rule 9)
// ---------------------------------------------------------------------------

it('reloads only its own region on the declared interval, and nothing wider', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Open tasks');

    $page->script(recordPartials());

    // A bounded wait, and the doctrine line about sleeps does not apply: that
    // rule is about a transient INSIDE a request, where a sleep races a window.
    // Here the property under test IS a timer, so elapsed time is the input,
    // and the assertion still reads the request rather than any resulting DOM.
    $page->wait(6);

    expect($page->script('window.__orielPartials'))->toBe(['regions.live']);
});

it('makes NO further request once the polling region leaves the page', function () {
    // THE stop condition, and the one a naive implementation leaks: an interval
    // that outlives the component that owns it keeps requesting forever while
    // every DOM assertion in this file stays green.
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Open tasks');

    $page->script(recordPartials());
    $page->wait(6);

    $before = $page->script('window.__orielPartials.length');

    // The positive control: without this the assertion below passes just as
    // happily on a poll that never started.
    expect($before)->toBeGreaterThan(0);

    // Navigate away, which unmounts the region and every widget inside it. The
    // probe survives, because it is patched onto the prototype rather than onto
    // any component.
    $page->click('a[href="/oriel-check"]')->assertSee('Oriel link check');
    $page->script(recordPartials());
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

    $page->wait(12);

    expect($page->script('window.__orielPartials'))->toBe([]);

    // The positive control, without which "nothing happened" passes just as
    // happily on a poll that was never installed: the same page, the same
    // timer, and the only thing that changed is the tab coming back.
    $page->script(<<<'JS'
        Object.defineProperty(document, 'visibilityState', { configurable: true, get: function () { return 'visible'; } });
        document.dispatchEvent(new Event('visibilitychange'));
    JS);

    $page->wait(6);

    expect($page->script('window.__orielPartials'))->toBe(['regions.live']);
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
    $page->wait(7);

    expect($page->script($openTasks))->toBe('4');
});

// ---------------------------------------------------------------------------
// The canvas actually paints (rule 3(c), one level past a layout flag)
// ---------------------------------------------------------------------------

// Both of these pin defects the rule-3 visual pass found on work whose whole
// test suite was already green. A canvas that is present, correctly named,
// axe-clean and sitting beside a data table full of the right numbers can still
// be BLANK, because presence never implied paint: the first draw ran from an
// immediate watcher, before the template ref existed, so it returned early and
// nothing triggered it again.

it('paints the chart canvas rather than leaving it at its default size', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())
        ->assertSee('Projects created');

    // chart.js arrives through a dynamic import, so the first paint is one
    // network round trip after mount.
    $page->wait(2);

    $painted = $page->script(<<<'JS'
        (function () {
            var canvas = document.querySelector('[data-slot="chart-canvas"] canvas');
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
    JS);

    // The CSS box is the declared one; the backing store is that times the
    // device pixel ratio, which is 2 under Playwright. 150 is Chart.js's own
    // default and is what an un-resized canvas reports.
    expect($painted['cssHeight'])->toBe(224)
        ->and($painted['backingHeight'])->not->toBe(150)
        ->and($painted['opaque'])->toBeGreaterThan(0);
});

it('paints the stat sparkline into its own box', function () {
    seedDashboard();

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode());

    $page->wait(2);

    $painted = $page->script(<<<'JS'
        (function () {
            var canvas = document.querySelector('[data-slot="stat-chart"] canvas');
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
    JS);

    expect($painted['cssHeight'])->toBe(40)
        ->and($painted['backingHeight'])->not->toBe(150)
        ->and($painted['opaque'])->toBeGreaterThan(0);
});

it('repaints the chart when the reader flips the theme', function () {
    // The second visual-pass defect: a canvas holds PAINTED LITERALS, since the
    // colour was resolved out of the cascade at draw time and no CSS custom
    // property reaches inside a canvas. So a chart drawn in light mode kept its
    // light-mode colours in dark, and every assertion above stayed green.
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

    $page->wait(2);

    $light = $page->script($sample);

    $page->click('[data-testid="appearance-toggle"]');
    $page->wait(2);

    $dark = $page->script($sample);

    // The property the reader actually described: the painted pixel, not the
    // class on the root element, which was correct the whole time.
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

    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())->resize(390, 844);

    // Rule 3(c): resolved geometry, not the presence of a grid class. A bare
    // columns(3) means three tracks from lg up and ONE below, so a stats row
    // stacks on a phone rather than crushing three cards into 390px.
    $tracks = $page->script(
        "getComputedStyle(document.querySelector('[data-slot=\"stat\"]').closest('.grid')).gridTemplateColumns.split(' ').length"
    );

    expect($tracks)->toBe(1);

    $extent = $page->script('(() => { const d = document.documentElement;'
        .' return { scrollWidth: d.scrollWidth, clientWidth: d.clientWidth }; })()');

    expect($extent['scrollWidth'])->toBe($extent['clientWidth']);

    // The positive control for the track count above: the same grid resolves to
    // three at desktop, so the probe reads a real value rather than always one.
    $page->resize(1280, 900);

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

// ADR-0082: the chart's collapse and its empty state. Both assert GEOMETRY or a
// resolved state rather than presence, per rule 3(c).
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

    // The heading IS the control's accessible name (ADR-0028 L5), which a chart
    // satisfies by construction: its heading is the canvas's only name too.
    expect($before['name'])->toContain('Tasks completed')
        ->and($before['expanded'])->toBe('true')
        ->and($before['height'])->toBeGreaterThan(0);

    $page->click('[data-slot="chart-collapse-trigger"]');

    $after = $page->script(
        '(() => new Promise((r) => setTimeout(() => {'
        .' const trigger = document.querySelector(\'[data-slot="chart-collapse-trigger"]\');'
        .' const body = document.getElementById(trigger.getAttribute("aria-controls"));'
        .' r({ expanded: trigger.getAttribute("aria-expanded"), height: Math.round(body.getBoundingClientRect().height) });'
        .' }, 80)))()',
    );

    // Folded means the body takes NO space, not that a class changed.
    expect($after['expanded'])->toBe('false')
        ->and($after['height'])->toBe(0);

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
