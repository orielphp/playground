<?php

use App\Enums\OrderStatus;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Payment;
use App\Models\Shop\Product;
use App\Models\User;
use App\Support\DemoNotifiable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Fields\Repeater;

// The Shop orders resource at the envelope layer: what each page sends and what each route writes.

beforeEach(function (): void {
    Storage::fake('public');
});

/** @return array<string, mixed> The orders table's props for a query string. */
function shopOrdersTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/shop/orders'.$query)['envelope']['schema'], 'table')['props'];
}

/** One order per status, created a day apart, each with one item. */
function shopOrdersByStatus(): array
{
    return collect(OrderStatus::cases())->mapWithKeys(function (OrderStatus $status, int $day): array {
        $order = Order::factory()->create(['status' => $status, 'created_at' => now()->subDays($day), 'shipping_price' => 5]);
        OrderItem::factory()->create(['order_id' => $order->id, 'qty' => 1, 'unit_price' => 10 * ($day + 1)]);

        return [$status->value => $order->refresh()];
    })->all();
}

/** @return array<string, mixed> A valid create or update body. */
function shopOrderPayload(array $overrides = []): array
{
    [$boot, $sock] = Product::factory()->count(2)->sequence(['name' => 'Boot', 'price' => 80], ['name' => 'Sock', 'price' => 5])->create();

    return [
        'number' => 'OR-123456',
        'customer_id' => Customer::factory()->create(['name' => 'Grace Hopper'])->id,
        'status' => 'new',
        'address' => ['country' => 'GB', 'street' => '1 Harbour Road', 'city' => 'Leith', 'state' => null, 'zip' => 'EH6 6AA'],
        'notes' => '<p>Leave at the door.</p>',
        'items' => [
            ['product_id' => $boot->id, 'qty' => 2, 'unit_price' => '80.00'],
            ['product_id' => $sock->id, 'qty' => 3, 'unit_price' => '5.00'],
        ],
        ...$overrides,
    ];
}

it('lists the demo\'s columns sorted newest first, with money summaries, the order date group and the trashed and date filters', function () {
    shopOrdersByStatus();

    $table = shopOrdersTable();

    expect(array_column($table['columns'], 'key'))->toBe(['number', 'customer.name', 'status', 'total_price', 'shipping_price', 'created_at'])
        ->and(array_column($table['columns'], 'label'))->toBe(['Number', 'Customer', 'Status', 'Total price', 'Shipping cost', 'Order date'])
        ->and(array_keys(array_filter(array_column($table['columns'], 'copyable', 'key'))))->toBe(['number'])
        ->and(array_column($table['rows'], 'status'))->toBe([
            ['value' => 'New', 'color' => 'info', 'icon' => 'sparkles'],
            ['value' => 'Processing', 'color' => 'warning', 'icon' => 'refresh-cw'],
            ['value' => 'Shipped', 'color' => 'success', 'icon' => 'truck'],
            ['value' => 'Delivered', 'color' => 'success', 'icon' => 'badge-check'],
            ['value' => 'Cancelled', 'color' => 'danger', 'icon' => 'circle-x'],
        ])
        ->and($table['summaries'])->toBe([['heading' => 'Total', 'values' => ['total_price' => '$150.00', 'shipping_price' => '$25.00']]])
        ->and(array_column($table['filters'], 'name'))->toBe(['trashed', 'created_at'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['toolbarActions']))->toBe(['Delete selected']);
});

it('sums this page and all orders separately once the orders span two pages', function () {
    shopOrdersByStatus();
    $older = Order::factory()->create(['created_at' => now()->subDays(9), 'shipping_price' => 1]);
    OrderItem::factory()->create(['order_id' => $older->id, 'qty' => 1, 'unit_price' => 7]);

    expect(shopOrdersTable('?per_page=10')['summaries'])->toHaveCount(1)
        ->and(shopOrdersTable('?per_page=5')['summaries'])->toBe([
            ['heading' => 'This page', 'values' => ['total_price' => '$150.00', 'shipping_price' => '$25.00']],
            ['heading' => 'Total', 'values' => ['total_price' => '$157.00', 'shipping_price' => '$26.00']],
        ]);
});

