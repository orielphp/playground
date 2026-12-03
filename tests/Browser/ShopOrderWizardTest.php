<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Product;

// The order form end to end: Next is gated on the first step, picking a product sends the reactive
// round trip that prices its row and offers Open product, Create writes the order with its item
// and lands on the edit page, and the edit page's Reset empties the items once confirmed. What each step validates and what the round trip answers is
// tests/Feature/Shop/ShopOrdersTest.php.

/**
 * Records each XHR's body and status (the reactive POSTs) and each fetch's status (a wizard step's live
 * validation), and whether the request is a Precognition check: a validation that creates nothing, which
 * a live field's blur sends a debounce after the pick, so it can leave just before the submit is pressed.
 */
const SHOP_WIZARD_RECORDER = <<<'JS'
    (() => {
        window.__wiz = [];
        if (window.__wizProbe) return;
        window.__wizProbe = true;
        const fetch = window.fetch;
        window.fetch = function (url, init) {
            const names = Object.keys(init?.headers instanceof Headers ? Object.fromEntries(init.headers) : init?.headers ?? {});
            const entry = { method: String(init?.method ?? 'GET').toUpperCase(), url: String(url), body: null, status: null, precognition: names.some((name) => name.toLowerCase() === 'precognition') };
            window.__wiz.push(entry);
            return fetch.apply(this, arguments).then((response) => { entry.status = response.status; return response; });
        };
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__wiz = { method: String(method).toUpperCase(), url: String(url), body: null, status: null, precognition: false };
            return open.apply(this, arguments);
        };
        const setRequestHeader = XMLHttpRequest.prototype.setRequestHeader;
        XMLHttpRequest.prototype.setRequestHeader = function (name) {
            if (String(name).toLowerCase() === 'precognition') this.__wiz.precognition = true;
            return setRequestHeader.apply(this, arguments);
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
    $page->script(SHOP_WIZARD_RECORDER);

    $page->click('[data-slot="wizard-next"]')
        ->assertSee('The customer field is required.')
        ->assertSee('The status field is required.')
        ->assertNoAccessibilityIssues();

    $page->click('[data-oriel-select="customer_id"] input')
        ->type('[data-oriel-select="customer_id"] input', 'Grace')
        ->click('[role="option"] >> text="Grace Hopper"')
        ->click('[data-slot="toggle-buttons"] >> text=Processing')
        ->click('[data-slot="wizard-next"]');

    // The empty step was refused by the store route's live validation, and the filled one passed it. The step's label is drawn before it opens, so the wait is on the answer.
    eventually(fn () => expect($page->script(SHOP_WIZARD_STEP_CHECKS))->toBe([422, 204]));

    $page->script(SHOP_WIZARD_RECORDER);
    $page->click('[data-oriel-select="items.0.product_id"] input')
        ->type('[data-oriel-select="items.0.product_id"] input', 'Ember')
        ->click('[role="option"] >> text="Ember Belt"');

    eventually(fn () => expect($page->script('window.__wiz.filter((request) => request.url.endsWith("/shop/orders/create/_oriel/reactive") && request.status === 200).length'))->toBe(1));

    $reactive = json_decode((string) $page->script('window.__wiz.find((request) => request.url.endsWith("/_oriel/reactive")).body'), true)['_oriel_reactive'];

    expect($reactive['updated'])->toBe('items.0.product_id')
        ->and($reactive['state']['items'][0]['product_id'])->toBe($boot->id);

    $page->assertNoAccessibilityIssues();
    $page->script(SHOP_WIZARD_RECORDER);
    $page->click('[data-slot="wizard-submit"]')
        ->assertPathEndsWith('/edit');

    // The last step submits once: one write to the store route. A Precognition check of the picked field may leave before it (it creates nothing), so it is not counted; the sole() below proves one order.
    expect($page->script('window.__wiz.filter((request) => request.method === "POST" && !request.precognition).map((request) => new URL(request.url, location.href).pathname)'))->toBe(['/shop/orders']);

    $order = Order::query()->sole();

    expect($order->status)->toBe(OrderStatus::Processing)
        ->and($order->customer->name)->toBe('Grace Hopper')
        ->and($order->orderItems()->sole()->only('product_id', 'qty'))->toBe(['product_id' => $boot->id, 'qty' => 1])
        ->and((float) $order->orderItems()->sole()->unit_price)->toBe(443.68)
        ->and((float) $order->total_price)->toBe(443.68);

    $page->assertNoJavaScriptErrors();
});

