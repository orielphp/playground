<?php

use App\Enums\OrderStatus;
use App\Models\Shop\Address;
use App\Models\Shop\Brand;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\Payment;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

// The Shop's own table routes answer the refusals ADR-0155 gives the routes `routes()` registers:
// `viewAny` first, then each write's own ability. Each case checks nothing was written.

/** @return array<string, array{0: string, 1: string, 2: Closure(): array<string, mixed>}> */
function shopTableRoutes(): array
{
    return [
        'product visibility' => ['post', '/shop/products/_oriel/call/toggle_visibility/{product}', fn (): array => []],
        'product price' => ['post', '/shop/products/_oriel/call/adjust_price/{product}', fn (): array => ['price' => '1.00']],
        'product stock' => ['post', '/shop/products/_oriel/call/adjust_stock/{product}', fn (): array => ['qty' => 1]],
        'product bulk visibility' => ['post', '/shop/products/_oriel/call/toggle_visibility?bulk=1', fn (): array => ['mode' => 'all', 'is_visible' => '0']],
        'product delete' => ['post', '/shop/products/_oriel/call/delete/{product}', fn (): array => []],
        'product editor attachment' => ['post', '/shop/products/attachments', fn (): array => ['file' => UploadedFile::fake()->image('inline.png')]],
        'product bulk delete' => ['post', '/shop/products/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'brand visibility' => ['post', '/shop/brands/_oriel/call/toggle_visibility/{brand}', fn (): array => []],
        'brand reorder' => ['post', '/shop/brands/reorder', fn (): array => ['keys' => []]],
        'brand bulk delete' => ['post', '/shop/brands/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'category visibility' => ['post', '/shop/categories/_oriel/call/toggle_visibility/{category}', fn (): array => []],
        'category bulk delete' => ['post', '/shop/categories/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'order process' => ['post', '/shop/orders/_oriel/call/process/{order}', fn (): array => []],
        'order ship' => ['post', '/shop/orders/_oriel/call/ship/{processing}', fn (): array => ['notes' => 'Refused']],
        'order deliver' => ['post', '/shop/orders/_oriel/call/deliver/{shipped}', fn (): array => []],
        'order cancel' => ['post', '/shop/orders/_oriel/call/cancel/{order}', fn (): array => []],
        'order replicate' => ['post', '/shop/orders/{order}/edit/_oriel/call/replicate', fn (): array => []],
        'order tab badges' => ['get', '/shop/orders/_oriel/tab-badges/orders', fn (): array => []],
        'order delete' => ['post', '/shop/orders/_oriel/call/delete/{order}', fn (): array => []],
        'order bulk delete' => ['post', '/shop/orders/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'customer email' => ['post', '/shop/customers/_oriel/call/send_email/{customer}', fn (): array => ['subject' => 'Hi', 'body' => '<p>Hi</p>']],
        'customer edit email' => ['post', '/shop/customers/{customer}/edit/_oriel/call/send_email', fn (): array => ['subject' => 'Hi', 'body' => '<p>Hi</p>']],
        'customer bulk delete' => ['post', '/shop/customers/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
    ];
}

/** @return array{product: Product, brand: Brand, category: ProductCategory, order: Order, processing: Order, shipped: Order, customer: Customer, snapshot: Closure(): array<string, mixed>} */
function shopAuthorizationRecords(): array
{
    $brand = Brand::factory()->create(['is_visible' => true, 'sort' => 1]);
    $category = ProductCategory::factory()->create(['is_visible' => true]);
    $product = Product::factory()->create(['brand_id' => $brand->id, 'is_visible' => true, 'price' => 50, 'qty' => 9]);
    $order = Order::factory()->create(['status' => OrderStatus::New]);

    return [
        'product' => $product,
        'brand' => $brand,
        'category' => $category,
        'order' => $order,
        'processing' => Order::factory()->create(['status' => OrderStatus::Processing, 'customer_id' => $order->customer_id]),
        'shipped' => Order::factory()->create(['status' => OrderStatus::Shipped, 'customer_id' => $order->customer_id]),
        'customer' => $order->customer,
        'snapshot' => fn (): array => [
            Order::withTrashed()->get(['id', 'number', 'status', 'notes', 'deleted_at'])->toArray(),
            Customer::withTrashed()->get(['id', 'name', 'deleted_at'])->toArray(),
            Product::query()->get(['id', 'is_visible', 'price', 'qty'])->toArray(),
            Brand::query()->get(['id', 'is_visible', 'sort'])->toArray(),
            ProductCategory::query()->get(['id', 'is_visible'])->toArray(),
        ],
    ];
}

function shopRouteUrl(string $url, array $records): string
{
    return strtr($url, ['{product}' => $records['product']->id, '{brand}' => $records['brand']->id, '{category}' => $records['category']->id, '{order}' => $records['order']->id, '{processing}' => $records['processing']->id, '{shipped}' => $records['shipped']->id, '{customer}' => $records['customer']->id]);
}

it('answers 403 on every table route for a reader viewAny refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = shopAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);

    $this->json($method, shopRouteUrl($url, $records), $body())->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(shopTableRoutes());

it('answers 403 on each row write for a reader update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = shopAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->json($method, shopRouteUrl($url, $records), $body())->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_intersect_key(shopTableRoutes(), array_flip(['product visibility', 'product price', 'product stock', 'brand visibility', 'category visibility', 'order process', 'order ship', 'order deliver', 'order cancel', 'customer email', 'customer edit email'])));

// Code review P1-06: a bulk write asks update of each selected record through authorizeIndividualRecords(), as v5 does, so a refused record is left out of the write rather than the whole request answering 403.
it('leaves out of a bulk write every record update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = shopAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->json($method, shopRouteUrl($url, $records), $body())->assertRedirect();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_intersect_key(shopTableRoutes(), array_flip(['product bulk visibility'])));

it('hides the order replicate preset from a reader replicate refuses, as v5 does, and refuses its call with 403, copying nothing', function () {
    $records = shopAuthorizationRecords();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'replicate' ? false : null);

    expect(json_encode(shopProps(shopRouteUrl('/shop/orders/{order}/edit', $records))['envelope']['schema']))->not->toContain('Replicate');

    $this->postJson(shopRouteUrl('/shop/orders/{order}/edit/_oriel/call/replicate', $records))->assertForbidden();

    expect(Order::query()->count())->toBe(3);
});

it('answers 403 on each row delete for a reader delete refuses, and deletes nothing', function (string $method, string $url, Closure $body) {
    $records = shopAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'delete' ? false : null);

    $this->json($method, shopRouteUrl($url, $records), $body())->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_intersect_key(shopTableRoutes(), array_flip(['product delete', 'order delete'])));

it('answers 403 on each bulk delete for a reader deleteAny refuses, and deletes nothing', function (string $method, string $url, Closure $body) {
    $records = shopAuthorizationRecords();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'deleteAny' ? false : null);

    $this->json($method, shopRouteUrl($url, $records), $body())->assertForbidden();

    expect([Product::query()->count(), Brand::query()->count(), ProductCategory::query()->count(), Order::query()->count(), Customer::query()->count()])->toBe([1, 1, 1, 3, 1]);
})->with(array_intersect_key(shopTableRoutes(), array_flip(['product bulk delete', 'brand bulk delete', 'category bulk delete', 'order bulk delete', 'customer bulk delete'])));

it('answers 403 on the resource routes for the ability each asks, and writes nothing', function (string $ability, string $method, string $url) {
    $records = shopAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === $ability ? false : null);

    $this->json($method, shopRouteUrl($url, $records), ['name' => 'Refused'])->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with([
    'product create' => ['create', 'post', '/shop/products'],
    'product update' => ['update', 'put', '/shop/products/{product}'],
    'product delete' => ['delete', 'delete', '/shop/products/{product}'],
    'brand create' => ['create', 'post', '/shop/brands'],
    'brand update' => ['update', 'put', '/shop/brands/{brand}'],
    'brand delete' => ['delete', 'delete', '/shop/brands/{brand}'],
    'category create' => ['create', 'post', '/shop/categories'],
    'category update' => ['update', 'put', '/shop/categories/{category}'],
    'category delete' => ['delete', 'delete', '/shop/categories/{category}'],
    'order create' => ['create', 'post', '/shop/orders'],
    'order update' => ['update', 'put', '/shop/orders/{order}'],
    'order delete' => ['delete', 'delete', '/shop/orders/{order}'],
    'order payment create' => ['update', 'post', '/shop/orders/{order}/payments'],
    'customer create' => ['create', 'post', '/shop/customers'],
    'customer update' => ['update', 'put', '/shop/customers/{customer}'],
    'customer delete' => ['delete', 'delete', '/shop/customers/{customer}'],
    'customer address create' => ['update', 'post', '/shop/customers/{customer}/addresses'],
    'customer payment create' => ['update', 'post', '/shop/customers/{customer}/payments'],
]);

it('answers 403 on restore and force delete for the ability each asks, on a trashed order and customer', function (string $ability, string $method, string $url) {
    $records = shopAuthorizationRecords();
    $records['order']->delete();
    $records['customer']->delete();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === $ability ? false : null);

    $this->json($method, shopRouteUrl($url, $records))->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with([
    'order restore' => ['restore', 'put', '/shop/orders/{order}/restore'],
    'order force delete' => ['forceDelete', 'delete', '/shop/orders/{order}/force'],
    'customer restore' => ['restore', 'put', '/shop/customers/{customer}/restore'],
    'customer force delete' => ['forceDelete', 'delete', '/shop/customers/{customer}/force'],
]);

it('lets an allowed reader through every table route', function () {
    $records = shopAuthorizationRecords();
    $this->actingAs(User::factory()->create());

    $this->post(shopRouteUrl('/shop/products/_oriel/call/toggle_visibility/{product}', $records))->assertRedirect();
    $this->post(shopRouteUrl('/shop/brands/_oriel/call/toggle_visibility/{brand}', $records))->assertRedirect();
    $this->post(shopRouteUrl('/shop/categories/_oriel/call/toggle_visibility/{category}', $records))->assertRedirect();

    expect([$records['product']->fresh()->is_visible, $records['brand']->fresh()->is_visible, $records['category']->fresh()->is_visible])->toBe([false, false, false]);
});

it('answers 403 on every route the orders and customers list pages own for a reader viewAny refuses, and lets an allowed reader past the gate', function (string $method, string $url) {
    $records = shopAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    $refuse = true;
    Gate::before(function (User $user, string $ability) use (&$refuse): ?bool {
        return $ability === 'viewAny' && $refuse ? false : null;
    });

    $this->json($method, $url, ['name' => 'Refused'])->assertForbidden();
    expect(($records['snapshot'])())->toBe($before);

    $refuse = false;
    expect($this->json($method, $url)->status())->not->toBe(403);
})->with([
    'orders list' => ['get', '/shop/orders'],
    'orders reactive' => ['post', '/shop/orders/_oriel/reactive'],
    'orders columns' => ['post', '/shop/orders/_oriel/columns/orders'],
    'orders tab badges' => ['get', '/shop/orders/_oriel/tab-badges/orders'],
    'orders options' => ['get', '/shop/orders/options/customer_id'],
    'orders create option' => ['post', '/shop/orders/options/customer_id'],
    'orders export' => ['post', '/shop/orders/export/export'],
    'orders import' => ['post', '/shop/orders/import/import'],
    'orders import upload' => ['post', '/shop/orders/import/import/upload'],
    'orders import example' => ['get', '/shop/orders/import/import/example'],
    'customers list' => ['get', '/shop/customers'],
    'customers reactive' => ['post', '/shop/customers/_oriel/reactive'],
    'customers columns' => ['post', '/shop/customers/_oriel/columns/customers'],
    'customers options' => ['get', '/shop/customers/options/name'],
    'customers export' => ['post', '/shop/customers/export/export'],
    'customers import' => ['post', '/shop/customers/import/import'],
    'customers import example' => ['get', '/shop/customers/import/import/example'],
]);

it('answers 403 on every payment and address manager route for a reader the owner\'s update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = shopAuthorizationRecords();
    $payment = Payment::factory()->create(['order_id' => $records['order']->id]);
    $address = Address::factory()->create();
    $spare = Address::factory()->create();
    $records['customer']->addresses()->attach($address);
    $snapshot = fn (): array => [($records['snapshot'])(), Payment::query()->get()->toArray(), Address::query()->get()->toArray(), $records['customer']->addresses()->pluck('id')->all()];
    $before = $snapshot();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $url = strtr(shopRouteUrl($url, $records), ['{payment}' => $payment->id, '{address}' => $address->id, '{spare}' => $spare->id]);
    $this->json($method, $url, $body())->assertForbidden();

    expect($snapshot())->toBe($before);
})->with([
    'payment update' => ['put', '/shop/orders/{order}/payments/{payment}', fn (): array => ['reference' => 'X', 'amount' => '1', 'currency' => 'EUR', 'provider' => 'stripe', 'method' => 'paypal']],
    'payment delete' => ['delete', '/shop/orders/{order}/payments/{payment}', fn (): array => []],
    'payment bulk delete' => ['post', '/shop/orders/{order}/payments/bulk-destroy', fn (): array => ['mode' => 'all']],
    'customer payment update' => ['put', '/shop/customers/{customer}/payments/{payment}', fn (): array => ['reference' => 'X', 'amount' => '1', 'currency' => 'EUR', 'provider' => 'stripe', 'method' => 'paypal']],
    'customer payment delete' => ['delete', '/shop/customers/{customer}/payments/{payment}', fn (): array => []],
    'customer payment bulk delete' => ['post', '/shop/customers/{customer}/payments/bulk-destroy', fn (): array => ['mode' => 'all']],
    'address update' => ['put', '/shop/customers/{customer}/addresses/{address}', fn (): array => ['street' => 'X']],
    'address delete' => ['delete', '/shop/customers/{customer}/addresses/{address}', fn (): array => []],
    'address detach' => ['delete', '/shop/customers/{customer}/addresses/{address}/detach', fn (): array => []],
    'address attach' => ['post', '/shop/customers/{customer}/addresses/attach', fn (): array => ['recordId' => '{spare}']],
    'address bulk detach' => ['post', '/shop/customers/{customer}/addresses/bulk-detach', fn (): array => ['mode' => 'all']],
    'address bulk delete' => ['post', '/shop/customers/{customer}/addresses/bulk-destroy', fn (): array => ['mode' => 'all']],
]);

it('lets an allowed reader through every order and customer table route', function () {
    $records = shopAuthorizationRecords();
    $this->actingAs(User::factory()->create());

    $this->post(shopRouteUrl('/shop/orders/_oriel/call/process/{order}', $records))->assertRedirect();
    $this->post(shopRouteUrl('/shop/orders/_oriel/call/ship/{processing}', $records))->assertRedirect();
    $this->post(shopRouteUrl('/shop/orders/_oriel/call/deliver/{shipped}', $records))->assertRedirect();
    $this->post(shopRouteUrl('/shop/orders/_oriel/call/cancel/{processing}', $records))->assertNotFound();
    $this->post(shopRouteUrl('/shop/orders/{order}/edit/_oriel/call/replicate', $records))->assertRedirect();
    $this->post(shopRouteUrl('/shop/customers/_oriel/call/send_email/{customer}', $records), ['subject' => 'Hi', 'body' => '<p>Hi</p>'])->assertRedirect();
    $this->post(shopRouteUrl('/shop/customers/{customer}/edit/_oriel/call/send_email', $records), ['subject' => 'Hi', 'body' => '<p>Hi</p>'])->assertRedirect();
    $this->getJson('/shop/orders/_oriel/tab-badges/orders')->assertOk();

    expect([$records['order']->fresh()->status, $records['processing']->fresh()->status, $records['shipped']->fresh()->status, Order::query()->count()])
        ->toBe([OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered, 4]);

    $this->post('/shop/orders/_oriel/call/deleteBulk?bulk=1', ['mode' => 'all'])->assertRedirect();
    $this->post('/shop/customers/_oriel/call/deleteBulk?bulk=1', ['mode' => 'all'])->assertRedirect();

    expect([Order::query()->count(), Customer::query()->count()])->toBe([0, 0]);
});

it('refuses each status action forged against an order in the wrong status as a missing action, the shipped order\'s disabled Cancel included', function (string $action, OrderStatus $status) {
    $order = Order::factory()->create(['status' => $status]);

    $this->postJson("/shop/orders/_oriel/call/{$action}/{$order->id}")->assertNotFound();

    expect($order->fresh()->status)->toBe($status);
})->with([
    'process a delivered order' => ['process', OrderStatus::Delivered],
    'process a processing order' => ['process', OrderStatus::Processing],
    'ship a shipped order' => ['ship', OrderStatus::Shipped],
    'ship a cancelled order' => ['ship', OrderStatus::Cancelled],
    'deliver a new order' => ['deliver', OrderStatus::New],
    'deliver a delivered order' => ['deliver', OrderStatus::Delivered],
    'cancel a shipped order' => ['cancel', OrderStatus::Shipped],
    'cancel a cancelled order' => ['cancel', OrderStatus::Cancelled],
]);

it('runs the status actions and send email on a trashed record, as the trashed filter and edit page offer them', function () {
    $order = Order::factory()->create(['status' => OrderStatus::New]);
    $customer = $order->customer;
    $order->delete();
    $customer->delete();

    // The row is found under the trashed filter the reader set, which the drawn call url carries.
    $drawn = '/shop/orders/_oriel/call/process/{key}?filter%5Btrashed%5D%5Bvalue%5D=0';
    expect(json_encode(shopProps('/shop/orders?filter[trashed][value]=0')['envelope']['schema'], JSON_UNESCAPED_SLASHES))->toContain('"action":"'.$drawn.'"');
    $this->post("/shop/orders/_oriel/call/process/{$order->id}")->assertNotFound();
    $this->post(str_replace('{key}', (string) $order->id, $drawn))->assertRedirect();
    $this->post("/shop/customers/_oriel/call/send_email/{$customer->id}", ['subject' => 'Hi', 'body' => '<p>Hi</p>'])->assertNotFound();
    $this->post("/shop/customers/_oriel/call/send_email/{$customer->id}?filter%5Btrashed%5D%5Bvalue%5D=0", ['subject' => 'Hi', 'body' => '<p>Hi</p>'])->assertRedirect();
    $this->post("/shop/customers/{$customer->id}/edit/_oriel/call/send_email", ['subject' => 'Hi', 'body' => '<p>Hi</p>'])->assertRedirect();

    expect(Order::withTrashed()->find($order->id)->status)->toBe(OrderStatus::Processing);
});

it('answers 403 on every customer payments manager route for a reader viewAny refuses, and lets an allowed reader write', function (string $method, string $url, Closure $body, int $allowed) {
    $records = shopAuthorizationRecords();
    $payment = Payment::factory()->create(['order_id' => $records['order']->id]);
    $snapshot = fn (): array => Payment::query()->get()->toArray();
    $before = $snapshot();
    $this->actingAs(User::factory()->create());
    $refuse = true;
    Gate::before(function (User $user, string $ability) use (&$refuse): ?bool {
        return $ability === 'viewAny' && $refuse ? false : null;
    });
    $url = strtr(shopRouteUrl($url, $records), ['{payment}' => $payment->id]);
    $body = array_map(fn (mixed $value): mixed => $value === '{order}' ? $records['order']->id : $value, $body());

    $this->json($method, $url, $body)->assertForbidden();
    expect($snapshot())->toBe($before);

    $refuse = false;
    expect($this->json($method, $url, $body)->status())->toBe($allowed);
})->with([
    'create' => ['post', '/shop/customers/{customer}/payments', fn (): array => ['order_id' => '{order}', 'reference' => 'X', 'amount' => '1', 'currency' => 'EUR', 'provider' => 'stripe', 'method' => 'paypal'], 302],
    'update' => ['put', '/shop/customers/{customer}/payments/{payment}', fn (): array => ['reference' => 'X', 'amount' => '1', 'currency' => 'EUR', 'provider' => 'stripe', 'method' => 'paypal'], 302],
    'delete' => ['delete', '/shop/customers/{customer}/payments/{payment}', fn (): array => [], 302],
    'bulk delete' => ['post', '/shop/customers/{customer}/payments/bulk-destroy', fn (): array => ['mode' => 'all'], 302],
    'order options' => ['get', '/shop/customers/{customer}/payments/options/order_id', fn (): array => [], 200],
]);