it('groups by order date in either direction, each group with its own sums', function () {
    shopOrdersByStatus();

    $asc = shopOrdersTable('?group=created_at');
    $desc = shopOrdersTable('?group=-created_at');

    expect(array_column($asc['groupOptions'], 'label'))->toContain('Order date')
        ->and(json_encode($asc))->toContain('Order date: '.now()->subDays(4)->format('M j, Y'))
        ->and(json_encode($desc))->toContain('Order date: '.now()->format('M j, Y'));
});

it('offers the status actions each status draws, and hides the rest per row', function () {
    $orders = shopOrdersByStatus();

    $table = shopOrdersTable();
    $group = $table['recordActions'][0];
    $hidden = collect($table['rows'])->mapWithKeys(fn (array $row): array => [$row['number'] => $row['_hiddenActions']]);

    expect(array_map(fn (array $action): string => $action['props']['label'], $group['children']))->toBe(['Process', 'Ship', 'Deliver', 'Edit', 'Cancel', 'Delete'])
        ->and($hidden[$orders['new']->number])->toBe(['ship', 'deliver'])
        ->and($hidden[$orders['processing']->number])->toBe(['process', 'deliver'])
        ->and($hidden[$orders['shipped']->number])->toBe(['process', 'ship'])
        ->and($hidden[$orders['delivered']->number])->toBe(['process', 'ship', 'deliver', 'cancel'])
        ->and($hidden[$orders['cancelled']->number])->toBe(['process', 'ship', 'deliver', 'cancel'])
        ->and(collect($table['rows'])->mapWithKeys(fn (array $row): array => [$row['number'] => $row['_actionProps'] ?? []])->all())->toEqual(collect($orders)->mapWithKeys(fn (Order $order): array => [$order->number => [
            ...($order->is($orders['shipped']) ? ['cancel' => ['disabled' => true]] : []),
            'delete' => ['modal' => ['heading' => "Delete {$order->number}"]],
        ]])->all())
        ->and($group['children'][0]['props'])->not->toHaveKey('confirm')->not->toHaveKey('modal')
        ->and($group['children'][1]['props'])->toMatchArray(['modal' => ['submitLabel' => 'Ship', 'slideOver' => true]])
        ->and($group['children'][2]['props'])->toMatchArray(['confirm' => true, 'modal' => ['heading' => 'Deliver', 'description' => 'Are you sure you would like to do this?', 'submitLabel' => 'Confirm', 'cancelLabel' => 'Cancel', 'icon' => 'triangle-alert']])
        ->and($group['children'][4]['props'])->toMatchArray(['confirm' => true, 'modal' => ['heading' => 'Cancel', 'description' => 'Are you sure you would like to do this?', 'submitLabel' => 'Confirm', 'cancelLabel' => 'Cancel', 'icon' => 'triangle-alert']]);
});

it('processes only a new order, with the demo\'s toast', function () {
    $orders = shopOrdersByStatus();

    $this->post("/shop/orders/_oriel/call/process/{$orders['new']->id}")->assertRedirect()->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Order is now processing');
    $this->postJson("/shop/orders/_oriel/call/process/{$orders['shipped']->id}")->assertNotFound();

    expect($orders['new']->fresh()->status)->toBe(OrderStatus::Processing)
        ->and($orders['shipped']->fresh()->status)->toBe(OrderStatus::Shipped);
});

