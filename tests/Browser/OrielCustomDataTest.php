<?php

declare(strict_types=1);
use Oriel\Oriel\Page;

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

// A records() row's modal built from the row's array: the mount pass names the row's key and the modal draws that
// row's values; Done posts to the row's call url and toasts the closure's answer (ADR-0170 amendment).
it('draws Details\' modal with the records() row\'s own values and runs its closure for that row', function (string $mode) {
    $page = withoutMotion(visit('/oriel-custom-data')->{$mode}())->assertSee('Neuromancer');
    $page->script(<<<'JS'
        (() => {
            window.__shelfPosts = [];
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__shelf = { method: String(method).toUpperCase(), path: new URL(String(url), location.href).pathname }; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function (body) { if (this.__shelf?.method === 'POST') { let data = null; try { data = JSON.parse(body); } catch (e) {} window.__shelfPosts.push({ path: this.__shelf.path, body: data }); } return send.apply(this, arguments); };
        })()
    JS);

    $page->click('[data-slot="table-body"] tr:has-text("Neuromancer") button:has-text("Details")');
    awaitDialogOpen($page);
    eventually(fn () => expect($page->script('[...document.querySelectorAll(\'[role="dialog"] input\')].map((input) => input.value)'))->toBe(['Neuromancer', 'William Gibson']));

    $mounts = array_values(array_filter((array) $page->script('window.__shelfPosts'), static fn (array $post): bool => $post['path'] === '/oriel-custom-data/_oriel/reactive'));

    expect($mounts)->not->toBeEmpty()
        ->and($mounts[0]['body']['_oriel_reactive']['action'] ?? null)->toBe('details')
        ->and($mounts[0]['body']['_oriel_reactive'][Page::REACTIVE_RECORD_KEY] ?? null)->toBe('bk-13');
    $page->assertNoAccessibilityIssues();

    $page->click('[role="dialog"] button:has-text("Done")')->assertSee('Checked Neuromancer');
    awaitDialogClosed($page);

    expect(array_column((array) $page->script('window.__shelfPosts'), 'path'))->toContain('/oriel-custom-data/_oriel/call/details/bk-13');
    $page->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

// Decision D2 (core ADR-0011 amendment of 2026-12-02): a records() array is built before the request is
// read, so its search and filter would change no row and are not drawn, and "Select all" acts on every
// row whatever search the address carries.
const SHELF_CARD = '[data-slot="card"]:has-text("Shelf in hand")';
const CATALOGUE_CARD = '[data-slot="card"]:has-text("A Wizard of Earthsea")';

it('draws no search box and no filter trigger on the records() array shelf, which the closure fed catalogue draws', function (string $mode) {
    $page = withoutMotion(visit('/oriel-custom-data')->{$mode}())->assertSee('Shelf in hand');

    // The positive control first: the catalogue, fed by a closure, draws both.
    $page->assertVisible(CATALOGUE_CARD.' [data-slot="table-search"]')
        ->assertVisible(CATALOGUE_CARD.' [data-slot="table-filters-trigger"]')
        ->assertPresent(SHELF_CARD.' [data-slot="table-body"] tr')
        ->assertMissing(SHELF_CARD.' [data-slot="table-search"]')
        ->assertMissing(SHELF_CARD.' [data-slot="table-filters-trigger"]')
        ->assertMissing(SHELF_CARD.' [data-slot="table-column-search"]')
        ->assertNoAccessibilityIssues();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

// Decision D11 (core ADR-0011 amendment of 2026-12-02, round 27): a records() array never reads perPage or
// sort, so its Rows per page select and its sortable headers would do nothing and are not drawn.
it('draws no Rows per page select and no sortable header on the records() array shelf, which the closure fed catalogue draws', function (string $mode) {
    $page = withoutMotion(visit('/oriel-custom-data')->{$mode}())->assertSee('Shelf in hand');

    // The positive control first: the catalogue, fed by a closure, draws both.
    $page->assertPresent(CATALOGUE_CARD.' [data-slot="table-per-page"]')
        ->assertPresent(CATALOGUE_CARD.' th[aria-sort]')
        ->assertPresent(SHELF_CARD.' [data-slot="table-body"] tr')
        ->assertMissing(SHELF_CARD.' [data-slot="table-per-page"]')
        ->assertMissing(SHELF_CARD.' th[aria-sort]')
        ->assertMissing(SHELF_CARD.' [data-slot="table-sort-column"]')
        ->assertNoAccessibilityIssues();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('runs the shelf\'s bulk action on all six selected rows while the address carries a search', function () {
    $page = withoutMotion(visit('/oriel-custom-data?shelf[search]=Dune'))->assertSee('Shelf in hand');
    $page->script(<<<'JS'
        (() => {
            window.__shelfPosts = [];
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) { if (String(method).toUpperCase() === 'POST') window.__shelfPosts.push(String(url)); return open.apply(this, arguments); };
        })()
    JS);

    // An array draws every row on its one page, so the page checkbox selects all six.
    $page->click(SHELF_CARD.' [data-slot="table-select-page"]')
        ->assertSeeIn(SHELF_CARD.' [data-slot="table-selection-count"]', '6 selected')
        ->click(SHELF_CARD.' [data-slot="table-bulk-actions"]')
        ->click('[role="menuitem"]:has-text("Shelve")');
    eventually(fn () => expect($page->script('[...document.querySelectorAll("[data-sonner-toast]")].map((toast) => toast.textContent).join()'))->toContain('Shelved 6 books'));

    $posts = (array) $page->script('window.__shelfPosts');

    expect($posts)->toHaveCount(1)
        ->and(urldecode($posts[0]))->toContain('/_oriel/call/shelve')->toContain('shelf[search]=Dune');
});
