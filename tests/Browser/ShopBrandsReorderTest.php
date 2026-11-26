<?php

declare(strict_types=1);

use App\Models\Shop\Brand;

// The brands list's reorder, as the demo's reorderable('sort'): the request the client sends and
// the sequence it writes.

it('moves a brand down one row, sends the whole new order and writes it to sort', function () {
    [$a, $b, $c] = collect(['Acme', 'Bolt', 'Crux'])->map(fn (string $name, int $index): Brand => Brand::factory()->create(['name' => $name, 'sort' => ($index + 1) * 10]));

    $page = withoutMotion(visit('/shop/brands?reordering=1'))->assertNoAccessibilityIssues();
    $page->script(<<<'JS'
        window.__brandOrder = [];
        var send = XMLHttpRequest.prototype.send, open = XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open = function (method, url) { this.__url = String(url); return open.apply(this, arguments); };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__url.indexOf('/shop/brands/reorder') !== -1) { window.__brandOrder.push(JSON.parse(body).keys); }
            return send.apply(this, arguments);
        };
        var fetchBefore = window.fetch;
        window.fetch = function (input, init) {
            if (String(input && input.url || input).indexOf('/shop/brands/reorder') !== -1) { window.__brandOrder.push(JSON.parse(init.body).keys); }
            return fetchBefore.apply(window, arguments);
        };
    JS);

    $page->click('[data-oriel-row-key="'.$a->id.'"] [data-oriel-row-reorder-down]')
        ->assertSee('Moved Acme to row 2 of 3');

    expect($page->script('window.__brandOrder'))->toBe([[(string) $b->id, (string) $a->id, (string) $c->id]]);

    eventually(fn () => expect(Brand::query()->orderBy('sort')->pluck('name')->all())->toBe(['Bolt', 'Acme', 'Crux']));

    $page->assertNoJavaScriptErrors();
});
