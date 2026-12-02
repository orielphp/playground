<?php

declare(strict_types=1);

use App\Models\Project;

/**
 * The per-record row actions a reader actually sees, the trashed filter's three states, and a real
 * restore round trip.
 *
 * The property under test throughout is which buttons a row draws: the three actions are
 * serialized once for the whole table and the row decides. Every assertion carries its opposite on
 * the other row, since "Restore is absent" passes just as happily on a broken button.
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
        // Headed by the record's title, as v5's RestoreAction is.
        ->assertSee('Restore Mothballed project')
        ->assertSee('Are you sure you would like to do this?')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Restored')
        ->assertNoJavaScriptErrors();

    expect(Project::query()->where('name', 'Mothballed project')->exists())->toBeTrue();
});

it('heads the delete and the force delete confirmations with the record\'s title', function () {
    seedLiveAndTrashed();

    $page = withoutMotion(visit('/oriel-projects?filter[trashed][value]=0')->inLightMode());

    $page->click(SOFT_DELETE_ROW.':has-text("Mothballed project") >> text="Force delete"')
        ->assertSee('Force delete Mothballed project')
        ->click('[data-slot="alert-dialog-cancel"]');

    awaitDialogClosed($page);

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $page->click(SOFT_DELETE_ROW.':has-text("Running project") >> text=Delete')
        ->assertSee('Delete Running project')
        ->click('[data-slot="alert-dialog-cancel"]')
        ->assertNoJavaScriptErrors();

    // Cancelling deleted nothing.
    expect(Project::query()->withTrashed()->count())->toBe(2)
        ->and(Project::query()->count())->toBe(1);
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

/**
 * A script that answers how many requests carried `$fragment` in their URL.
 *
 * Named apart from `requestsCarrying()` in OrielFilterSearchTest.php on purpose: Pest loads every
 * Browser file into one process, so two functions of one name is a fatal redeclaration rather than
 * an override.
 */
function softDeleteRequestsCarrying(string $fragment): string
{
    $needle = json_encode($fragment);

    return <<<JS
    (function () {
        var hits = window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
        });

        return hits.length > 0 ? 'yes' : 'no';
    })()
    JS;
}

/**
 * The truth assertion for the toolbar state, at the only layer that can see it. Both Pest layers
 * below the browser post the request themselves, so neither runs the client code that builds the
 * bulk url.
 *
 * The staging is chosen to be the corrupting one rather than a convenient one:
 * `?filter[trashed][value]=0` is a single query parameter, so there is no later pair whose
 * last-wins parse would repair a string splice. Spliced, the reader's filter would reach the route
 * as the string "0?filter[trashed][value]=0", fail the dialect's whitelist, fall back to the
 * default live-only reading, resolve none of the reader's two selected rows, and
 * `BulkProcessingReport` would report "Processed 0 records" as a success, because nought failed of
 * nought attempted.
 *
 * So the outcome assertions are the ones that matter and the request assertion corroborates them,
 * not the other way round.
 */
it('restores the selection through a bulk action with the reader filter state intact', function () {
    seedLiveAndTrashed();

    $second = Project::factory()->create(['name' => 'Shelved project', 'status' => 'planned']);
    $second->delete();

    withoutMotion(visit('/oriel-projects?filter[trashed][value]=0')->inLightMode())
        ->assertSee('Mothballed project')
        ->assertSee('Shelved project')
        // The positive control for the suppression below: before the bulk fire,
        // nothing has posted the filter at all, so a "no" afterwards would be
        // ambiguous between "not corrupted" and "never sent".
        ->assertScript(softDeleteRequestsCarrying('filter[trashed][value]=0?'), 'no')
        ->click('[data-slot="table-select-page"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Restore selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        // The outcome. Two selected, two restored, where a corrupted filter reads "Processed 0
        // records" on a success-coloured toast.
        ->assertSee('Processed 2 records')
        // The filter reached the route, and reached it uncorrupted. The second assertion is the
        // suppression, controlled by the first.
        ->assertScript(softDeleteRequestsCarrying('filter[trashed][value]=0'), 'yes')
        ->assertScript(softDeleteRequestsCarrying('filter[trashed][value]=0?'), 'no')
        ->assertNoJavaScriptErrors();

    // The database is the last word: a toast counting two proves the arithmetic,
    // and this proves the writes.
    expect(Project::query()->whereIn('name', ['Mothballed project', 'Shelved project'])->count())->toBe(2);
});

/**
 * The truth assertion for the toolbar state, on the shape most likely to corrupt it.
 *
 * The staging is the corrupting one and every part of it is load bearing. The endpoint states a
 * parameter of its own (`?source=toolbar`) and the reader has one filter parameter in force, so a
 * string splice would produce `...?source=toolbar?filter[trashed][value]=0`: a single `&`-free
 * pair whose value swallows the rest of the string, with no later pair whose last-wins parse would
 * repair it. Both halves would then arrive wrong at once: the handler would read `source` as
 * "toolbar?filter[trashed][value]=0", and the filter would fall out of the dialect's whitelist and
 * back to the default live-only reading, so the reader's two trashed selections would resolve to
 * none under a success colour.
 *
 * So the assertions are the two values a reader can see, not the url: the handler echoes `source`
 * into the notification body, and the count is the selection resolved through the filter. The url
 * assertions ride behind them as corroboration.
 */
it('keeps an endpoint parameter and the reader filter both intact on one bulk fire', function () {
    seedLiveAndTrashed();

    $second = Project::factory()->create(['name' => 'Shelved project', 'status' => 'planned']);
    $second->delete();

    withoutMotion(visit('/oriel-projects?filter[trashed][value]=0')->inLightMode())
        ->assertSee('Mothballed project')
        ->assertSee('Shelved project')
        ->click('[data-slot="table-select-page"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '2 selected')
        ->click('Archive selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        // The endpoint's own parameter survived as itself. Spliced, this would read "from
        // toolbar?filter[trashed][value]=0".
        ->assertSee('archived from toolbar')
        // And the reader's filter survived too, so the selection resolved against the trash the
        // reader was looking at rather than the default live-only set. Spliced, this would read "0
        // projects".
        ->assertSee('2 projects archived from toolbar')
        ->assertScript(softDeleteRequestsCarrying('source=toolbar&filter[trashed][value]=0'), 'yes')
        ->assertScript(softDeleteRequestsCarrying('source=toolbar?'), 'no')
        ->assertNoJavaScriptErrors();
});
