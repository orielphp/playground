<?php

use App\Enums\CountryCode;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Shop\Address;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\Payment;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Page;

// The Shop customers resource at the envelope layer, with its addresses and payments managers.

beforeEach(function (): void {
    Storage::fake('public');
});

/** @return array<string, mixed> The customers table's props for a query string. */
function shopCustomersTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/shop/customers'.$query)['envelope']['schema'], 'table')['props'];
}

it('lists the demo\'s columns by name, the country from the first address, with two per column searches', function () {
    $ada = Customer::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    $ada->addresses()->attach(Address::factory()->create(['country' => CountryCode::Gb]));
    Customer::factory()->create(['name' => 'Zed Shaw', 'email' => 'zed@example.com']);

    $table = shopCustomersTable();

    expect(array_column($table['columns'], 'key'))->toBe(['name', 'email', 'country', 'phone'])
        ->and(array_column($table['columns'], 'label'))->toBe(['Name', 'Email address', 'Country', 'Phone'])
        ->and(array_column($table['rows'], 'name'))->toBe(['Ada Lovelace', 'Zed Shaw'])
        ->and(array_column($table['rows'], 'country'))->toBe(['United Kingdom', null])
        ->and(array_column($table['filters'], 'name'))->toBe(['trashed'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['recordActions']))->toBe(['Send email', 'Edit'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['toolbarActions']))->toBe(['Delete selected'])
        ->and(array_column(shopCustomersTable('?column_search[name]=ada')['rows'], 'name'))->toBe(['Ada Lovelace'])
        ->and(array_column(shopCustomersTable('?column_search[email]=zed')['rows'], 'name'))->toBe(['Zed Shaw'])
        ->and(shopCustomersTable('?search=zed@')['rows'] ?? [])->toBe([]);
});

it('sends the demo\'s email toast once the subject and body are given, from the row and the edit page\'s header', function (string $call) {
    $customer = Customer::factory()->create(['name' => 'Ada Lovelace']);
    $url = str_replace('{customer}', (string) $customer->id, $call);

    $this->postJson($url, ['to' => $customer->email])->assertJsonValidationErrors(['subject', 'body']);
    $this->post($url, ['to' => $customer->email, 'subject' => 'Hello', 'body' => '<p>Hi</p>'])
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Email sent to Ada Lovelace');
})->with([
    'row' => '/shop/customers/_oriel/call/send_email/{customer}',
    'edit header' => '/shop/customers/{customer}/edit/_oriel/call/send_email',
]);

it('opens Send email addressed to the customer, read by the demo\'s fillForm() on the row\'s mount and on the edit page', function () {
    Customer::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    $zed = Customer::factory()->create(['name' => 'Zed Shaw', 'email' => 'zed@example.com']);

    $action = shopCustomersTable()['recordActions'][0];
    $header = collect(shopHeaderActions("/shop/customers/{$zed->id}/edit"))->firstWhere('key', 'send_email');

    expect($action['props']['modal'])->not->toHaveKey('prefill')
        ->and($action['props']['action'])->toBe('/shop/customers/_oriel/call/send_email/{key}')
        ->and(actionModalFill('/shop/customers', 'send_email', $zed))->toBe(['to' => 'zed@example.com'])
        ->and($header['props']['action'])->toBe("/shop/customers/{$zed->id}/edit/_oriel/call/send_email")
        ->and($header['props']['modal']['prefill'])->toBe(['to' => 'zed@example.com']);
});

it('creates a customer, refusing a taken email and a birthday in the future', function () {
    Customer::factory()->create(['email' => 'taken@example.com']);

    $this->post('/shop/customers', ['name' => 'Grace', 'email' => 'taken@example.com', 'birthday' => now()->addDay()->toDateString()])->assertSessionHasErrors(['email', 'birthday']);
    $this->post('/shop/customers', ['name' => 'Grace', 'email' => 'grace@example.com', 'phone' => '+12025550100', 'birthday' => '1906-12-09'])->assertRedirect()->assertSessionHasNoErrors();

    expect(Customer::query()->where('email', 'grace@example.com')->value('name'))->toBe('Grace');
});