it('ships a processing order with its notes, and says so when the second footer button also notifies', function () {
    $orders = shopOrdersByStatus();
    $other = Order::factory()->create(['status' => OrderStatus::Processing, 'notes' => '<p>Kept</p>']);

    $this->post("/shop/orders/_oriel/call/ship/{$orders['processing']->id}", ['notes' => 'Fragile'])->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Order shipped');
    // The footer's second submit seals ['notify' => true] to Ship's call, as its modal draws it.
    $notify = SealedArguments::seal('post /shop/orders/_oriel/call/ship/{key}', ['notify' => true], 'Ship');
    $this->post("/shop/orders/_oriel/call/ship/{$other->id}", ['notes' => '', SealedArguments::REQUEST_KEY => $notify])->assertRedirect();

    // The demo writes the shipping notes over the order's notes, a blank one included.
    expect($orders['processing']->fresh()->only('status', 'notes'))->toBe(['status' => OrderStatus::Shipped, 'notes' => 'Fragile'])
        ->and($other->fresh()->only('status', 'notes'))->toBe(['status' => OrderStatus::Shipped, 'notes' => null])
        ->and(collect(session('oriel::notifications'))->last()['title'])->toBe('Order shipped & customer notified');

    $this->postJson("/shop/orders/_oriel/call/ship/{$orders['new']->id}")->assertNotFound();
});

it('delivers only a shipped order, and cancels only a new or processing one', function () {
    $orders = shopOrdersByStatus();

    $this->post("/shop/orders/_oriel/call/deliver/{$orders['shipped']->id}")->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Order marked as delivered');
    $this->postJson("/shop/orders/_oriel/call/deliver/{$orders['processing']->id}")->assertNotFound();
    $this->post("/shop/orders/_oriel/call/cancel/{$orders['new']->id}")->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Order cancelled' && end($toasts)['status'] === 'danger');
    $this->post("/shop/orders/_oriel/call/cancel/{$orders['processing']->id}");
    $this->postJson("/shop/orders/_oriel/call/cancel/{$orders['delivered']->id}")->assertNotFound();

    expect(Order::query()->orderBy('id')->pluck('status')->all())->toBe([OrderStatus::Cancelled, OrderStatus::Cancelled, OrderStatus::Delivered, OrderStatus::Delivered, OrderStatus::Cancelled]);
});

it('draws the wizard on create, its two steps holding the demo\'s fields', function () {
    $wizard = findFirstNodeOfType(shopProps('/shop/orders/create')['envelope']['schema'], 'wizard');

    expect(array_map(fn (array $step): string => $step['props']['label'], $wizard['children']))->toBe(['Order Details', 'Order Items'])
        ->and(shopFieldNames($wizard['children'][0]))->toBe(['number', 'customer_id', 'name', 'email', 'phone', 'status', 'address.country', 'address.street', 'address.city', 'address.state', 'address.zip', 'notes'])
        ->and(shopFieldNames($wizard['children'][1]))->toContain('items', 'items.*.product_id', 'items.*.qty', 'items.*.unit_price')
        ->and(json_encode($wizard))->toContain('Open product')->not->toContain('"Reset"')
        ->and(findFirstNodeOfType($wizard, 'text-input')['props'])->toMatchArray(['disabled' => true])
        ->and(findFirstNodeOfType($wizard, 'text-input')['props']['value'] ?? findFirstNodeOfType($wizard, 'text-input')['props']['default'] ?? '')->toMatch('/^OR-\d{6}$/');
});

it('refuses the first step without a customer or a status, and passes it once both are given', function () {
    $step = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'number,customer_id,status,address.country,address.street,address.city,address.state,address.zip,notes'];

    $this->withHeaders($step)->postJson('/shop/orders', ['number' => 'OR-111111'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['customer_id', 'status'])
        ->assertJsonMissingValidationErrors(['items']);

    $this->withHeaders($step)->postJson('/shop/orders', ['number' => 'OR-111111', 'customer_id' => Customer::factory()->create()->id, 'status' => 'new'])
        ->assertNoContent()
        ->assertHeader('Precognition', 'true')
        ->assertHeader('Precognition-Success', 'true');

    expect(Order::query()->count())->toBe(0);
});

