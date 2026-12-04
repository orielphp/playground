<?php

use App\Enums\OrderStatus;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ShopSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

// The Shop dashboard at the envelope layer: each widget's numbers over the seeded shop under a
// frozen clock, which filter moves which widget, and the cancellation rate's colour threshold.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00:00'));
    Storage::fake('public');
});

/**
 * Each widget's figures by its title: a stat's value, description, colour and sparkline, a chart's
 * labels and series, the flagged table's order numbers.
 *
 * @return array<string, mixed>
 */
function shopDashboard(string $query = ''): array
{
    $widgets = [];
    $band = shopDashboardBand($query);
    $walk = function (array $node) use (&$walk, &$widgets, $band): void {
        $props = $node['props'] ?? [];

        if (($node['type'] ?? null) === 'region' && isset($band[$props['name']])) {
            array_map($walk, $band[$props['name']]);

            return;
        }

        match ($node['type'] ?? null) {
            'stat' => $widgets[$props['label']] = [$props['value'], $props['description'], $props['color'], $props['chart']],
            'chart' => $widgets[$props['heading']] = [$props['labels'] ?? [], array_map(fn (array $series): array => [$series['label'], $series['data']], $props['datasets'])],
            'table' => $widgets[$props['heading']] = array_column($props['rows'] ?? [], 'number'),
            default => null,
        };

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            array_map($walk, $children);
        }
    };
    $walk(shopProps('/shop'.$query)['envelope']['schema']);

    return $widgets;
}

/** The widget regions' props as the band's deferred request answers them, by region. */
function shopDashboardBand(string $query = ''): array
{
    // Every footer widget is lazy: seven named by their place, the flagged orders table by its own identity.
    $names = [...array_map(fn (int $index): string => "widgets-footer-{$index}", [0, 1, 2, 4, 5, 6, 7]), 'flagged'];
    $regions = shopPartialProps('/shop'.$query, array_map(fn (string $name): string => "regions.{$name}", $names))['regions'];

    return array_intersect_key($regions, array_flip($names));
}

/** The band's grid on the first paint: a region per lazy widget, the eager ones drawn. */
function shopDashboardPaintedBand(): array
{
    return collect(shopProps('/shop')['envelope']['schema']['children'])->last();
}

it('draws the seeded customer growth\'s latest month from the seed, which reaches today', function (string $now) {
    $this->travelTo(CarbonImmutable::parse($now));
    $this->seed(ShopSeeder::class);
    $series = shopDashboard()['Customer Growth'][1][0][1];

    // The month in progress counts its days so far, as the demo's chart does, so mid month it reads about half.
    expect(Customer::query()->where('created_at', '>', now())->exists())->toBeFalse()
        ->and(Customer::query()->where('created_at', '>', now()->subDays(3))->exists())->toBeTrue()
        ->and(array_filter($series))->toHaveCount(12);
})->with([
    'mid month' => '2026-10-15 10:00:00',
    'a month end' => '2026-10-31 10:00:00',
]);