it('draws the edit page with its header actions, timestamps and the addresses and payments tabs', function () {
    // Four weeks before 1 March reads "1 month ago", so the clock is pinned.
    $this->travelTo('2026-11-18 12:00:00');
    $customer = Customer::factory()->create(['created_at' => now()->subWeeks(4), 'updated_at' => now()->subWeeks(2)]);
    $order = Order::factory()->create(['customer_id' => $customer->id, 'number' => 'OR-100200']);
    Payment::factory()->create(['order_id' => $order->id, 'amount' => '209', 'currency' => 'JPY']);
    Payment::factory()->create(['order_id' => Order::factory()->create()->id]);
    $customer->addresses()->attach(Address::factory()->create(['street' => '1 Harbour Road']));

    $props = shopProps("/shop/customers/{$customer->id}/edit");
    $schema = json_encode($props['envelope']['schema']);
    $tabs = findFirstNodeOfType($props['envelope']['schema'], 'tabs');
    $addresses = shopManager("/shop/customers/{$customer->id}/edit", 'addresses')[0]['props'];
    $payments = shopManager("/shop/customers/{$customer->id}/edit", 'payments')[0]['props'];

    expect($schema)->toContain('Send email')->toContain('4 weeks ago')->toContain('2 weeks ago')->not->toContain('Restore')
        ->and(array_map(fn (array $tab): string => $tab['props']['label'], $tabs['children']))->toBe(['Addresses', 'Payments'])
        ->and(array_column($addresses['rows'], 'street'))->toBe(['1 Harbour Road'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $addresses['headerActions']))->toBe(['Attach', 'New address'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $addresses['recordActions']))->toBe(['Edit', 'Detach', 'Delete'])
        ->and($addresses['rows'][0]['_recordAction'])->toBe('edit')
        ->and(array_column($payments['columns'], 'key'))->toBe(['order.number', 'reference', 'amount', 'provider', 'method'])
        ->and($payments['stackedOnMobile'] ?? null)->toBeTrue()
        ->and($payments['rows'])->toHaveCount(1)
        ->and($payments['rows'][0])->toMatchArray(['order.number' => ['value' => 'OR-100200', 'url' => "/shop/orders/{$order->id}/edit"], 'amount' => '¥209', 'provider' => 'Stripe', 'method' => 'Credit card'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $payments['headerActions']))->toBe(['New payment'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $payments['recordActions']))->toBe(['Edit', 'Delete'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $payments['toolbarActions']))->toBe(['Delete selected']);
});

it('creates, attaches and detaches a customer\'s addresses', function () {
    $customer = Customer::factory()->create();
    $spare = Address::factory()->create(['street' => 'Spare Street']);

    $this->post("/shop/customers/{$customer->id}/addresses", ['street' => '2 Quay', 'zip' => 'EH6', 'city' => 'Leith', 'country' => 'GB'])->assertRedirect();
    $this->post("/shop/customers/{$customer->id}/addresses/attach", ['recordId' => $spare->id])->assertRedirect();

    expect($customer->addresses()->pluck('street')->sort()->values()->all())->toBe(['2 Quay', 'Spare Street']);

    $this->delete("/shop/customers/{$customer->id}/addresses/{$spare->id}/detach")->assertRedirect();

    expect($customer->addresses()->pluck('street')->all())->toBe(['2 Quay'])
        ->and(Address::query()->whereKey($spare->id)->exists())->toBeTrue();
});

it('soft deletes a customer, offers restore and force delete on the trashed one, and does both', function () {
    $customer = Customer::factory()->create(['name' => 'Ada Lovelace']);

    $this->delete("/shop/customers/{$customer->id}")->assertRedirect();

    expect(shopCustomersTable()['rows'] ?? [])->toBe([])
        ->and(array_column(shopCustomersTable('?filter[trashed][value]=0')['rows'], 'name'))->toBe(['Ada Lovelace'])
        ->and(json_encode(shopProps("/shop/customers/{$customer->id}/edit")['envelope']['schema']))->toContain('Restore')->toContain('Force delete');

    $this->put("/shop/customers/{$customer->id}/restore")->assertRedirect();
    expect($customer->fresh()->trashed())->toBeFalse();

    $customer->delete();
    $this->delete("/shop/customers/{$customer->id}/force")->assertRedirect();
    expect(Customer::withTrashed()->count())->toBe(0);
});

it('bulk deletes the selected customers, softly', function () {
    [$a, $b, $c] = Customer::factory()->count(3)->create();

    $this->post('/shop/customers/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $a->id, (string) $b->id]])->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Deleted');

    expect(Customer::query()->pluck('id')->all())->toBe([$c->id])
        ->and(Customer::onlyTrashed()->count())->toBe(2);
});

it('tells a customer without payments how to get one', function () {
    $customer = Customer::factory()->create();

    $payments = shopProps("/shop/customers/{$customer->id}/edit?relation=payments")['regions']['payments'][0]['props'];

    expect($payments['rows'] ?? [])->toBe([])
        ->and($payments['emptyStateHeading'])->toBe('No payments')
        ->and($payments['emptyStateDescription'])->toBe('Create a payment to get started.');
});

