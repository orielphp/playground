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