it('draws every widget over the seeded shop, in the demo\'s order', function () {
    $this->seed(ShopSeeder::class);

    $widgets = shopDashboard();
    $stuck = Order::query()->whereKey([ShopSeeder::STUCK_PROCESSING_ORDER, ShopSeeder::STUCK_NEW_ORDER])->pluck('number', 'id');
    $months = ['Dec 2025', 'Jan 2026', 'Feb 2026', 'Mar 2026', 'Apr 2026', 'May 2026', 'Jun 2026', 'Jul 2026', 'Aug 2026', 'Sep 2026', 'Oct 2026', 'Nov 2026'];

    expect(array_keys($widgets))->toBe([
        'Repeat Customer Rate', 'Avg Items / Order', 'Cancellation Rate', 'Revenue / Customer',
        'Orders Year-over-Year', 'Customer Growth', 'Flagged Orders',
        'Top Products by Revenue', 'Customer Segments', 'Order Value Distribution', 'Product Margin Analysis',
    ])
        ->and($widgets['Repeat Customer Rate'])->toBe(['26.6%', '266 of 999 customers', 'success', [13.6, 3.8, 9.4, 2, 5.6, 4.4, 0]])
        ->and($widgets['Avg Items / Order'])->toBe(['2.6', '2829 items, 1099 orders', 'info', [2.5, 2.6, 2.8, 2.5, 2.7, 2.6, 2.6]])
        ->and($widgets['Cancellation Rate'])->toBe(['5.6%', '62 cancelled orders', 'warning', [7.8, 3.7, 3.1, 6.4, 6.6, 2.9, 5.7]])
        ->and($widgets['Revenue / Customer'])->toBe(['$803.64', '$802,836 total revenue', 'success', [493.45, 763.46, 814.38, 1353.96, 961.76, 1413.93, 4617.24]])
        ->and($widgets['Orders Year-over-Year'])->toBe([$months, [
            ['Last 12 Months', [51, 37, 27, 41, 59, 51, 54, 65, 78, 76, 137, 157]],
            ['Prior 12 Months', [18, 8, 11, 15, 13, 16, 16, 21, 28, 28, 36, 49]],
        ]])
        ->and($widgets['Customer Growth'])->toBe([$months, [['New Customers', [43, 46, 39, 54, 42, 66, 52, 64, 49, 71, 68, 25]]]])
        // Oldest first: the order stuck in processing nine days, then the one awaiting processing five.
        ->and($widgets['Flagged Orders'])->toBe([$stuck[ShopSeeder::STUCK_PROCESSING_ORDER], $stuck[ShopSeeder::STUCK_NEW_ORDER]])
        ->and($widgets['Top Products by Revenue'])->toBe([
            ['Vector 16 Laptop', 'Vector 14 Laptop', 'Clarity 32" 4K Monitor', 'Linden Lounge Chair', 'Espresso Machine', 'Noise-Cancelling Headphon...', 'Atrium Soundbar', 'Clarity 27" Monitor', 'Birch Bookshelf', 'Ember Bookshelf Speakers'],
            [['Revenue', [124131, 83136, 62910, 36539, 36344, 30014, 27132, 25144, 23030, 21289]]],
        ])
        ->and($widgets['Customer Segments'])->toBe([['One-time (1)', 'Occasional (2-3)', 'Regular (4-9)', 'VIP (10+)'], [['Customers', [289, 220, 45, 1]]]])
        ->and($widgets['Order Value Distribution'])->toBe([['$0-50', '$50-100', '$100-250', '$250-500', '$500-1k', '$1k+'], [['Orders', [63, 86, 210, 242, 238, 260]]]])
        ->and($widgets['Product Margin Analysis'][1][0][1])->toHaveCount(60)
        // The planted outliers, margin percent against stock.
        ->and(array_slice($widgets['Product Margin Analysis'][1][0][1], 8, 6))->toBe([
            ['x' => 82, 'y' => 320], ['x' => 78, 'y' => 280], ['x' => 4, 'y' => 3], ['x' => 6, 'y' => 2], ['x' => -12, 'y' => 190], ['x' => 88, 'y' => 5],
        ]);
});

it('draws each widget lazily below the filters, in a two column grid the stats and the flagged orders span', function () {
    $band = shopDashboardPaintedBand();
    $drawn = array_map(fn (array $nodes): string => $nodes[0]['type'], shopDashboardBand());

    // v5's widgets are lazy by default (CanBeLazy::$isLazy), and the demo's turn none of it off.
    expect(array_column(shopProps('/shop')['envelope']['schema']['children'], 'type'))->toBe(['heading', 'form', 'grid'])
        ->and(array_map(fn (array $node): string => $node['type'], $band['children']))->toBe(array_fill(0, 8, 'region'))
        ->and(array_map(fn (array $node): string => $node['props']['skeleton']['shape'] ?? 'none', $band['children']))->toBe(['grid', 'chart', 'chart', 'card', 'chart', 'chart', 'chart', 'chart'])
        ->and(array_keys(array_filter($band['children'], fn (array $node): bool => ($node['props']['columnSpan'] ?? null) === ['default' => 'full'])))->toBe([0, 3])
        ->and($drawn)->toBe(['widgets-footer-0' => 'grid', 'widgets-footer-1' => 'chart', 'widgets-footer-2' => 'chart', 'flagged' => 'table', 'widgets-footer-4' => 'chart', 'widgets-footer-5' => 'chart', 'widgets-footer-6' => 'chart', 'widgets-footer-7' => 'chart']);
});