it('creates an order with its items, address and derived total, and sends the new order notification', function () {
    $reader = User::factory()->create(['email' => DemoNotifiable::EMAIL]);

    $this->post('/shop/orders', shopOrderPayload())->assertRedirect();

    $order = Order::query()->sole();

    expect($order->only('number', 'status'))->toBe(['number' => 'OR-123456', 'status' => OrderStatus::New])
        ->and((float) $order->total_price)->toBe(175.0)
        ->and($order->orderItems()->orderBy('sort')->get(['qty', 'unit_price'])->toArray())->toEqual([['qty' => 2, 'unit_price' => 80], ['qty' => 3, 'unit_price' => 5]])
        ->and($order->address->only('street', 'city'))->toBe(['street' => '1 Harbour Road', 'city' => 'Leith'])
        ->and($reader->notifications()->sole()->data)->toMatchArray(['title' => 'New order', 'body' => 'Grace Hopper ordered 2 products.'])
        ->and($reader->notifications()->sole()->data['actions'])->toBe([
            ['type' => 'action', 'props' => ['label' => 'View', 'url' => "/shop/orders/{$order->id}/edit", 'variant' => 'link']],
        ]);
});

it('refuses an order without items, with a repeated product, or with a taken number', function () {
    Order::factory()->create(['number' => 'OR-999999']);
    $payload = shopOrderPayload();

    $this->post('/shop/orders', [...$payload, 'items' => []])->assertSessionHasErrors('items');
    $this->post('/shop/orders', [...$payload, 'items' => [$payload['items'][0], $payload['items'][0]]])->assertSessionHasErrors('items.1.product_id');
    $this->post('/shop/orders', [...$payload, 'number' => 'OR-999999'])->assertSessionHasErrors('number');

    expect(Order::query()->count())->toBe(1);
});

it('recomputes the total when an item is edited, added or removed on the edit page', function () {
    $this->post('/shop/orders', shopOrderPayload());
    $order = Order::query()->sole();
    $items = $order->orderItems()->orderBy('sort')->get();
    $payload = shopOrderPayload(['number' => 'OR-123456', 'customer_id' => $order->customer_id]);

    $this->put("/shop/orders/{$order->id}", [...$payload, 'items' => [
        [Repeater::RECORD_KEY => $items[0]->id, 'product_id' => $items[0]->product_id, 'qty' => 1, 'unit_price' => '80.00'],
    ]])->assertRedirect()->assertSessionHasNoErrors();

    expect((float) $order->fresh()->total_price)->toBe(80.0)
        ->and($order->orderItems()->count())->toBe(1);
});

it('sets a picked product\'s unit price in its own row at once', function () {
    $boot = Product::factory()->create(['price' => 80]);
    $sock = Product::factory()->create(['price' => 5]);

    $response = $this->postJson('/shop/orders/create/_oriel/reactive', [
        Page::REACTIVE_KEY => [
            'state' => ['items' => [['product_id' => $boot->id, 'qty' => 1, 'unit_price' => '80.00'], ['product_id' => $sock->id, 'qty' => 1, 'unit_price' => null]]],
            'updated' => 'items.1.product_id',
            Page::REACTIVE_FORM_KEY => '/shop/orders',
        ],
    ], ['X-Inertia' => 'true'])->assertOk();

    $schema = $response->json('props.envelope.schema');

    expect(findFirstNodeOfType($schema, 'form')['props']['reactiveWrites'])->toBe(['items.1.unit_price'])
        ->and(findFirstNodeNamed($schema, 'text-input', 'items.1.unit_price')['props']['default'])->toBe('5.00')
        ->and(findFirstNodeNamed($schema, 'text-input', 'items.0.unit_price')['props']['default'])->toBe('80.00');
});

