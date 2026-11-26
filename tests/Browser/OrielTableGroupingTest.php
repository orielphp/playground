<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;

/**
 * Record grouping end to end.
 *
 * The projects table declares two groups and no defaultGroup(), so it opens ungrouped and grouping
 * is something the reader turns on. That is deliberate: every assertion below that grouping is
 * absent has the reader turning it on beside it, which is the positive control.
 */
function groupingSeedProjects(): void
{
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $grace = User::factory()->create(['name' => 'Grace Hopper']);

    // Interleaved on purpose: contiguity in the rendered table can only come from the group clause
    // reaching the database, never from insertion order. Budgets fixed, so a per-group total is a
    // known number.
    Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active', 'owner_id' => $ada->id, 'budget' => 1000]);
    Project::factory()->create(['name' => 'Renderer audit', 'status' => 'planned', 'owner_id' => $grace->id, 'budget' => 500]);
    Project::factory()->create(['name' => 'Fixture sweep', 'status' => 'active', 'owner_id' => $grace->id, 'budget' => 2000]);
    Project::factory()->create(['name' => 'Docs pass', 'status' => 'planned', 'owner_id' => null, 'budget' => 1500]);
    Project::factory()->create(['name' => 'Protocol notes', 'status' => 'active', 'owner_id' => $ada->id, 'budget' => 3000]);
}

/**
 * Records every XHR body, which is the transport Inertia's bulk post rides.
 * Prefixed per file for the suite-wide const namespace, and idempotent across
 * Inertia visits.
 */
const GROUPING_RECORD_BODIES_JS = <<<'JS'
    window.__orielGroupingBodies = [];

    if (!window.__orielGroupingSendProbe) {
        window.__orielGroupingSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielGroupingBodies.push(body);
            }
            return window.__orielGroupingSendProbe.call(this, body);
        };
    }
JS;

it('measures the fold affordance against the 24 by 24 axe never checks', function () {
    // Axe does not test target size at any level, so it is measured rather than
    // scanned. SC 2.5.8 asks for 24 by 24 CSS pixels.
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    $box = $page->script(<<<'JS'
    (function () {
        var b = document.querySelector('[data-slot="table-group-toggle"]').getBoundingClientRect();

        return [Math.round(b.width), Math.round(b.height)];
    })()
    JS);

    expect($box[0])->toBeGreaterThanOrEqual(24)
        ->and($box[1])->toBeGreaterThanOrEqual(24);
});

it('selects its whole group across every page from the group checkbox, as v5 does', function () {
    // The heading's checkbox covers the whole group, v5's default. Twelve active projects against
    // a ten-row page, so two of the group sit on page 2.
    for ($i = 1; $i <= 12; $i++) {
        Project::factory()->create(['name' => sprintf('Active %02d', $i), 'status' => 'active']);
    }

    Project::factory()->create(['name' => 'Planned one', 'status' => 'planned']);

    $page = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());
    $page->script(GROUPING_RECORD_BODIES_JS);

    $page->click('[data-slot="table-group-select"] >> nth=0');

    // All twelve are selected though ten are on screen, and every one of the ten
    // reads ticked.
    $page->assertSeeIn('[data-slot="table-selection-count"]', '12 selected');

    expect($page->script('document.querySelectorAll(\'[data-slot="table-select-row"][data-state="checked"]\').length'))->toBe(10);

    // Page 2 opens on the group's last two, already selected: the keys crossed
    // the page because the server sent them, not because the reader visited.
    $page->click('[data-slot="pagination-next"]')
        ->assertQueryStringHas('page', '2');

    eventually(fn () => expect($page->script('document.querySelectorAll(\'[data-slot="table-select-row"][data-state="checked"]\').length'))->toBe(2));

    // The request carries every key of the group, and the server counts twelve from it.
    $page->click('Archive selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertSee('12 projects archived from toolbar');

    $bodies = array_map(static fn (string $body): mixed => json_decode($body, true), $page->script('window.__orielGroupingBodies'));
    $posted = array_values(array_filter($bodies, static fn (mixed $body): bool => is_array($body) && ($body['mode'] ?? null) === 'explicit'));

    expect($posted)->toHaveCount(1)
        ->and($posted[0]['records'])->toHaveCount(12)
        ->and(array_map('intval', $posted[0]['records']))->toEqualCanonicalizing(Project::query()->where('status', 'active')->pluck('id')->all());

    $page->assertNoJavaScriptErrors();
});