it('runs no widget query on the first paint, and each once on the band\'s deferred request', function () {
    $this->seed(ShopSeeder::class);
    $onShop = fn (array $queries): array => array_values(array_filter(array_map(fn (QueryExecuted $query): string => $query->sql, $queries), fn (string $sql): bool => str_contains($sql, '"shop_')));

    $paint = $onShop(queriesDuring(fn () => shopProps('/shop')));
    $band = $onShop(queriesDuring(fn () => shopDashboardBand()));

    // The paint reads the sidebar's two badge counts and the category filter's options; the band,
    // each once, the stats' eight reads, one for each of the six charts and the flagged table's page
    // and its customers.
    expect($paint)->toHaveCount(3)
        ->and(array_intersect($paint, $band))->toBe([])
        ->and($band)->toHaveCount(16)->toBe(array_values(array_unique($band)));
});

it('styles the year over year series as the demo does, the prior year dashed over a faint fill', function () {
    $chart = collect(shopDashboardBand()['widgets-footer-1'][0]['props']['datasets'])->pluck('options', 'label');

    expect($chart['Last 12 Months'])->toBe(['fill' => 'start', 'backgroundColor' => 'rgba(59, 130, 246, 0.1)'])
        ->and($chart['Prior 12 Months'])->toBe(['borderDash' => [5, 5], 'backgroundColor' => 'rgba(156, 163, 175, 0.05)']);
});

it('moves only the widgets the demo\'s status filter moves', function () {
    $this->seed(ShopSeeder::class);

    $all = shopDashboard();
    $cancelled = shopDashboard('?filters[orderStatuses][]=cancelled');

    expect($cancelled['Avg Items / Order'])->toBe(['2.4', '151 items, 62 orders', 'info', [2.3, 2.5, 4.5, 3, 1.6, 2.5, 2.2]])
        ->and(array_slice($cancelled['Cancellation Rate'], 0, 3))->toBe(['100%', '62 cancelled orders', 'danger'])
        ->and(array_slice($cancelled['Revenue / Customer'], 0, 2))->toBe(['$54.93', '$54,880 total revenue'])
        ->and($cancelled['Orders Year-over-Year'][1][0][1])->toBe([3, 3, 3, 0, 3, 4, 2, 2, 5, 5, 4, 9])
        ->and($cancelled['Top Products by Revenue'][1][0][1])->toBe([17990, 5592, 4792, 2094, 1947, 1512, 1494, 1323, 1316, 1299])
        ->and($cancelled['Customer Segments'][1][0][1])->toBe([53, 2, 0, 0])
        ->and($cancelled['Order Value Distribution'][1][0][1])->toBe([5, 5, 11, 11, 12, 18]);

    foreach (['Repeat Customer Rate', 'Customer Growth', 'Flagged Orders', 'Product Margin Analysis'] as $unmoved) {
        expect($cancelled[$unmoved])->toBe($all[$unmoved]);
    }
});

it('moves only the widgets that read the dates', function () {
    $this->seed(ShopSeeder::class);

    $all = shopDashboard();
    $summer = shopDashboard('?filters[startDate]=2026-06-01&filters[endDate]=2026-08-31');

    expect(array_slice($summer['Repeat Customer Rate'], 0, 2))->toBe(['5.5%', '9 of 165 customers'])
        ->and(array_slice($summer['Avg Items / Order'], 0, 2))->toBe(['2.6', '515 items, 197 orders'])
        ->and(array_slice($summer['Cancellation Rate'], 0, 2))->toBe(['4.6%', '9 cancelled orders'])
        ->and(array_slice($summer['Revenue / Customer'], 0, 2))->toBe(['$958.57', '$158,164 total revenue'])
        ->and($summer['Customer Growth'])->toBe([['Jun 2026', 'Jul 2026', 'Aug 2026'], [['New Customers', [52, 64, 49]]]])
        ->and($summer['Top Products by Revenue'][1][0][1])->toBe([30583, 16887, 11184, 8386, 6384, 5584, 5192, 5022, 4886, 4490])
        ->and($summer['Customer Segments'][1][0][1])->toBe([132, 22, 0, 0])
        ->and($summer['Order Value Distribution'][1][0][1])->toBe([17, 10, 40, 38, 40, 52]);

    foreach (['Orders Year-over-Year', 'Flagged Orders', 'Product Margin Analysis'] as $unmoved) {
        expect($summer[$unmoved])->toBe($all[$unmoved]);
    }
});

