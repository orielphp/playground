<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

// ADR-0009 layer 4 for the three table completions: the header region
// (ADR-0044 H1), the selection reconciliation (ADR-0026 D4), and the
// repeatable's table presentation (ADR-0036 amendment 2026-07-29).
//
// The reconciliation pins are the reason this file exists. Rule 11 makes the
// PAINTED count the property under test, because the defect was reported as a
// banner that kept counting rows the reader could no longer see, and rule 9
// makes the follow-up action the proof that the surviving set is real: the
// phantom's failure mode was precisely a SECOND bulk action posting keys the
// server had to throw away.

const COMPLETIONS_SELECT_PAGE = '[data-slot="table-select-page"]';

// The project EDIT page carries three selectable tables since ADR-0047, so the
// one test that visits it scopes its selection selectors to the Tasks card. The
// bare constant above stays, because every other test here is on /oriel-users,
// which has exactly one table.
const COMPLETIONS_TASKS_CARD = '[data-slot="card"]:has-text("Tasks")';

const COMPLETIONS_TASKS_SELECT_PAGE = COMPLETIONS_TASKS_CARD.' >> [data-slot="table-select-page"]';

const COMPLETIONS_SELECTION_COUNT = '[data-slot="table-selection-count"]';

const COMPLETIONS_SELECTION_BANNER = '[data-slot="table-selection"]';

const COMPLETIONS_HEADER = '[data-slot="table-header-region"]';

/** A project with more tasks than the relation table's perPage of 5. */
function completionsProjectWithTasks(int $count = 8): Project
{
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'checklist' => [
            'meta' => ['Owner' => 'Ada', 'Stage' => 'Build'],
            'items' => [
                ['label' => 'Draft the brief', 'state' => 'Done'],
                ['label' => 'Review with the team', 'state' => 'In progress'],
                ['label' => 'Ship it', 'state' => 'Todo'],
            ],
        ],
    ]);

    foreach (range(1, $count) as $index) {
        Task::factory()->create([
            'project_id' => $project->id,
            'title' => sprintf('Task %02d', $index),
            'done' => false,
            'due_date' => null,
        ]);
    }

    return $project;
}

/** Three members and the workspace owner the table refuses to select. */
function completionsSeedUsers(): void
{
    User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com', 'role' => 'admin']);
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'member']);
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'member']);
    User::factory()->create(['name' => 'Alan Turing', 'email' => 'alan@example.com', 'role' => 'member']);
}

// THE HEADER REGION.

it('draws the header region above the table, and its actions fire', function () {
    completionsSeedUsers();

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    $page->assertSeeIn(COMPLETIONS_HEADER, 'Workspace members')
        ->assertSeeIn(COMPLETIONS_HEADER, 'Everyone who can sign in, with their role and status.');

    // Rule 3(c): the claim is PLACEMENT, so the assertion is painted geometry.
    // A region that renders below the table would satisfy every presence check
    // above and be the wrong feature.
    $geometry = $page->script(<<<'JS'
        (() => {
        const header = document.querySelector('[data-slot="table-header-region"]').getBoundingClientRect();
        const table = document.querySelector('[data-slot="table"]').getBoundingClientRect();
        const toolbar = document.querySelector('[data-slot="table-toolbar-actions"]').getBoundingClientRect();

        return { header: header.bottom, toolbar: toolbar.top, table: table.top };
        })()
    JS);

    expect($geometry['header'])->toBeLessThanOrEqual($geometry['toolbar'])
        ->and($geometry['toolbar'])->toBeLessThan($geometry['table']);

    // A header action is a real action: it opens its modal like any other.
    $page->click(COMPLETIONS_HEADER.' >> text="Invite member"')
        ->assertSee('Invite a member')
        ->assertSee('Send invite')
        ->click('[data-slot="dialog-close"]');

    // And the group opens its menu rather than navigating.
    $page->click(COMPLETIONS_HEADER.' >> text="Workspace"')
        ->assertSee('Export CSV')
        ->assertSee('Billing');

    $page->assertNoJavaScriptErrors();
});

