<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

/**
 * ADR-0058 layer 4: record grouping end to end.
 *
 * The projects table declares two groups and NO defaultGroup(), so it opens
 * ungrouped and grouping is something the reader turns on. That is deliberate:
 * every assertion below that grouping is absent has the reader turning it on
 * beside it, which is the positive control the doctrine asks for.
 */
function groupingSeedProjects(): void
{
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $grace = User::factory()->create(['name' => 'Grace Hopper']);

    // Interleaved on purpose: contiguity in the rendered table can only come
    // from the group clause reaching the database, never from insertion order.
    // Budgets fixed, so a per-group total (ADR-0097 D3) is a known number.
    Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active', 'owner_id' => $ada->id, 'budget' => 1000]);
    Project::factory()->create(['name' => 'Renderer audit', 'status' => 'planned', 'owner_id' => $grace->id, 'budget' => 500]);
    Project::factory()->create(['name' => 'Fixture sweep', 'status' => 'active', 'owner_id' => $grace->id, 'budget' => 2000]);
    Project::factory()->create(['name' => 'Docs pass', 'status' => 'planned', 'owner_id' => null, 'budget' => 1500]);
    Project::factory()->create(['name' => 'Protocol notes', 'status' => 'active', 'owner_id' => $ada->id, 'budget' => 3000]);
}

function groupingSeedTasks(): Project
{
    $project = Project::factory()->create(['name' => 'Grouped tasks']);

    Task::factory()->create(['project_id' => $project->id, 'title' => 'Alpha', 'done' => true, 'position' => 1]);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Beta', 'done' => false, 'position' => 2]);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Gamma', 'done' => true, 'position' => 3]);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Delta', 'done' => false, 'position' => 4]);

    return $project;
}

/** Requests this page made whose URL carries the fragment, counted off the resource timing. */
function groupingRequestsCarrying(string $fragment): string
{
    $needle = json_encode($fragment);

    return <<<JS
    (function () {
        return window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
        }).length;
    })()
    JS;
}

/** Every fetch/xhr this page has made, regardless of URL. */
const GROUPING_ALL_REQUESTS = <<<'JS'
(function () {
    return window.performance.getEntriesByType('resource').filter(function (e) {
        return e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest';
    }).length;
})()
JS;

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

/** The rendered group header titles, in document order. */
const GROUPING_TITLES = <<<'JS'
(function () {
    return Array.from(document.querySelectorAll('[data-slot="table-group-heading"]')).map(function (h) {
        return h.textContent.trim();
    });
})()
JS;

// ---------------------------------------------------------------------------
// The selector, and the query-string state it writes (rule 9)
// ---------------------------------------------------------------------------

it('opens ungrouped, and grouping appears only once the reader asks for it', function () {
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    // The control is there; nothing is grouped.
    $page->assertVisible('[data-slot="table-group-control"]')
        ->assertMissing('[data-slot="table-group-header"]');

    // The direction select is absent until a group is chosen, which is v5's own
    // x-show="group": a direction with nothing to order cannot do anything.
    expect($page->script('document.querySelectorAll(\'[data-slot="table-group-direction"]\').length'))->toBe(0);

    // The positive control. Without it, "no header rendered" would pass just as
    // happily on a table whose grouping is broken.
    $grouped = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    expect($grouped->script(GROUPING_TITLES))->toBe(['Status: active', 'Status: planned'])
        ->and($grouped->script('document.querySelectorAll(\'[data-slot="table-group-direction"]\').length'))->toBe(1);

    $grouped->assertNoJavaScriptErrors();
});

it('writes the group parameter in the dialect sort already speaks, and resets to page 1', function () {
    // Rule 9: the behaviour is something the CLIENT does, so the assertion is on
    // the request and the URL it wrote, not only on the DOM the server returned.
    //
    // The page reset is a DIVERGENCE worth pinning. v5 declares
    // updatedTableGroupColumn() while its property is $tableGrouping, so the
    // Livewire hook never fires and a reader who regroups keeps whatever page
    // number they were on while every row beneath them changes.
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?sort=-name&page=2&per_page=5')->inLightMode());

    // A reka Select is a trigger plus a portalled listbox, never a native
    // <select>, so the reader's move is two clicks. Asserted through
    // assertQueryStringHas rather than a script read of location.search, which
    // races the Inertia visit and reports the pre-navigation URL.
    $page->click('[data-slot="table-group-key"]')
        ->click('[role="option"] >> text="Status"')
        ->assertQueryStringHas('group', 'status')
        // The page went back to 1, and the reader's sort and page size survived
        // untouched: grouping composes with the rest of the table state rather
        // than replacing it.
        ->assertQueryStringHas('page', '1')
        ->assertQueryStringHas('sort', '-name')
        ->assertQueryStringHas('per_page', '5');

    expect($page->script(groupingRequestsCarrying('group=status')))->toBeGreaterThan(0);

    $page->assertNoJavaScriptErrors();
});