it('moves only the top products and the margins with the category', function () {
    $this->seed(ShopSeeder::class);

    $all = shopDashboard();
    $headphones = shopDashboard('?filters[productCategory]=2');

    expect($headphones['Top Products by Revenue'])->toBe([
        ['Noise-Cancelling Headphon...', 'Arc Over-Ear Headphones', 'Studio Monitor Headphones', 'Pulse Wireless Earbuds', 'Yoga Mat'],
        [['Revenue', [30014, 15936, 14499, 9288, 3894]]],
    ])
        ->and($headphones['Product Margin Analysis'][1][0][1])->toHaveCount(5);

    foreach (array_diff(array_keys($all), ['Top Products by Revenue', 'Product Margin Analysis']) as $unmoved) {
        expect($headphones[$unmoved])->toBe($all[$unmoved]);
    }
});

it('turns the cancellation rate from amber to red above ten percent', function () {
    Order::factory()->count(9)->create(['status' => OrderStatus::Delivered, 'created_at' => now()->subDays(20)]);
    $cancelled = Order::factory()->create(['status' => OrderStatus::Cancelled, 'created_at' => now()->subDays(20)]);

    expect(array_slice(shopDashboard()['Cancellation Rate'], 0, 3))->toBe(['10%', '1 cancelled orders', 'warning']);

    Order::factory()->create(['status' => OrderStatus::Cancelled, 'customer_id' => $cancelled->customer_id, 'created_at' => now()->subDays(20)]);

    expect(array_slice(shopDashboard()['Cancellation Rate'], 0, 3))->toBe(['18.2%', '2 cancelled orders', 'danger']);
});

it('keeps the filters in the live form, and every widget drops each one that does not hold', function () {
    $this->seed(ShopSeeder::class);
    $form = fn (string $query): array => collect(['startDate', 'endDate', 'orderStatuses', 'productCategory'])
        ->mapWithKeys(fn (string $name): array => [$name => findFirstNodeNamed(shopProps('/shop'.$query)['envelope']['schema'], $name === 'startDate' || $name === 'endDate' ? 'date-picker' : 'select', $name)['props']['default'] ?? null])
        ->all();

    expect(findFirstNodeOfType(shopProps('/shop')['envelope']['schema'], 'form')['props'])->toMatchArray(['action' => url('/shop'), 'method' => 'get', 'live' => true, 'statePath' => 'filters'])
        ->and($form('?filters[startDate]=2026-06-01&filters[endDate]=2026-08-31&filters[orderStatuses][]=new&filters[orderStatuses][]=shipped&filters[productCategory]=2'))
        ->toBe(['startDate' => '2026-06-01', 'endDate' => '2026-08-31', 'orderStatuses' => ['new', 'shipped'], 'productCategory' => '2'])
        // A future day, an end before the start, an unknown status and category stay in the form, as v5's filled form keeps them, and every widget drops them.
        ->and(shopDashboard('?filters[startDate]=2026-12-01&filters[orderStatuses][]=lost&filters[productCategory]=999'))->toBe(shopDashboard('?filters[orderStatuses]='))
        ->and(shopDashboard('?filters[startDate]=2026-06-01&filters[endDate]=2026-05-01'))->toBe(shopDashboard('?filters[startDate]=2026-06-01'));
});

it('keeps the last filters in the session, so a visit without them draws them again, as v5 does', function () {
    $this->seed(ShopSeeder::class);
    $unfiltered = shopDashboard();
    $cancelled = shopDashboard('?filters[orderStatuses][]=cancelled');

    expect($cancelled)->not->toBe($unfiltered)
        ->and(shopDashboard())->toBe($cancelled);
});

it('answers 403 on the dashboard\'s routes for a reader refused viewAny on any model it reads, and hides its sidebar item', function (string $model) {
    $this->actingAs(User::factory()->create());

    expect(collect(shopProps('/shop/products')['orielNavigation']['groups'][0]['items'])->pluck('label')->all())->toContain('Shop Dashboard');

    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && ($arguments[0] ?? null) === $model ? false : null);

    $this->get('/shop')->assertForbidden();
    $this->post('/shop/_oriel/reactive')->assertForbidden();
    $this->get('/shop/_oriel/options/productCategory')->assertForbidden();

    expect(collect(json_decode(json_encode($this->get('/shop/brands')->viewData('page')['props']), true)['orielNavigation']['groups'][0]['items'])->pluck('label')->all())
        ->not->toContain('Shop Dashboard');
})->with([Order::class, Customer::class, Product::class]);