it('greys out in each drawn row the products the other rows hold', function () {
    $this->post('/shop/orders', shopOrderPayload());
    $order = Order::query()->sole();
    [$boot, $sock] = $order->orderItems()->orderBy('sort')->pluck('product_id')->all();

    $schema = shopProps("/shop/orders/{$order->id}/edit")['envelope']['schema'];
    $disabled = fn (string $name): array => array_values(array_map(fn (array $option): mixed => $option['value'], array_filter(findFirstNodeNamed($schema, 'select', $name)['props']['options'], fn (array $option): bool => $option['disabled'] ?? false)));

    expect($disabled('items.0.product_id'))->toBe([$sock])
        ->and($disabled('items.1.product_id'))->toBe([$boot]);
});

it('draws the edit page\'s header actions, the aside timestamps and the payments manager below the form', function () {
    // A year before 29 February does not read "1 year ago", so the clock is pinned.
    $this->travelTo('2026-11-18 12:00:00');
    $order = Order::factory()->create(['number' => 'OR-424242', 'created_at' => now()->subYear(), 'updated_at' => now()->subMonths(4)]);
    Payment::factory()->create(['order_id' => $order->id, 'amount' => '1717.92', 'currency' => 'BRL', 'provider' => 'paypal']);

    $props = shopProps("/shop/orders/{$order->id}/edit");
    $payments = shopManager("/shop/orders/{$order->id}/edit", 'payments')[0]['props'];

    expect(json_encode($props['envelope']['schema']))->toContain('Replicate OR-424242')->toContain('Delete OR-424242')
        ->and(json_encode($props['envelope']['schema']))->toContain('1 year ago')->toContain('4 months ago')
        ->and(array_column($payments['columns'], 'key'))->toBe(['reference', 'amount', 'provider', 'method'])
        ->and($payments['rows'][0])->toMatchArray(['amount' => 'R$1,717.92', 'provider' => 'Paypal'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $payments['headerActions']))->toBe(['New payment'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $payments['recordActions']))->toBe(['Edit', 'Delete'])
        ->and($payments['rows'][0]['_recordAction'])->toBe('edit')
        ->and($payments['pagination']['pageOptions'])->toBe([5, 10, 25, 50]);
});

it('replicates an order, trashed or not, under the demo\'s new number as new, and creates, edits and deletes its payments', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00'));
    $order = Order::factory()->create(['status' => OrderStatus::Delivered]);
    $order->delete();

    $this->post("/shop/orders/{$order->id}/edit/_oriel/call/replicate")->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Replicated');
    $copy = Order::query()->whereKeyNot($order->id)->sole();

    expect($copy->status)->toBe(OrderStatus::New)
        ->and($copy->number)->toMatch('/^OR-20261126-[0-9A-F]{5}$/')
        ->and($copy->customer_id)->toBe($order->customer_id);

    $order->restore();

    $this->post("/shop/orders/{$order->id}/payments", ['reference' => 'PAY-1', 'amount' => '10.50', 'currency' => 'EUR', 'provider' => 'stripe', 'method' => 'apple_pay'])->assertRedirect();
    $payment = $order->payments()->sole();
    $this->put("/shop/orders/{$order->id}/payments/{$payment->id}", ['reference' => 'PAY-2', 'amount' => '11.00', 'currency' => 'EUR', 'provider' => 'paypal', 'method' => 'paypal'])->assertRedirect();

    expect($payment->fresh()->only('reference', 'provider'))->toBe(['reference' => 'PAY-2', 'provider' => 'paypal']);

    $this->delete("/shop/orders/{$order->id}/payments/{$payment->id}")->assertRedirect();

    expect($order->payments()->count())->toBe(0);
});

