<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\Product;

// The order create wizard end to end: Next is gated on the first step, picking a product sends the
// reactive round trip that prices its row, and Create writes the order with its item and lands on
// the edit page. What each step validates and what the round trip answers is
// tests/Feature/Shop/ShopOrdersTest.php.

/** Records each reactive POST's body, from before the product is picked. */
const SHOP_WIZARD_RECORDER = <<<'JS'
    (() => {
        window.__wiz = [];
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__wiz = { method: String(method).toUpperCase(), url: String(url), body: null, status: null };
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function (body) {
            const entry = this.__wiz;
            entry.body = typeof body === 'string' ? body : null;
            window.__wiz.push(entry);
            this.addEventListener('loadend', () => { entry.status = this.status; });
            return send.call(this, body);
        };
    })()
JS;

it('gates the first step, sends the picked product for pricing, and creates the order at its price', function () {
    Customer::factory()->create(['name' => 'Grace Hopper']);
    $boot = Product::factory()->create(['name' => 'Ember Belt', 'price' => 443.68]);
    Product::factory()->create(['name' => 'Granite Phone Mount', 'price' => 346.25]);

    $page = withoutMotion(visit('/shop/orders/create'))->assertSee('Order Details');

    $page->click('[data-slot="wizard-next"]')
        ->assertSee('The customer field is required.')
        ->assertSee('The status field is required.')
        ->assertNoAccessibilityIssues();

    $page->click('[data-oriel-select="customer_id"] input')
        ->type('[data-oriel-select="customer_id"] input', 'Grace')
        ->click('[role="option"] >> text="Grace Hopper"')
        ->click('[data-slot="toggle-buttons"] >> text=Processing')
        ->click('[data-slot="wizard-next"]')
        ->assertSee('Order Items');

    $page->script(SHOP_WIZARD_RECORDER);
    $page->click('[data-oriel-select="items.0.product_id"] input')
        ->type('[data-oriel-select="items.0.product_id"] input', 'Ember')
        ->click('[role="option"] >> text="Ember Belt"');

    eventually(fn () => expect($page->script('window.__wiz.filter((request) => request.url.endsWith("/shop/orders/create/_oriel/reactive") && request.status === 200).length'))->toBe(1));

    $reactive = json_decode((string) $page->script('window.__wiz.find((request) => request.url.endsWith("/_oriel/reactive")).body'), true)['_oriel_reactive'];

    expect($reactive['updated'])->toBe('items.0.product_id')
        ->and($reactive['state']['items'][0]['product_id'])->toBe($boot->id);

    $page->assertNoAccessibilityIssues()
        ->click('[data-slot="wizard-submit"]')
        ->assertPathEndsWith('/edit');

    $order = Order::query()->sole();

    expect($order->status)->toBe(OrderStatus::Processing)
        ->and($order->customer->name)->toBe('Grace Hopper')
        ->and($order->orderItems()->sole()->only('product_id', 'qty'))->toBe(['product_id' => $boot->id, 'qty' => 1])
        ->and((float) $order->orderItems()->sole()->unit_price)->toBe(443.68)
        ->and((float) $order->total_price)->toBe(443.68);

    $page->assertNoJavaScriptErrors();
});

it('shows the picked product\'s unit price in its row at once', function () {
    // The server answers the write (ShopOrdersTest, "sets a picked product's unit price in its own
    // row at once"); the renderer does not yet apply a reactive write to a repeater row's field.
})->todo();