it('floats the header actions beside the heading when wide, and stacks them under it when narrow', function () {
    // Rule 3(c): headerActionsPosition changes LAYOUT, so the assertion is
    // painted geometry rather than the wire value. Adaptive is the default and
    // the only position the playground demos; its whole meaning is the
    // difference between these two widths, and a presence check cannot see it.
    completionsSeedUsers();

    $wide = withoutMotion(visit('/oriel-users')->inLightMode());

    $wideGeometry = $wide->script(<<<'JS'
        (() => {
        const heading = document.querySelector('[data-slot="table-heading"]').getBoundingClientRect();
        const actions = document.querySelector('[data-slot="table-header-actions"]').getBoundingClientRect();

        return { headingLeft: heading.left, actionsLeft: actions.left, actionsTop: actions.top, headingBottom: heading.bottom };
        })()
    JS);

    // Beside: the actions start to the RIGHT of the heading and share its line,
    // so their top edge is above the heading's bottom edge.
    expect($wideGeometry['actionsLeft'])->toBeGreaterThan($wideGeometry['headingLeft'])
        ->and($wideGeometry['actionsTop'])->toBeLessThan($wideGeometry['headingBottom']);

    $narrow = withoutMotion(visit('/oriel-users')->inLightMode()->on()->mobile());

    $narrowGeometry = $narrow->script(<<<'JS'
        (() => {
        const heading = document.querySelector('[data-slot="table-heading"]').getBoundingClientRect();
        const actions = document.querySelector('[data-slot="table-header-actions"]').getBoundingClientRect();

        return { headingLeft: heading.left, actionsLeft: actions.left, actionsTop: actions.top, headingBottom: heading.bottom };
        })()
    JS);

    // Under: same left edge, and strictly below.
    expect(abs($narrowGeometry['actionsLeft'] - $narrowGeometry['headingLeft']))->toBeLessThan(2)
        ->and($narrowGeometry['actionsTop'])->toBeGreaterThanOrEqual($narrowGeometry['headingBottom']);

    $narrow->assertNoJavaScriptErrors();
});

it('keeps the header region beside an empty table', function () {
    // No users at all, so only the empty state sits below the region. The
    // region is chrome and outlives the row model.
    $page = withoutMotion(visit('/oriel-users?filter%5Brole%5D=admin')->inLightMode());

    $page->assertSeeIn(COMPLETIONS_HEADER, 'Workspace members')
        ->assertSeeIn(COMPLETIONS_HEADER, 'Invite member')
        ->assertNoJavaScriptErrors();
});

// THE RECONCILIATION.

it('drops every phantom key after a bulk delete, and the banner stops counting them', function () {
    $project = completionsProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Select the whole first page, then page forward and select two more, so
    // the selection genuinely SPANS pages. A client-side prune to what the
    // current page can see would already be wrong here, which is why the
    // authoritative set is the server's.
    $page->click(COMPLETIONS_TASKS_SELECT_PAGE)
        ->assertSeeIn(COMPLETIONS_SELECTION_COUNT, '5 selected')
        ->click('[data-slot="pagination-next"]')
        ->assertSee('Task 06')
        ->click(COMPLETIONS_TASKS_SELECT_PAGE)
        ->assertSeeIn(COMPLETIONS_SELECTION_COUNT, '8 selected');

    // Delete the lot.
    $page->click(COMPLETIONS_TASKS_CARD.' >> [data-slot="table-bulk-actions"]')
        ->click('Delete selected')
        ->assertVisible('[role="alertdialog"]')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast]');

    // RULE 11: the visible number. Before reconciliation the banner kept
    // reporting eight selected rows that no longer existed anywhere.
    $page->assertMissing(COMPLETIONS_SELECTION_BANNER)
        ->assertDontSee('Task 01')
        ->assertNoJavaScriptErrors();
});

it('leaves a surviving selection that a SECOND bulk action can actually act on', function () {
    // The phantom's failure mode was a follow-up action posting dead keys, so
    // the proof that the surviving set is real is a follow-up action. Rule 9:
    // the server-derived count in the toast is what the client's payload
    // produced, not something the DOM could fake.
    completionsSeedUsers();

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // Three members are selectable; the owner renders no checkbox at all.
    $page->click(COMPLETIONS_SELECT_PAGE)
        ->assertSeeIn(COMPLETIONS_SELECTION_COUNT, '3 selected');

    // An action that changes the rows without removing them from the table.
    $page->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        ->click('[data-slot="dialog-content"] [data-slot="select-trigger"]')
        ->click('Admin')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]');

    // The selection survived, whole, and the count is the server's.
    $page->assertSeeIn(COMPLETIONS_SELECTION_COUNT, '3 selected');

    $page->click('[data-slot="table-bulk-actions"]')
        ->click('Deactivate selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertSee('3 users deactivated')
        ->assertNoJavaScriptErrors();
});

