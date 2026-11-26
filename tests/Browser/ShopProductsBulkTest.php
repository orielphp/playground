<?php

declare(strict_types=1);

use App\Models\Shop\Product;

// The products bulk action end to end: a selection, the bulk menu, its form modal, the write and
// the selection the action clears after itself. And a row modal's mount: Adjust price fetching the
// clicked row's values.

it('hides two selected products from the bulk menu, writes them and clears the selection', function () {
    Product::factory()->count(3)->sequence(['name' => 'Alpha'], ['name' => 'Beta'], ['name' => 'Gamma'])->create(['is_visible' => true, 'qty' => 50, 'security_stock' => 1]);

    $page = withoutMotion(visit('/shop/products'))
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="table-body"] tr:nth-child(1) [data-slot="table-select-row"]')
        ->click('[data-slot="table-body"] tr:nth-child(2) [data-slot="table-select-row"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Toggle visibility');

    awaitDialogOpen($page)
        ->click('[data-slot="dialog-content"] [data-slot="toggle-buttons"] >> text=Hidden')
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="dialog-content"] button[type=submit]');

    awaitDialogClosed($page)->assertMissing('[data-slot="table-selection-count"]');

    expect(Product::query()->orderBy('name')->pluck('is_visible', 'name')->all())->toBe(['Alpha' => false, 'Beta' => false, 'Gamma' => true]);

    $page->assertNoJavaScriptErrors();
});

it('opens Adjust price with the clicked row\'s price, fetched from the row\'s own url', function () {
    Product::factory()->create(['name' => 'Alpha', 'price' => 12, 'old_price' => 15, 'qty' => 50, 'security_stock' => 1]);
    $product = Product::factory()->create(['name' => 'Beta', 'price' => 299, 'old_price' => 349, 'qty' => 50, 'security_stock' => 1]);

    $page = withoutMotion(visit('/shop/products'));
    $page->script(<<<'JS'
        (() => {
            window.__gets = [];
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) {
                if (String(method).toUpperCase() === 'GET') { window.__gets.push(String(url)); }
                return open.apply(this, arguments);
            };
            const fetch = window.fetch;
            window.fetch = function (input, init) {
                if (String(init?.method ?? 'GET').toUpperCase() === 'GET') { window.__gets.push(String(input?.url ?? input)); }
                return fetch.apply(this, arguments);
            };
        })()
    JS);

    $page->click('[data-slot="table-body"] tr:nth-child(2) [data-slot="table-row-actions"] button')
        ->click('[role="menuitem"] >> text="Adjust price"');

    awaitDialogOpen($page);
    eventually(fn () => expect($page->script("[...document.querySelectorAll('[data-slot=\"dialog-content\"] input')].map((input) => input.value)"))->toBe(['$299.00', '$349.00']));

    expect($page->script('window.__gets.filter((url) => url.endsWith("/shop/products/'.$product->id.'/price"))'))->toHaveCount(1);

    // The demo's modal icon, scanned in its drawn state.
    $page->assertVisible('[data-slot="dialog-content"] [data-slot="modal-icon"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