it('creates a payment on one of the customer\'s orders, offering only those, and refuses another customer\'s order', function () {
    $customer = Customer::factory()->create();
    $order = Order::factory()->create(['customer_id' => $customer->id, 'number' => 'OR-1']);
    $foreign = Order::factory()->create(['number' => 'OR-2']);
    $payment = ['reference' => 'PAY-1', 'amount' => '12.50', 'currency' => 'EUR', 'provider' => 'stripe', 'method' => 'paypal'];

    $this->getJson("/shop/customers/{$customer->id}/payments/options/order_id?search=OR")->assertOk()->assertJsonFragment(['label' => 'OR-1'])->assertJsonMissing(['label' => 'OR-2']);
    $this->postJson("/shop/customers/{$customer->id}/payments", $payment)->assertJsonValidationErrors(['order_id']);
    $this->postJson("/shop/customers/{$customer->id}/payments", ['order_id' => $foreign->id, ...$payment])->assertJsonValidationErrors(['order_id']);
    expect(Payment::query()->count())->toBe(0);

    $this->post("/shop/customers/{$customer->id}/payments", ['order_id' => $order->id, ...$payment])->assertRedirect()->assertSessionHasNoErrors();

    expect(Payment::query()->sole()->only(['order_id', 'reference']))->toBe(['order_id' => $order->id, 'reference' => 'PAY-1']);
});

it('edits and deletes the customer\'s payments without moving one to another order, and answers 404 for another customer\'s', function () {
    $customer = Customer::factory()->create();
    $order = Order::factory()->create(['customer_id' => $customer->id]);
    $other = Order::factory()->create(['customer_id' => $customer->id]);
    $payment = Payment::factory()->create(['order_id' => $order->id]);
    $foreign = Payment::factory()->create(['order_id' => Order::factory()->create()->id]);
    $body = ['order_id' => $other->id, 'reference' => 'EDITED', 'amount' => '3', 'currency' => 'USD', 'provider' => 'paypal', 'method' => 'credit_card'];

    $table = shopProps("/shop/customers/{$customer->id}/edit?relation=payments")['regions']['payments'][0]['props'];
    $this->put("/shop/customers/{$customer->id}/payments/{$payment->id}", $body)->assertRedirect()->assertSessionHasNoErrors();
    $this->put("/shop/customers/{$customer->id}/payments/{$foreign->id}", $body)->assertNotFound();
    $this->delete("/shop/customers/{$customer->id}/payments/{$foreign->id}")->assertNotFound();

    expect($payment->fresh()->only(['order_id', 'reference']))->toBe(['order_id' => $order->id, 'reference' => 'EDITED'])
        ->and(json_encode($table['headerActions'][0], JSON_UNESCAPED_SLASHES))->toContain('"order_id"')->toContain("/shop/customers/{$customer->id}/payments/options/order_id")
        ->and(json_encode($table['recordActions'][0]))->not->toContain('"order_id"');

    $this->delete("/shop/customers/{$customer->id}/payments/{$payment->id}")->assertRedirect();

    expect(Payment::query()->pluck('id')->all())->toBe([$foreign->id]);
});

it('refuses a payment on the customer\'s deleted order, which the order select does not offer', function () {
    $customer = Customer::factory()->create();
    $trashed = Order::factory()->create(['customer_id' => $customer->id, 'number' => 'OR-9', 'deleted_at' => now()]);
    $live = Order::factory()->create(['customer_id' => $customer->id, 'number' => 'OR-8']);
    $payment = ['reference' => 'PAY-1', 'amount' => '12.50', 'currency' => 'EUR', 'provider' => 'stripe', 'method' => 'paypal'];

    $this->getJson("/shop/customers/{$customer->id}/payments/options/order_id?search=OR")->assertJsonFragment(['label' => 'OR-8'])->assertJsonMissing(['label' => 'OR-9']);
    $this->postJson("/shop/customers/{$customer->id}/payments", ['order_id' => $trashed->id, ...$payment])->assertStatus(422);
    expect(Payment::query()->count())->toBe(0);

    $this->post("/shop/customers/{$customer->id}/payments", ['order_id' => $live->id, ...$payment])->assertSessionHasNoErrors();
    expect(Payment::query()->sole()->order_id)->toBe($live->id);
});

it('sets the payment reference beside the order on create and across the row on edit, and draws the order number as the weighted cell', function () {
    $customer = Customer::factory()->create();
    $payment = Payment::factory()->create(['order_id' => Order::factory()->create(['customer_id' => $customer->id])->id]);
    $table = shopProps("/shop/customers/{$customer->id}/edit?relation=payments")['regions']['payments'][0]['props'];
    $edit = $this->post("/shop/customers/{$customer->id}/edit/".Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'edit', Page::REACTIVE_REGION_KEY => 'payments', Page::REACTIVE_RECORD_KEY => (string) $payment->id],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(findFirstNodeNamed($table['headerActions'][0], 'text-input', 'reference')['props'])->not->toHaveKey('columnSpan')
        ->and(findFirstNodeNamed($edit, 'text-input', 'reference')['props']['columnSpan'])->toBe(['default' => 'full'])
        ->and(json_encode($edit))->not->toContain('"order_id"')
        ->and($table['columns'][0]['weight'])->toBe('medium')
        ->and($table['columns'][1])->not->toHaveKey('weight');
});
