<?php

declare(strict_types=1);

use App\Models\Shop\Product;

// The products bulk action end to end: a selection, the bulk menu, its form modal, the write and
// the selection the action clears after itself. And a row modal's mount: Adjust price reading the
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

it('opens Adjust price with the clicked row\'s price, read on the mount that names the row', function () {
    Product::factory()->create(['name' => 'Alpha', 'price' => 12, 'old_price' => 15, 'qty' => 50, 'security_stock' => 1]);
    $product = Product::factory()->create(['name' => 'Beta', 'price' => 299, 'old_price' => 349, 'qty' => 50, 'security_stock' => 1]);

    $page = withoutMotion(visit('/shop/products'));
    $page->script(<<<'JS'
        (() => {
            window.__posts = [];
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__post = [String(method).toUpperCase(), String(url)]; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function (body) { if (this.__post[0] === 'POST') { window.__posts.push([this.__post[1], String(body)]); } return send.apply(this, arguments); };
        })()
    JS);

    $page->click('[data-slot="table-body"] tr:nth-child(2) [data-slot="table-row-actions"] button')
        ->click('[role="menuitem"] >> text="Adjust price"');

    awaitDialogOpen($page);
    eventually(fn () => expect($page->script("[...document.querySelectorAll('[data-slot=\"dialog-content\"] input')].map((input) => input.value)"))->toBe(['$299.00', '$349.00']));

    $mounts = $page->script('window.__posts.filter(([url]) => new URL(url, location.href).pathname === "/shop/products/_oriel/reactive").map(([, body]) => JSON.parse(body)._oriel_reactive)');
    expect($mounts)->toHaveCount(1)
        ->and($mounts[0])->toMatchArray(['action' => 'adjust_price', 'record' => (string) $product->id]);

    // The demo's modal icon, scanned in its drawn state.
    $page->assertVisible('[data-slot="dialog-content"] [data-slot="modal-icon"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('runs the bulk Toggle visibility closure over every product the search matches, across pages', function () {
    Product::factory()->count(12)->sequence(fn ($sequence) => ['name' => 'Boot '.($sequence->index + 1)])->create(['is_visible' => true, 'qty' => 50, 'security_stock' => 1]);
    Product::factory()->count(2)->sequence(['name' => 'Sock 1'], ['name' => 'Sock 2'])->create(['is_visible' => true, 'qty' => 50, 'security_stock' => 1]);

    $page = withoutMotion(visit('/shop/products?search=boot'))->assertSee('Boot 1');
    $page->script(<<<'JS'
        (() => {
            window.__posts = [];
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__post = [String(method).toUpperCase(), String(url)]; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function (body) { if (this.__post[0] === 'POST') { window.__posts.push([this.__post[1], String(body)]); } return send.apply(this, arguments); };
        })()
    JS);

    $page->click('[data-slot="table-select-page"]')
        ->click('[data-slot="table-select-all-matching"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '12 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Toggle visibility');

    awaitDialogOpen($page)
        ->click('[data-slot="dialog-content"] [data-slot="toggle-buttons"] >> text=Hidden')
        ->click('[data-slot="dialog-content"] button[type=submit]');

    awaitDialogClosed($page)->assertMissing('[data-slot="table-selection-count"]');

    $posts = (array) $page->script('window.__posts');
    parse_str((string) parse_url((string) ($posts[0][0] ?? ''), PHP_URL_QUERY), $query);

    expect($posts)->toHaveCount(1)
        // The row's Toggle visibility shares the key; the bulk call names its kind.
        ->and(parse_url($posts[0][0], PHP_URL_PATH))->toBe('/shop/products/_oriel/call/toggle_visibility')
        ->and($query)->toMatchArray(['bulk' => '1', 'search' => 'boot'])
        ->and(json_decode($posts[0][1], true))->toMatchArray(['mode' => 'all', 'is_visible' => '0'])
        ->and(Product::query()->where('is_visible', false)->count())->toBe(12)
        ->and(Product::query()->where('name', 'like', 'Sock%')->pluck('is_visible')->all())->toBe([true, true]);

    $page->assertNoJavaScriptErrors();
});
