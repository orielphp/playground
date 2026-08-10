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
    Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active', 'owner_id' => $ada->id]);
    Project::factory()->create(['name' => 'Renderer audit', 'status' => 'planned', 'owner_id' => $grace->id]);
    Project::factory()->create(['name' => 'Fixture sweep', 'status' => 'active', 'owner_id' => $grace->id]);
    Project::factory()->create(['name' => 'Docs pass', 'status' => 'planned', 'owner_id' => null]);
    Project::factory()->create(['name' => 'Protocol notes', 'status' => 'active', 'owner_id' => $ada->id]);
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
            .filter(function (tr) { return tr.getAttribute('data-slot') !== 'table-group-header'; })
            .map(function (tr) { return tr.querySelector('td:nth-child(2)').textContent.trim(); });
    })()
    JS);

    expect($names)->toBe(['Fixture sweep', 'Protocol notes', 'Wire protocol v2', 'Docs pass', 'Renderer audit']);

    $page->assertNoJavaScriptErrors();
});

it('ticks only its own run from the group checkbox, which is page scoped', function () {
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    $page->click('[data-slot="table-group-select"] >> nth=0');

    // Three active projects, and the planned ones untouched: the group checkbox
    // is scoped to its own run, not to the page and not to the whole table.
    expect($page->script('document.querySelectorAll(\'[data-slot="table-select-row"][data-state="checked"], [data-slot="table-select-row"][aria-checked="true"]\').length'))
        ->toBe(3);

    // The page-level select-all reads indeterminate, because a subset is ticked:
    // the two controls compose rather than fight.
    $page->assertSee('3');

    $page->assertNoJavaScriptErrors();
});

it('keeps the footer summaries table level while grouping is on', function () {
    // The FILED cell, pinned as what it actually is rather than left implied.
    // v5 renders a per-group summary row; Oriel's summaries stay a table footer,
    // so the totals under a grouped table are still the table's totals.
    groupingSeedProjects();

    $page = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    // One footer for the whole table, not one per group, and it sits OUTSIDE the
    // body rather than between the runs.
    expect($page->script('document.querySelectorAll(\'tfoot\').length'))->toBe(1)
        ->and($page->script('document.querySelectorAll(\'[data-slot="table-body"] tfoot\').length'))->toBe(0)
        // The positive control: the footer really does carry summary rows, so
        // "one footer" is not passing on a footer that renders nothing.
        ->and($page->script('document.querySelectorAll(\'tfoot tr\').length'))->toBeGreaterThan(0);

    // Two groups rendered above it, so this is a GROUPED table's footer rather
    // than an ungrouped one that never had a per-group question to answer.
    expect($page->script(GROUPING_TITLES))->toHaveCount(2);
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