it('sits in the sidebar after the welcome page, as the demo\'s Shop Dashboard does', function () {
    $items = shopProps('/shop')['orielNavigation']['groups'][0]['items'];

    expect(array_slice(array_column($items, 'label'), 0, 2))->toBe(['Welcome', 'Shop Dashboard'])
        ->and($items[1])->toMatchArray(['url' => '/shop', 'icon' => 'shopping-cart']);
});

it('draws the empty state on every chart when nothing matches the filters', function () {
    $widgets = shopDashboard('?filters[orderStatuses][]=shipped');

    expect($widgets['Top Products by Revenue'])->toBe([[], [['Revenue', []]]])
        ->and($widgets['Orders Year-over-Year'][1][0][1])->toBe(array_fill(0, 12, 0))
        ->and(array_slice($widgets['Cancellation Rate'], 0, 3))->toBe(['0%', '0 cancelled orders', 'warning']);
});

it('counts an order item once whatever its quantity, as the demo does', function () {
    $order = Order::factory()->create(['status' => OrderStatus::Delivered, 'created_at' => now()->subDays(2)]);
    OrderItem::factory()->create(['order_id' => $order->id, 'qty' => 3, 'product_id' => Product::factory()->create()->id]);

    expect(array_slice(shopDashboard()['Avg Items / Order'], 0, 2))->toBe(['1', '1 items, 1 orders']);
});

it('sums and groups the orders and customers in the database, hydrating only the flagged rows', function () {
    $this->seed(ShopSeeder::class);
    $hydrated = [];
    Event::listen('eloquent.retrieved: *', function (string $event) use (&$hydrated): void {
        $model = substr($event, strlen('eloquent.retrieved: '));
        $hydrated[$model] = ($hydrated[$model] ?? 0) + 1;
    });

    $this->get('/shop')->assertOk();
    shopDashboardBand();

    // The positive control: the flagged orders table draws its two rows and their customers.
    expect($hydrated[Order::class] ?? 0)->toBe(2)
        ->and($hydrated[Customer::class] ?? 0)->toBe(2);
});

it('finds each customer\'s orders and each order\'s items through an index, not a scan per row', function () {
    $this->seed(ShopSeeder::class);

    $scans = [];
    foreach (queriesDuring(fn () => $this->get('/shop')->assertOk() && shopDashboardBand()) as $query) {
        $plan = DB::select('explain query plan '.$query->sql, $query->bindings);
        $correlated = array_column(array_filter($plan, fn (object $step): bool => str_starts_with($step->detail, 'CORRELATED')), 'id');

        foreach ($plan as $step) {
            if (in_array($step->parent, $correlated, true) && str_starts_with($step->detail, 'SCAN ')) {
                $scans[] = $step->detail;
            }
        }
    }

    expect($scans)->toBe([]);
});

// D35: a stat's action with a closure is routed to the page's call route. The test clicks nothing: it reads the address the tile carries, posts to it and reads the toast off the next page the reader receives.
it('answers the cancellation rate stat\'s action with a toast counting the cancelled orders', function () {
    Order::factory()->count(2)->create(['status' => OrderStatus::Cancelled]);
    Order::factory()->create(['status' => OrderStatus::New]);

    $stat = collect(shopDashboardBand())->flatten(1)->flatMap(fn (array $node): array => findNodesOfType($node, 'stat'))->first(fn (array $node): bool => $node['props']['label'] === 'Cancellation Rate');
    $action = $stat['props']['action'];

    expect($action['props']['label'])->toBe('Count cancelled')
        ->and($action['props']['action'])->toBe('/shop/_oriel/call/count-cancelled?region=widgets-footer-0');

    $this->from('/shop')->post($action['props']['action'])->assertRedirect('/shop');

    $this->get('/shop')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('oriel.notifications', 1)
        ->where('oriel.notifications.0.title', 'Cancelled orders in the shop: 2')
        ->where('oriel.notifications.0.status', 'success'));
});
