<?php

use App\Enums\OrderStatus;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

// The Orders list's status tabs (ADR-0157) on the showcase: each tab scopes the rows, the bulk
// action and the header stats, while the lazy badges count every order in the tab, whatever the
// reader searched or filtered.

beforeEach(function (): void {
    Storage::fake('public');
});

/** Two new, one processing and three cancelled orders, the oldest cancelled one from last month. */
function shopTabbedOrders(): void
{
    foreach ([['new', 0, 100], ['new', 1, 200], ['processing', 2, 50], ['cancelled', 3, 10], ['cancelled', 4, 20], ['cancelled', 40, 30]] as [$status, $days, $price]) {
        $order = Order::factory()->create(['status' => $status, 'created_at' => now()->subDays($days)]);
        OrderItem::factory()->create(['order_id' => $order->id, 'qty' => 1, 'unit_price' => $price]);
    }
}

/** @return array<string, mixed> */
function shopOrdersPage(string $query = ''): array
{
    return shopProps('/shop/orders'.$query)['envelope']['schema'];
}

/**
 * The three header stats' values, as they load after the page, or with `$tableVisit` as a tab or
 * filter change on the painted page redraws them.
 *
 * @return list<string>
 */
function shopOrderStats(string $query = '', bool $tableVisit = false): array
{
    $url = '/shop/orders'.$query;

    return array_map(fn (array $stat): string => (string) $stat['props']['value'], $tableVisit ? shopHeaderWidgetsAfterTableVisit($url) : shopHeaderWidgets($url));
}

it('draws the six tabs with lazy badges, the default one active, and scopes the rows to the tab in the url', function () {
    shopTabbedOrders();

    $table = findFirstNodeOfType(shopOrdersPage(), 'table')['props'];
    $cancelled = findFirstNodeOfType(shopOrdersPage('?tab=cancelled'), 'table')['props'];

    expect($table['tabs'])->toBe([
        ['key' => '', 'label' => 'All', 'badgeLazy' => true, 'active' => true],
        ['key' => 'new', 'badgeLazy' => true, 'label' => 'New'],
        ['key' => 'processing', 'badgeLazy' => true, 'label' => 'Processing'],
        ['key' => 'shipped', 'badgeLazy' => true, 'label' => 'Shipped'],
        ['key' => 'delivered', 'badgeLazy' => true, 'label' => 'Delivered'],
        ['key' => 'cancelled', 'badgeLazy' => true, 'label' => 'Cancelled'],
    ])
        ->and($table['tabBadgesUrl'])->toBe('/shop/orders/_oriel/tab-badges/orders')
        ->and($table['rows'])->toHaveCount(6)
        ->and($cancelled['rows'])->toHaveCount(3)
        ->and(array_unique(array_column(array_column($cancelled['rows'], 'status'), 'value')))->toBe(['Cancelled'])
        ->and(collect($cancelled['tabs'])->firstWhere('active', true)['key'])->toBe('cancelled');
});

it('counts each tab with the status colour, and keeps the counts when the list is filtered', function () {
    shopTabbedOrders();
    $badges = fn (string $query): array => $this->getJson('/shop/orders/_oriel/tab-badges/orders'.$query)->assertOk()->json();

    $expected = [
        '' => ['label' => '6'],
        'new' => ['label' => '2', 'color' => 'info'],
        'processing' => ['label' => '1', 'color' => 'warning'],
        'shipped' => ['label' => '0', 'color' => 'success'],
        'delivered' => ['label' => '0', 'color' => 'success'],
        'cancelled' => ['label' => '3', 'color' => 'danger'],
    ];

    expect($badges(''))->toBe($expected)
        ->and($badges('?filter[created_at][created_from]='.now()->subDays(10)->toDateString().'&search=zzz'))->toBe($expected);
});

it('follows the tab and the filters in the header stats', function () {
    shopTabbedOrders();

    $filtered = '?tab=cancelled&filter[created_at][created_from]='.now()->subDays(10)->toDateString();

    expect(shopOrderStats())->toBe(['6', '3', '$68.33'])
        ->and(shopOrderStats('?tab=cancelled'))->toBe(['3', '0', '$20.00'])
        ->and(shopOrderStats($filtered))->toBe(['2', '0', '$15.00'])
        ->and(shopOrderStats('?tab=cancelled', tableVisit: true))->toBe(['3', '0', '$20.00'])
        ->and(shopOrderStats($filtered, tableVisit: true))->toBe(['2', '0', '$15.00']);
});

it('draws a monthly sparkline over the last year under each stat', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00:00'));
    shopTabbedOrders();

    $charts = array_map(fn (array $stat): array => $stat['props']['chart'], shopHeaderWidgets('/shop/orders'));

    expect($charts[0])->toHaveCount(13)
        ->and(array_slice($charts[0], -2))->toBe([1, 5])
        ->and(array_slice($charts[1], -2))->toBe([0, 3])
        ->and(array_slice($charts[2], -2))->toEqual([30, 76]);
});

it('deletes only the cancelled orders when every matching order is selected on the cancelled tab', function () {
    shopTabbedOrders();

    $this->post('/shop/orders/_oriel/call/deleteBulk?bulk=1&tab=cancelled', ['mode' => 'all'])->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Deleted');

    expect(Order::query()->pluck('status')->unique()->values()->all())->toBe([OrderStatus::New, OrderStatus::Processing])
        ->and(Order::onlyTrashed()->count())->toBe(3);
});

it('keeps an explicit selection inside the tab it was made on', function () {
    shopTabbedOrders();
    $new = Order::query()->where('status', 'new')->value('id');

    $this->post('/shop/orders/_oriel/call/deleteBulk?bulk=1&tab=cancelled', ['mode' => 'explicit', 'records' => [(string) $new]])->assertRedirect();

    expect(Order::query()->find($new))->not->toBeNull();
});
