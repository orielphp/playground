<?php

declare(strict_types=1);

/**
 * A table fed by a records() closure over a catalogue that stands in for a remote API. The
 * reader's sort, search, filter and page reach the closure through the ordinary state visits, and
 * a selection made across two pages resolves through resolveSelectedRecordsUsing().
 */
// Scoped to the searchable table's card: the page also draws the shelf, a
// records() array whose rows would otherwise join this list.
const CATALOGUE_ROWS = '[data-slot="card"]:has([data-slot="table-search"]) [data-slot="table-body"] tr';

it('reserves titles ticked on two pages together, through the resolver', function () {
    withoutMotion(visit('/oriel-custom-data')->inLightMode())
        ->click(CATALOGUE_ROWS.':nth-child(2) [data-slot="table-select-row"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '1 selected')
        // The table selects the current page only, so it offers nothing wider.
        ->assertNotPresent('[data-slot="table-select-all-matching"]')
        ->click('[aria-label="Next page"]')
        ->assertSee('Gilead')
        ->click(CATALOGUE_ROWS.':nth-child(2) [data-slot="table-select-row"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Reserve')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        // Two, not one: Beloved sits on page 1 and the closure only ever
        // returns page 2 here, so only the resolver can have found it.
        ->assertSee('Reserved 2 titles')
        ->assertNoJavaScriptErrors();
});

it('keeps the table inside the page at a phone width', function () {
    $page = resizeAndSettle(withoutMotion(visit('/oriel-custom-data')->inLightMode()), 390, 844);
    $page->assertSee('A Wizard of Earthsea');

    $widths = (array) $page->script('({ scroll: document.documentElement.scrollWidth, width: innerWidth })');

    expect($widths['scroll'])->toBeLessThanOrEqual($widths['width']);
});

it('passes axe with a selection and the pager drawn, in both modes', function () {
    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        withoutMotion(visit('/oriel-custom-data?page=2')->{$mode}())
            ->assertSee('Frankenstein')
            ->click(CATALOGUE_ROWS.':nth-child(1) [data-slot="table-select-row"]')
            ->assertSeeIn('[data-slot="table-selection-count"]', '1 selected')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