it('greys a product out in the other row once a row picks it, and frees it when that row is removed', function () {
    Customer::factory()->create(['name' => 'Grace Hopper']);
    Product::factory()->create(['name' => 'Ember Belt']);
    Product::factory()->create(['name' => 'Granite Phone Mount']);

    $page = withoutMotion(visit('/shop/orders/create'));
    $page->click('[data-oriel-select="customer_id"] input')
        ->type('[data-oriel-select="customer_id"] input', 'Grace')
        ->click('[role="option"] >> text="Grace Hopper"')
        ->click('[data-slot="toggle-buttons"] >> text=Processing')
        ->click('[data-slot="wizard-next"]')
        ->assertSee('Order Items')
        ->click('[data-slot="oriel-repeater-add"]');

    eventually(fn () => expect($page->script('document.querySelectorAll(\'[data-slot="oriel-repeater-item"]\').length'))->toBe(2));

    $page->script(SHOP_WIZARD_RECORDER);
    $reactive = 'window.__wiz.filter((request) => request.url.endsWith("/shop/orders/create/_oriel/reactive") && request.status === 200)';
    // Opens the row's list as a reader does, reads whether the belt is drawn disabled, and closes it.
    $beltDisabledIn = function (string $row) use ($page): mixed {
        $input = "[data-oriel-select=\"{$row}.product_id\"] input";
        $page->click($input);
        eventually(fn () => expect($page->script("document.querySelectorAll('[role=option]').length"))->toBeGreaterThan(0));
        $disabled = $page->script("[...document.querySelectorAll('[role=option]')].find((option) => option.textContent.trim() === 'Ember Belt').hasAttribute('data-disabled')");
        $page->keys($input, 'Escape');
        eventually(fn () => expect($page->script("document.querySelectorAll('[role=option]').length"))->toBe(0));

        return $disabled;
    };

    $page->click('[data-oriel-select="items.0.product_id"] input')
        ->type('[data-oriel-select="items.0.product_id"] input', 'Ember')
        ->click('[role="option"] >> text="Ember Belt"');

    eventually(fn () => expect($page->script("{$reactive}.length"))->toBe(1));
    // Scanned before a list is closed with Escape: reka leaves the closed combobox's aria-activedescendant naming a removed option.
    $page->assertNoAccessibilityIssues();

    expect(json_decode((string) $page->script("{$reactive}[0].body"), true)['_oriel_reactive']['updated'])->toBe('items.0.product_id')
        ->and($beltDisabledIn('items.1'))->toBeTrue();

    $page->click('button[aria-label="Remove item 1"]');

    eventually(fn () => expect($page->script("{$reactive}.length"))->toBe(2));

    expect(json_decode((string) $page->script("{$reactive}[1].body"), true)['_oriel_reactive']['state']['items'])->toHaveCount(1)
        ->and($beltDisabledIn('items.0'))->toBeFalse();

    $page->assertNoJavaScriptErrors();
});

/** The statuses of the store route's live validation of a wizard step. */
const SHOP_WIZARD_STEP_CHECKS = 'window.__wiz.filter((request) => request.method === "POST" && request.url.endsWith("/shop/orders")).map((request) => request.status)';

/** Each row's unit price as drawn and whether it draws Open product. */
function shopOrderRows(mixed $page): array
{
    return (array) $page->script(<<<'JS'
        [...document.querySelectorAll('[data-slot="oriel-repeater-item"]')].map((row) => [
            row.querySelector('input:disabled').value,
            row.querySelector('[data-slot="oriel-item-actions"] button') !== null,
        ])
    JS);
}

