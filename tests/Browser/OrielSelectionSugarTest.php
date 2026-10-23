<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;

/**
 * Selection without a bulk action, and the per-row predicate. Projects has selection with no bulk
 * action at all; users has the per-row predicate beside the mode=all machinery it has to agree
 * with. The two selection flags live in the notifications suite, whose table declares them and
 * whose helpers already seed a notifiable.
 */
const SUGAR_SELECT_PAGE = '[data-slot="table-select-page"]';
const SUGAR_SELECTION_COUNT = '[data-slot="table-selection-count"]';
const SUGAR_ROW_CHECKBOX = '[data-slot="table-body"] tr:first-child [data-slot="table-select-row"]';

// A checkbox column with no bulk action, dispatched by a plain action.

it('selects and archives from a table that declares no bulk action', function () {
    Project::factory()->count(3)->create();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode())
        // The action is mounted from the first paint, unlike a bulk action,
        // and disabled until something is ticked.
        ->assertSee('Archive selected')
        ->assertAttribute('[data-slot="bulk-action"]', 'disabled', '')
        ->click(SUGAR_ROW_CHECKBOX)
        ->assertSeeIn(SUGAR_SELECTION_COUNT, '1 selected')
        ->click('[data-slot="bulk-action"]')
        ->assertVisible('[role="alertdialog"]')
        ->assertSee('archive the 1 selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast]')
        ->assertSee('1 project archived');

    // The toast is drawn while the confirmation is still leaving; the scan reads the page after.
    awaitDialogClosed($page)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the selection column in dark mode without a contrast regression', function () {
    Project::factory()->count(2)->create();

    withoutMotion(visit('/oriel-projects')->inDarkMode())
        ->click(SUGAR_ROW_CHECKBOX)
        ->assertSeeIn(SUGAR_SELECTION_COUNT, '1 selected')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The row the predicate refuses, on the table that also owns mode=all.

it('draws no checkbox on the unselectable owner and one on every other row', function () {
    User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com', 'created_at' => now()]);
    User::factory()->count(2)->create(['created_at' => now()->subDay()]);

    withoutMotion(visit('/oriel-users')->inLightMode())
        // Default sort is created_at desc, so the owner is the first row.
        ->assertSeeIn('[data-slot="table-body"] tr:first-child', 'Olive Owner')
        ->assertNotPresent(SUGAR_ROW_CHECKBOX)
        // The positive control: the rows that CAN be ticked still carry a box,
        // so the absence above is the predicate rather than a broken column.
        ->assertPresent('[data-slot="table-body"] tr:nth-child(2) [data-slot="table-select-row"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('skips the unselectable row when the header selects the page', function () {
    User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SUGAR_SELECT_PAGE)
        // Three rows, two selectable. The header reads fully checked because
        // every row it COULD tick is ticked, which is v5's reading too.
        ->assertSeeIn(SUGAR_SELECTION_COUNT, '2 selected')
        ->assertAttribute(SUGAR_SELECT_PAGE, 'data-state', 'checked')
        ->assertNoJavaScriptErrors();
});

it('reports the server-resolved count when select-all excludes the owner', function () {
    User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);
    User::factory()->count(3)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SUGAR_SELECT_PAGE)
        ->click('[data-slot="table-select-all-matching"]')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Deactivate selected')
        ->click('[data-slot="alert-dialog-action"]')
        // The server re-resolves through matchingKeys(), which applies the same
        // predicate the rows did, so the owner is not in the acted-on set.
        ->assertVisible('[data-sonner-toast][data-type="warning"]')
        ->assertSee('3 users deactivated')
        ->assertNoJavaScriptErrors();
});