// v5's per-group summary row, drawn in the body after each run's last record, beside the table's
// own footer. Where it paints is the claim, so the row order, its cell's column and its total are
// measured, in both modes.
it('draws each group its own summary row, after its run and under its column', function () {
    groupingSeedProjects();

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = withoutMotion(visit('/oriel-projects?group=status')->{$mode}()->resize(1400, 900));

        $layout = $page->script(<<<'JS'
        (() => {
            const body = document.querySelector('[data-slot="table-body"]');
            const slots = [...body.querySelectorAll(':scope > tr')].map((row) => row.getAttribute('data-slot'));
            const summaries = [...body.querySelectorAll('[data-slot="table-group-summary"]')];
            const header = document.querySelector('thead [data-oriel-col-key="budget"]').getBoundingClientRect();
            const cell = summaries[0].querySelector('[data-oriel-summary-key="budget"]').getBoundingClientRect();

            return {
                slots,
                keys: summaries.map((row) => row.getAttribute('data-oriel-group-summary')),
                headings: summaries.map((row) => row.querySelector('[data-oriel-summary-heading]').textContent.trim()),
                totals: summaries.map((row) => row.querySelector('[data-oriel-summary-key="budget"]').textContent.replace(/\s+/g, ' ').trim()),
                leftOffset: Math.round(cell.left - header.left),
                widthOffset: Math.round(cell.width - header.width),
                footerRows: document.querySelectorAll('tfoot tr').length,
            };
        })()
        JS);

        expect($layout['slots'])->toBe([
            'table-group-header', 'table-row', 'table-row', 'table-row', 'table-group-summary',
            'table-group-header', 'table-row', 'table-row', 'table-group-summary',
        ])
            ->and($layout['keys'])->toBe(['active', 'planned'])
            ->and($layout['headings'])->toBe(['Status: active summary', 'Status: planned summary'])
            ->and($layout['totals'][0])->toContain('$6,000.00')->toContain('$2,000.00')
            ->and($layout['totals'][1])->toContain('$2,000.00')->toContain('$1,000.00')
            // Under its own column, to the pixel.
            ->and(abs($layout['leftOffset']))->toBeLessThanOrEqual(1)
            ->and(abs($layout['widthOffset']))->toBeLessThanOrEqual(1)
            // The table's own footer is still there beside them.
            ->and($layout['footerRows'])->toBeGreaterThan(0);

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    }
});

it('holds a split group\'s total for the page where the group ends', function () {
    $owner = User::factory()->create(['name' => 'Ada Lovelace']);

    // Eleven active rows at 100 each and two planned at 50, ten to a page: the
    // active group runs off page 1 and ends on page 2.
    foreach (range(1, 11) as $n) {
        Project::factory()->create(['name' => sprintf('Active %02d', $n), 'status' => 'active', 'owner_id' => $owner->id, 'budget' => 100]);
    }

    Project::factory()->count(2)->create(['status' => 'planned', 'owner_id' => $owner->id, 'budget' => 50]);

    $count = '(() => document.querySelectorAll(\'[data-slot="table-group-summary"]\').length)()';
    $first = withoutMotion(visit('/oriel-projects?group=status&page=1')->inLightMode());

    // Page 1: the active group continues, so it shows no total yet.
    expect($first->script($count))->toBe(0);

    $second = withoutMotion(visit('/oriel-projects?group=status&page=2')->inLightMode());

    // Page 2: the active total is ALL ELEVEN rows ($1,100.00), not the one row
    // this page holds ($100.00), which is what makes it the server's number.
    expect($second->script('(() => document.querySelector(\'[data-oriel-group-summary="active"] [data-oriel-summary-key="budget"]\').textContent)()'))
        ->toContain('$1,100.00')
        ->and($second->script($count))->toBe(2);

    $second->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('passes axe grouped, folded, and mixed, in light', function () {
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    // Grouped and fully expanded.
    $page->assertNoAccessibilityIssues();

    // Mixed: one folded, one open, which is the state neither of the other two
    // scans covers.
    $page->click('[data-slot="table-group-toggle"] >> nth=0')
        ->assertNoAccessibilityIssues();

    // Fully folded.
    $page->click('[data-slot="table-group-toggle"] >> nth=1')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes axe grouped, folded, and mixed, in dark', function () {
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status')->inDarkMode());

    $page->assertNoAccessibilityIssues();

    $page->click('[data-slot="table-group-toggle"] >> nth=0')
        ->assertNoAccessibilityIssues();

    $page->click('[data-slot="table-group-toggle"] >> nth=1')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