it('passes a filled first step\'s live validation, then fills the unit price of a row present at load as its product is picked', function () {
    Customer::factory()->create(['name' => 'Grace Hopper']);
    Product::factory()->create(['name' => 'Ember Belt', 'price' => 443.68]);

    $page = withoutMotion(visit('/shop/orders/create'));
    $page->script(SHOP_WIZARD_RECORDER);
    $page->click('[data-oriel-select="customer_id"] input')
        ->type('[data-oriel-select="customer_id"] input', 'Grace')
        ->click('[role="option"] >> text="Grace Hopper"')
        ->click('[data-slot="toggle-buttons"] >> text=Processing')
        ->click('[data-slot="wizard-next"]');

    eventually(fn () => expect($page->script(SHOP_WIZARD_STEP_CHECKS))->toBe([204]));
    expect(shopOrderRows($page))->toBe([['', false]]);

    $page->click('[data-oriel-select="items.0.product_id"] input')
        ->type('[data-oriel-select="items.0.product_id"] input', 'Ember')
        ->click('[role="option"] >> text="Ember Belt"');

    eventually(fn () => expect(shopOrderRows($page)[0][0])->toBe('443.68'));

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('fills the unit price of a row added on the client, and offers Open product once a product is picked, on the create and the edit page', function () {
    Customer::factory()->create(['name' => 'Grace Hopper']);
    Product::factory()->create(['name' => 'Ember Belt', 'price' => 443.68]);
    Product::factory()->create(['name' => 'Granite Phone Mount', 'price' => 346.25]);
    $order = Order::factory()->create();
    OrderItem::factory()->create(['order_id' => $order->id]);
    $pick = function (mixed $page, string $row, string $product): void {
        $page->click("[data-oriel-select=\"{$row}.product_id\"] input")
            ->type("[data-oriel-select=\"{$row}.product_id\"] input", $product)
            ->click("[role=\"option\"] >> text=\"{$product}\"");
    };

    $create = withoutMotion(visit('/shop/orders/create'));
    $create->click('[data-oriel-select="customer_id"] input')
        ->type('[data-oriel-select="customer_id"] input', 'Grace')
        ->click('[role="option"] >> text="Grace Hopper"')
        ->click('[data-slot="toggle-buttons"] >> text=Processing')
        ->click('[data-slot="wizard-next"]')
        ->assertSee('Order Items')
        ->click('[data-slot="oriel-repeater-add"]');

    eventually(fn () => expect(shopOrderRows($create))->toHaveCount(2));
    $pick($create, 'items.1', 'Granite Phone Mount');
    eventually(fn () => expect(shopOrderRows($create)[1])->toBe(['346.25', true]));
    $create->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();

    $edit = withoutMotion(visit("/shop/orders/{$order->id}/edit"));
    $edit->click('[data-slot="oriel-repeater-add"]');

    eventually(fn () => expect(shopOrderRows($edit))->toHaveCount(2));
    expect(shopOrderRows($edit)[1])->toBe(['', false]);
    $pick($edit, 'items.1', 'Ember Belt');
    eventually(fn () => expect(shopOrderRows($edit)[1])->toBe(['443.68', true]));
    $edit->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('opens a saved row\'s product edit page in a new tab from Open product, and draws none on a blank row', function () {
    $order = Order::factory()->create();
    $item = OrderItem::factory()->create(['order_id' => $order->id]);

    $page = withoutMotion(visit("/shop/orders/{$order->id}/edit"));
    $page->script('window.__opened = []; window.open = (...args) => { window.__opened.push(args.slice(0, 2)); return null; }');
    $page->click('[data-slot="oriel-repeater-add"]');

    eventually(fn () => expect(shopOrderRows($page))->toHaveCount(2));

    expect(array_column(shopOrderRows($page), 1))->toBe([true, false]);

    $page->assertNoAccessibilityIssues()
        ->click('[data-slot="oriel-item-actions"] button');

    expect($page->script('window.__opened.filter((call) => call[0] !== undefined && call[0] !== null)'))->toBe([["/shop/products/{$item->product_id}/edit", '_blank']]);

    $page->assertNoJavaScriptErrors();
});

it('empties the items from the section header\'s Reset once confirmed, and stores nothing until saved', function () {
    $order = Order::factory()->create();
    OrderItem::factory()->count(2)->create(['order_id' => $order->id]);

    $page = withoutMotion(visit("/shop/orders/{$order->id}/edit"));

    eventually(fn () => expect($page->script('document.querySelectorAll(\'[data-slot="oriel-repeater-item"]\').length'))->toBe(2));

    $page->click('internal:role=button[name="Reset"s]')
        ->assertVisible('[role="alertdialog"]')
        ->assertSee('All existing items will be removed from the order.')
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="alert-dialog-action"]');

    eventually(fn () => expect($page->script('document.querySelectorAll(\'[data-slot="oriel-repeater-item"]\').length'))->toBe(0));

    expect($order->orderItems()->count())->toBe(2);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});
