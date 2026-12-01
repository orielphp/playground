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