it('empties the banner when the action moves every selected row out of the filter', function () {
    // The D4 wrinkle, painted. Filtered to members, change all three to admins,
    // and the rows leave the table: a selection still counting them would be
    // counting rows the reader cannot see.
    completionsSeedUsers();

    $page = withoutMotion(visit('/oriel-users?filter%5Brole%5D%5Bvalues%5D%5B%5D=member')->inLightMode());

    $page->click(COMPLETIONS_SELECT_PAGE)
        ->assertSeeIn(COMPLETIONS_SELECTION_COUNT, '3 selected');

    $page->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        ->click('[data-slot="dialog-content"] [data-slot="select-trigger"]')
        ->click('Admin')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]');

    $page->assertMissing(COMPLETIONS_SELECTION_BANNER)
        ->assertDontSee('Ada Lovelace')
        ->assertNoJavaScriptErrors();
});

// THE REPEATABLE TABLE.

it('renders the checklist as a headed table on the view page', function () {
    $project = completionsProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode());

    $page->assertSee('Step')
        ->assertSee('Status')
        ->assertSee('Draft the brief')
        ->assertSee('Ship it');

    // Rule 3(c): the flag changes LAYOUT, so the assertion is computed
    // geometry. At desktop width the three rows sit in a grid whose tracks are
    // the declared columns, and every row starts at the same x as the heading
    // above it. Presence passes on a stack of divs; alignment does not.
    $geometry = $page->script(<<<'JS'
        (() => {
        const table = document.querySelector('[data-slot="repeatable-entry-table"]');
        const rows = [...table.querySelectorAll('[data-slot="stack"]')];
        const headings = [...table.querySelectorAll('[data-slot="repeatable-entry-table-heading"]')];

        return {
            rowDisplay: getComputedStyle(rows[0]).display,
            tracks: getComputedStyle(rows[0]).gridTemplateColumns.split(' ').length,
            headVisible: getComputedStyle(table.querySelector('[data-slot="repeatable-entry-table-head"]')).display,
            // Every first cell shares the heading's left edge, which is what
            // "these are columns" means and what a stack would not satisfy.
            aligned: rows.every((row) =>
                Math.abs(row.querySelector('[data-slot="entry"]').getBoundingClientRect().left
                    - headings[0].getBoundingClientRect().left) < 2),
            labelsHidden: getComputedStyle(rows[0].querySelector('[data-slot="entry-label"]')).position,
        };
        })()
    JS);

    expect($geometry['rowDisplay'])->toBe('grid')
        ->and($geometry['tracks'])->toBe(2)
        ->and($geometry['headVisible'])->toBe('grid')
        ->and($geometry['aligned'])->toBeTrue()
        // The per-cell labels are still in the DOM as the accessible name; they
        // are only visually suppressed once the heading row names the column.
        ->and($geometry['labelsHidden'])->toBe('absolute');

    $page->assertNoJavaScriptErrors();
});

it('stacks the checklist rows at a narrow width, with every cell still labelled', function () {
    // The other half of the layout flag, and the reason the child labels are no
    // longer suppressed: below the breakpoint there is no heading row, so the
    // labels are what make the rows readable at all.
    $project = completionsProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode()->on()->mobile());

    $geometry = $page->script(<<<'JS'
        (() => {
        const table = document.querySelector('[data-slot="repeatable-entry-table"]');
        const row = table.querySelector('[data-slot="stack"]');

        return {
            rowDisplay: getComputedStyle(row).display,
            headVisible: getComputedStyle(table.querySelector('[data-slot="repeatable-entry-table-head"]')).display,
            labelPosition: getComputedStyle(row.querySelector('[data-slot="entry-label"]')).position,
        };
        })()
    JS);

    expect($geometry['rowDisplay'])->toBe('flex')
        ->and($geometry['headVisible'])->toBe('none')
        ->and($geometry['labelPosition'])->toBe('static');

    $page->assertSee('Step')
        ->assertSee('Draft the brief')
        ->assertNoJavaScriptErrors();
});

// ACCESSIBILITY, both modes, on the settled surfaces these three added.

it('passes accessibility on the users table with its header region, in both modes', function () {
    completionsSeedUsers();

    withoutMotion(visit('/oriel-users')->inLightMode())->assertNoAccessibilityIssues();
    withoutMotion(visit('/oriel-users')->inDarkMode())->assertNoAccessibilityIssues();
});

it('passes accessibility on the view page carrying the checklist table, in both modes', function () {
    $project = completionsProjectWithTasks();

    withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode())->assertNoAccessibilityIssues();
    withoutMotion(visit("/oriel-projects/{$project->id}")->inDarkMode())->assertNoAccessibilityIssues();
});