it('soft deletes an order, lists it under the trashed filter, restores it and force deletes it', function () {
    $order = Order::factory()->create();

    $this->delete("/shop/orders/{$order->id}")->assertRedirect();

    expect(shopOrdersTable()['rows'] ?? [])->toBe([])
        ->and(array_column(shopOrdersTable('?filter[trashed][value]=0')['rows'], 'number'))->toBe([$order->number]);

    $edit = json_encode(shopProps("/shop/orders/{$order->id}/edit")['envelope']['schema']);
    expect($edit)->toContain('Restore')->toContain('Force delete');

    $this->put("/shop/orders/{$order->id}/restore")->assertRedirect();
    expect($order->fresh()->trashed())->toBeFalse();

    $order->delete();
    $this->delete("/shop/orders/{$order->id}/force")->assertRedirect();
    expect(Order::withTrashed()->count())->toBe(0);
});

it('finds an order by number or customer in global search, with the customer detail, blank for a guest', function () {
    $order = Order::factory()->create(['number' => 'OR-777001', 'customer_id' => Customer::factory()->create(['name' => 'Zelda Quill'])->id]);
    Order::factory()->create(['number' => 'OR-777002', 'customer_id' => null]);

    $orders = fn (string $term): array => collect($this->getJson('/oriel/search?search='.$term)->assertOk()->json('groups'))->firstWhere('label', 'Orders')['results'] ?? [];

    expect(array_map(fn (array $result): array => [$result['title'], $result['details'] ?? null, $result['url']], $orders('OR-7770')))->toBe([
        ['OR-777001', ['Customer' => 'Zelda Quill'], "/shop/orders/{$order->id}/edit"],
        ['OR-777002', ['Customer' => ''], '/shop/orders/'.($order->id + 1).'/edit'],
    ])
        ->and(array_column($orders('Zelda'), 'title'))->toBe(['OR-777001']);
});

it('answers Open product per row with the row\'s product edit page, hidden on a blank row, and resets the items from the section header', function () {
    $product = Product::factory()->create(['name' => 'Boot', 'price' => 80]);
    $order = Order::factory()->create();
    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'qty' => 1]);
    $state = ['items' => [['product_id' => $product->id, 'qty' => 1, 'unit_price' => '80.00'], ['product_id' => null, 'qty' => 1, 'unit_price' => null]]];
    $reactive = fn (array $call = []): array => $this->postJson("/shop/orders/{$order->id}/edit/_oriel/reactive", [
        Page::REACTIVE_KEY => ['state' => $state, 'updated' => null, Page::REACTIVE_FORM_KEY => "/shop/orders/{$order->id}", ...$call],
    ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');

    $flat = fn (array $call = []): array => collect($reactive($call))->dot()->filter(fn (mixed $value, string $key): bool => (bool) preg_match('/itemActions|writesState|reactiveWrites/', $key) && ! str_contains($key, '.template.'))
        ->mapWithKeys(fn (mixed $value, string $key): array => [(string) preg_replace('/^.*\.((?:children|after-header)\.\d+\.props\..*)$/', '$1', $key) => $value])
        ->all();

    expect($flat())->toBe([
        'after-header.0.props.writesState' => 'reset',
        'children.0.props.itemActions.open_product.url' => "/shop/products/{$product->id}/edit",
        'children.1.props.itemActions.open_product.hidden' => true,
    ])
        ->and($flat(['call' => ['action' => 'reset']]))->toBe(['children.1.props.reactiveWrites.0' => 'items', 'after-header.0.props.writesState' => 'reset']);
});

it('refuses a forged Reset on an order the reader may not update', function () {
    $order = Order::factory()->create();
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->actingAs(User::factory()->create())->postJson("/shop/orders/{$order->id}/edit/_oriel/reactive", [
        Page::REACTIVE_KEY => ['state' => ['items' => [['product_id' => null, 'qty' => 1, 'unit_price' => null]]], 'updated' => null, Page::REACTIVE_FORM_KEY => "/shop/orders/{$order->id}", 'call' => ['action' => 'reset']],
    ], ['X-Inertia' => 'true'])->assertForbidden();
});

