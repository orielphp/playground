<?php

declare(strict_types=1);

/**
 * ADR-0100 D3 in the browser: a table fed by a records() closure over a
 * catalogue that stands in for a remote API. The reader's sort, search, filter
 * and page reach the closure through the ordinary state visits, and a selection
 * made across two pages resolves through resolveSelectedRecordsUsing().
 */
// Scoped to the searchable table's card: the page also draws the shelf, a
// records() array whose rows would otherwise join this list.
const CATALOGUE_ROWS = '[data-slot="card"]:has([data-slot="table-search"]) [data-slot="table-body"] tr';
const SHELF = '[data-slot="card"]:has([data-slot="table-body"]):not(:has([data-slot="table-search"]))';

/**
 * @return list<string>
 */
function catalogueTitles(mixed $page): array
{
    return array_map('strval', (array) $page->script(
        '[...document.querySelectorAll(\''.CATALOGUE_ROWS.'\')].map((tr) => tr.querySelectorAll("td")[1].textContent.trim())',
    ));
}

// The maintainer's 2026-09-24 verdict on ADR-0103's member 3: a records()
// array keeps its pager, and its summary counts the rows the one page draws.
// The shelf holds six rows under a page size of five, which read "Showing 1
// to 5 of 6" above all six before the renderer counted the page it drew. Its
// titles are ones no other test here asserts by page text, so neither table
// can answer the other's assertSee.
it('counts every row a records() array draws on its one page', function () {
    $page = withoutMotion(visit('/oriel-custom-data')->inLightMode())
        ->assertSee('Shelf in hand');

    $shelf = $page->script('(() => { const card = document.querySelector(\''.SHELF.'\'); return { rows: card.querySelectorAll(\'[data-slot="table-body"] tr\').length, summary: card.querySelector(\'[data-slot="table-pagination-summary"]\')?.textContent.trim() ?? null, perPage: card.querySelector(\'[data-slot="table-per-page"]\') !== null }; })()');

    expect($shelf)->toBe(['rows' => 6, 'summary' => 'Showing 1 to 6 of 6 results', 'perPage' => true]);

    $page->assertNoAccessibilityIssues();
});

it('draws the first page the closure fetched, in the declared order, under a numbered pager', function () {
    $page = withoutMotion(visit('/oriel-custom-data')->inLightMode())
        ->assertSee('A Wizard of Earthsea')
        ->assertSee('Showing 1 to 5 of 20 results');

    expect(catalogueTitles($page))->toBe(['A Wizard of Earthsea', 'Beloved', 'Brave New World', 'Dune', 'Emma']);

    $page->click('[aria-label="Next page"]')->assertSee('Frankenstein');

    expect(catalogueTitles($page))->toBe(['Frankenstein', 'Gilead', 'Hyperion', 'Jane Eyre', 'Kindred'])
        ->and($page->script('location.search'))->toContain('page=2');
});

it('searches, sorts and filters through the closure', function () {
    $page = withoutMotion(visit('/oriel-custom-data')->inLightMode());

    $page->type('[data-slot="table-search"] input', 'the')
        ->waitForText('Showing 1 to 3 of 3 results')
        ->assertDontSee('Beloved');

    expect(catalogueTitles($page))->toBe(['The Hobbit', 'The Left Hand of Darkness', 'The Remains of the Day']);

    // By author the three reorder (Tolkien, Ishiguro, Le Guin by first name),
    // which is an order only the closure could have produced.
    $page->click('th button:has-text("Author")')->waitForText('The Remains of the Day');

    expect($page->script('location.search'))->toContain('sort=author')
        ->and(catalogueTitles($page))->toBe(['The Hobbit', 'The Remains of the Day', 'The Left Hand of Darkness']);

    // A filter from the address bar, which is the state a visit carries, and
    // its chip, painted from the same applied value the closure received.
    withoutMotion(visit('/oriel-custom-data?filter%5Bgenre%5D%5Bvalue%5D=Fantasy')->inLightMode())
        ->assertSee('Piranesi')
        ->assertSee('Showing 1 to 3 of 3 results')
        ->assertDontSee('Dune');
});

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
    $page = withoutMotion(visit('/oriel-custom-data')->inLightMode())->resize(390, 844);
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