it('writes the leading minus for a descending group, and reorders the groups by it', function () {
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());
    expect($page->script(GROUPING_TITLES))->toBe(['Status: active', 'Status: planned']);

    $page->click('[data-slot="table-group-direction"]')
        ->click('[role="option"] >> text="Descending"')
        ->assertQueryStringHas('group', '-status')
        ->assertNoJavaScriptErrors();

    expect($page->script(GROUPING_TITLES))->toBe(['Status: planned', 'Status: active']);
});

it('groups through a RELATION path, which the roadmap filed as the unreachable branch', function () {
    // The D3 verdict, observable: owner.name compiles to the correlated subquery
    // ADR-0055 D1 already built, so the groups come back ordered by the related
    // value with the ownerless project in its own group.
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=owner.name')->inLightMode());

    // titlePrefixedWithLabel(false) on this group, so no "Owner: " prefix, and
    // the blank group gets the readable title rather than an empty string.
    expect($page->script(GROUPING_TITLES))->toBe(['None', 'Ada Lovelace', 'Grace Hopper']);

    // The description rides only the descriptor whose closure returned one.
    $page->assertSee('Projects nobody owns yet');
    expect($page->script('document.querySelectorAll(\'[data-slot="table-group-description"]\').length'))->toBe(1);

    $page->assertNoJavaScriptErrors();
});

