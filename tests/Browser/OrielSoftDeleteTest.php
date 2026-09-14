<?php

declare(strict_types=1);

use App\Models\Project;

/**
 * ADR-0080 in the browser: the per-record row actions a reader actually sees,
 * the trashed filter's three states, and a real restore round trip.
 *
 * The property under test throughout is WHICH BUTTONS A ROW DRAWS, because that
 * is the capability — the three actions are serialized once for the whole table
 * and the row decides. Every assertion carries its opposite on the other row,
 * since "Restore is absent" passes just as happily on a broken button.
 */
function seedLiveAndTrashed(): void
{
    Project::factory()->create(['name' => 'Running project', 'status' => 'active']);

    $trashed = Project::factory()->create(['name' => 'Mothballed project', 'status' => 'planned']);
    $trashed->delete();
}

const SOFT_DELETE_ROW = '[data-slot="table-body"] tr';

it('shows only live projects by default and offers them Delete but not Restore', function () {
    seedLiveAndTrashed();

    visit('/oriel-projects')
        ->inLightMode()
        ->assertSee('Running project')
        // The blank branch of the trashed filter is a real query, so a trashed
        // project is absent from the default list without the reader doing
        // anything. Its live sibling above is the positive control.
        ->assertDontSee('Mothballed project')
        ->assertSee('Delete')
        ->assertDontSee('Restore')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('offers Restore and Force delete on a trashed row and neither on a live one', function () {
    seedLiveAndTrashed();

    $page = visit('/oriel-projects?filter[trashed][value]=1')
        ->inLightMode()
        ->assertSee('Running project')
        ->assertSee('Mothballed project');

    // Both rows are on screen at once, which is what makes this a real test of
    // per-record visibility rather than of the filter: the SAME three
    // serialized actions draw differently on each row.
    $live = $page->text(SOFT_DELETE_ROW.':has-text("Running project")');
    $trashed = $page->text(SOFT_DELETE_ROW.':has-text("Mothballed project")');

    expect($live)->toContain('Delete')
        ->not->toContain('Restore')
        ->not->toContain('Force delete');

    expect($trashed)->toContain('Restore')
        ->toContain('Force delete')
        // "Force delete" contains "delete", so the absence of the plain Delete
        // action is asserted on the button's own accessible name rather than on
        // a substring that its sibling would satisfy.
        ->not->toContain('Delete selected');

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('restores a project through its row action and returns it to the live list', function () {
    seedLiveAndTrashed();

    withoutMotion(visit('/oriel-projects?filter[trashed][value]=0')->inLightMode())
        ->assertSee('Mothballed project')
        ->click(SOFT_DELETE_ROW.':has-text("Mothballed project") >> text=Restore')
        ->assertSee('Are you sure?')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Restored')
        ->assertNoJavaScriptErrors();

    expect(Project::query()->where('name', 'Mothballed project')->exists())->toBeTrue();
});

it('scans clean in dark mode with both row shapes on screen', function () {
    seedLiveAndTrashed();

    visit('/oriel-projects?filter[trashed][value]=1')
        ->inDarkMode()
        ->assertSee('Running project')
        ->assertSee('Mothballed project')
        ->assertSee('Restore')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