it('refuses an item the browser posted without a unit price', function () {
    $payload = shopOrderPayload();
    $payload['items'][0]['unit_price'] = '';

    $this->post('/shop/orders', $payload)->assertSessionHasErrors('items.0.unit_price');

    expect(Order::query()->count())->toBe(0);
});

it('draws an item\'s unit price with its cents, as the demo does, and its item action as an icon button, so the row fits its card', function () {
    $product = Product::factory()->create(['price' => 149]);
    $order = Order::factory()->create();
    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'qty' => 1, 'unit_price' => 149]);

    $schema = shopProps("/shop/orders/{$order->id}/edit")['envelope']['schema'];
    $actions = collect(json_decode(json_encode($schema), true))->dot()->filter(fn (mixed $value, string $key): bool => str_ends_with($key, '.variant') && $value === 'iconButton');

    expect(json_encode($schema))->toContain('"149.00"')
        ->and($actions)->toHaveCount(1);
});

it('stacks the orders list and the payments table into label and value blocks on a phone', function () {
    $order = Order::factory()->create();

    expect(shopOrdersTable()['stackedOnMobile'] ?? null)->toBeTrue()
        ->and(shopProps("/shop/orders/{$order->id}/edit")['regions']['payments'][0]['props']['stackedOnMobile'] ?? null)->toBeTrue();
});

it('reads the product list once for every item of the edit page and links each item without a lookup', function () {
    $this->post('/shop/orders', shopOrderPayload());
    $order = Order::query()->sole();

    $queries = queriesDuring(fn () => $this->get("/shop/orders/{$order->id}/edit")->assertOk());

    expect(array_filter(queriesOn($queries, 'shop_products'), fn (string $sql): bool => str_starts_with($sql, 'select "name", "id"')))->toHaveCount(1)
        ->and(array_filter(queriesOn($queries, 'shop_products'), fn (string $sql): bool => str_contains($sql, '"id" = ?')))->toBe([]);
});

it('counts the stats over the table\'s tab', function () {
    Order::factory()->create(['status' => OrderStatus::New, 'total_price' => 10]);
    Order::factory()->create(['status' => OrderStatus::Shipped, 'total_price' => 30]);

    $stats = fn (string $query): array => array_map(fn (array $stat): mixed => $stat['props']['value'], shopHeaderWidgetsAfterTableVisit('/shop/orders'.$query));

    expect($stats(''))->toBe([2, 1, '$20.00'])
        ->and($stats('?tab=shipped'))->toBe([1, 0, '$30.00']);
});

// D34: the New order page asks viewAny of the customers and products its selects read (CreateOrder::canAccess()), and every route bound to that page answers 403 with it, the store included. The other pages of the resource are not its business.

/** @return array<string, array{0: string, 1: string}> */
function createOrderPageRoutes(): array
{
    return [
        'page' => ['get', '/shop/orders/create'],
        'store' => ['post', '/shop/orders'],
        'call route' => ['post', '/shop/orders/create/_oriel/call/anything'],
        'reactive' => ['post', '/shop/orders/create/_oriel/reactive'],
    ];
}

it('answers 403 on the New order page and on each route bound to it for a reader refused the customers or the products, and stores nothing', function (string $model, string $method, string $url) {
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments[0] === $model ? false : null);

    $this->json($method, $url, shopOrderPayload())->assertForbidden();

    expect(Order::query()->count())->toBe(0);
})->with(function (): iterable {
    foreach ([Customer::class, Product::class] as $model) {
        foreach (createOrderPageRoutes() as $name => [$method, $url]) {
            yield class_basename($model).' '.$name => [$model, $method, $url];
        }
    }
});

it('lets an allowed reader store the order, and leaves the edit page open to a reader the New order page refuses', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/shop/orders/create')->assertOk();
    $this->post('/shop/orders', shopOrderPayload())->assertRedirect();

    $order = Order::query()->sole();
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments[0] === Customer::class ? false : null);

    $this->get("/shop/orders/{$order->id}/edit")->assertOk();
});