it('says so when a run carries over from the previous page', function () {
    // The D2 verdict, rendered. A group splits at the page boundary exactly as
    // v5's does, and the run that carries over is MARKED, where v5 re-emits an
    // identical header and leaves a continued group indistinguishable from one
    // that starts there.
    //
    // Twelve active projects against a ten-row page, so the split is forced
    // rather than hoped for.
    for ($i = 1; $i <= 12; $i++) {
        Project::factory()->create(['name' => sprintf('Active %02d', $i), 'status' => 'active']);
    }

    Project::factory()->create(['name' => 'Planned one', 'status' => 'planned']);

    // Page 1 ends mid-group, and its own single header is NOT marked: this is
    // the positive control for the assertion below.
    $first = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    expect($first->script(GROUPING_TITLES))->toBe(['Status: active'])
        ->and($first->script('document.querySelectorAll(\'[data-oriel-group-continued]\').length'))->toBe(0);

    // Page 2 opens inside that same group, so its first header says so and the
    // one after it, a genuinely new group, does not.
    $second = withoutMotion(visit('/oriel-projects?group=status&page=2')->inLightMode());

    expect($second->script(GROUPING_TITLES))->toBe(['Status: active (continued)', 'Status: planned'])
        ->and($second->script('document.querySelectorAll(\'[data-oriel-group-continued]\').length'))->toBe(1);

    $second->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------------------
// The fold (rule 9: it is client state, so it must fire NOTHING)
// ---------------------------------------------------------------------------

it('folds a group with no request at all, and says so through aria-expanded', function () {
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    $before = $page->script(GROUPING_ALL_REQUESTS);

    $rowsBefore = $page->script('document.querySelectorAll(\'[data-slot="table-body"] tr\').length');

    $page->assertAttribute('[data-slot="table-group-toggle"] >> nth=0', 'aria-expanded', 'true')
        ->click('[data-slot="table-group-toggle"] >> nth=0');

    $page->assertAttribute('[data-slot="table-group-toggle"] >> nth=0', 'aria-expanded', 'false');

    $rowsAfter = $page->script('document.querySelectorAll(\'[data-slot="table-body"] tr\').length');

    // The three active rows left the DOM; the two headers and the planned rows
    // stayed, so the fold is per group rather than global.
    expect($rowsAfter)->toBe($rowsBefore - 3);

    // D5's whole point: the fold is client state, so it costs nothing. A
    // request here would mean the state had leaked to the server.
    expect($page->script(GROUPING_ALL_REQUESTS))->toBe($before);
    expect($page->script('window.location.search'))->not->toContain('collapse');

    $page->assertNoJavaScriptErrors();
});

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

// ---------------------------------------------------------------------------
// The interplay matrix
// ---------------------------------------------------------------------------

it('sorts WITHIN a group rather than across the table', function () {
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status&sort=name')->inLightMode());

    // The groups still lead, and the names run ascending inside each one rather
    // than across the whole table.
    expect($page->script(GROUPING_TITLES))->toBe(['Status: active', 'Status: planned']);

    $names = $page->script(<<<'JS'
    (function () {
        return Array.from(document.querySelectorAll('[data-slot="table-body"] tr'))
            // Record rows only: the group headers and, since ADR-0097 D3, the
            // per-group summary rows share the body.
            .filter(function (tr) { return tr.getAttribute('data-slot') === 'table-row'; })
            .map(function (tr) { return tr.querySelector('td:nth-child(2)').textContent.trim(); });
    })()
    JS);

    expect($names)->toBe(['Fixture sweep', 'Protocol notes', 'Wire protocol v2', 'Docs pass', 'Renderer audit']);

    $page->assertNoJavaScriptErrors();
});

it('selects its whole group across every page from the group checkbox, as v5 does', function () {
    // ADR-0098 D3, BREAKING against ADR-0058's page-scoped checkbox: the heading's
    // checkbox covers the WHOLE group, v5's default. Twelve active projects
    // against a ten-row page, so two of the group sit on page 2.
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

    expect($page->script('document.querySelectorAll(\'[data-slot="table-select-row"][data-state="checked"]\').length'))->toBe(2);

    // Rule 9: the request carries every key of the group, and the server counts
    // twelve from it.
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

// ADR-0097 D3: v5's per-group summary row, drawn in the BODY after each run's
// last record, beside the table's own footer. Where it paints is the claim, so
// the row order, its cell's column and its total are measured, in both modes.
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

it('keeps a folded group\'s summary row in view', function () {
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    $page->click('[data-slot="table-group-toggle"] >> nth=0');

    expect($page->script('(() => [...document.querySelectorAll(\'[data-slot="table-body"] > tr\')].map((row) => row.getAttribute("data-slot")).join(","))()'))
        ->toBe('table-group-header,table-group-summary,table-group-header,table-row,table-row,table-group-summary');
});

it('stands grouping down while reordering, and gives it back afterwards', function () {
    // The legality cell, on the one table that can do both. Declaring the pair is
    // LEGAL and they take turns, which is v5's own rule
    // (Concerns\CanGroupRecords::getTableGrouping() returns null while
    // reordering, and $areGroupingSettingsVisible carries a (! $isReordering)
    // term). Refusing the pair at construction would forbid a table v5 supports.
    $project = groupingSeedTasks();

    // ON: grouped, headers rendered, and the closure-derived titles readable.
    $grouped = withoutMotion(visit("/oriel-projects/{$project->id}/edit?tasks[group]=done")->inLightMode());

    expect($grouped->script(GROUPING_TITLES))->toBe(['Outstanding', 'Completed']);

    // The parameter namespaced under the relation manager's own identity, with
    // no plumbing asked for (ADR-0037 T1).
    expect($grouped->script('window.location.search'))->toContain('tasks');

    // REORDERING: the same URL plus the mode. Grouping is stood down on the
    // server AND its control is gone from the toolbar.
    $reordering = withoutMotion(
        visit("/oriel-projects/{$project->id}/edit?tasks[group]=done&tasks[reordering]=1")->inLightMode(),
    );

    expect($reordering->script('document.querySelectorAll(\'[data-slot="table-group-header"]\').length'))->toBe(0)
        ->and($reordering->script('document.querySelectorAll(\'[data-slot="table-group-control"]\').length'))->toBe(0)
        // ...while the handle IS there, so this is grouping standing down rather
        // than a table that failed to render.
        ->and($reordering->script('document.querySelectorAll(\'[data-slot="table-reorder-handle"]\').length'))->toBeGreaterThan(0);

    $reordering->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------------------
// Accessibility, in every grouped state and both modes
// ---------------------------------------------------------------------------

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

it('gives a screen reader the grouping as headings, not only as painted bands', function () {
    // The requirement that grouping reaches more than sighted readers. A heading
    // element one level below the table's own h3 is what makes the groups
    // navigable rather than merely visible, and it is what v5 does too.
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    $tags = $page->script(<<<'JS'
    (function () {
        return Array.from(document.querySelectorAll('[data-slot="table-group-heading"]')).map(function (h) {
            return h.tagName;
        });
    })()
    JS);

    expect($tags)->toBe(['H4', 'H4']);

    // Each fold control names its own group, because a page of toggles that all
    // announce "Toggle" is unusable.
    $labels = $page->script(<<<'JS'
    (function () {
        return Array.from(document.querySelectorAll('[data-slot="table-group-toggle"]')).map(function (b) {
            return b.getAttribute('aria-label');
        });
    })()
    JS);

    expect($labels)->toBe(['Toggle Status: active', 'Toggle Status: planned']);
});
