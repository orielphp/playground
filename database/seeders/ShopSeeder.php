<?php

namespace Database\Seeders;

use App\Enums\CountryCode;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Shop\Brand;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Models\User;
use App\Resources\Shop\OrderResource;
use App\Support\DemoNotifiable;
use Carbon\CarbonImmutable;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;

/**
 * The Shop's demo data: 20 brands, 24 categories, 60 products, 1000 customers and 1100 orders over
 * the last 24 months, with hand placed rows the screens and their tests point at by id.
 *
 * Deterministic: one seeded faker is the only source of chance (rand(), Collection::random() and
 * Arr::random() draw from a secure engine that cannot be seeded), every id is written explicitly,
 * and every date is an offset from now(). Under a frozen clock two runs are byte identical.
 *
 * The rules the Filament demo breaks and this seeder holds: an order's total is the sum of its items,
 * an item's price is its product's, payments sum to the total plus shipping and never more, status
 * follows age, no order predates its customer, stock is never negative.
 *
 * Bulk inserts, not factories, keep `migrate:fresh --seed` fast. Never run inside the test suite's
 * DatabaseSeeder; Shop tests call it themselves.
 */
class ShopSeeder extends Seeder
{
    /** Product ids whose stock sits below `security_stock`: the Products badge reads exactly 7. */
    public const array LOW_STOCK = [2, 3, 4, 5, 6, 7, 8];

    /** Planted on the margin chart's axes, margin percent against stock: [margin, qty, security stock]. */
    public const array OUTLIERS = [
        9 => [82, 320, 10],
        10 => [78, 280, 10],
        11 => [4, 3, 1],
        12 => [6, 2, 1],
        13 => [-12, 190, 10],
        14 => [88, 5, 2],
    ];

    public const array HIDDEN_PRODUCTS = [21, 37, 52];

    public const int VIP = 1;

    public const int DELETED_CUSTOMER = 2;

    public const int CUSTOMER_WITHOUT_ORDERS = 3;

    public const int STUCK_NEW_ORDER = 13;

    public const int STUCK_PROCESSING_ORDER = 14;

    public const int DELETED_ORDER = 15;

    public const int GUEST_ORDER = 16;

    public const int BRAND_WITHOUT_WEBSITE = 20;

    /** Orders placed over the last ten days on top of the monthly curve. */
    public const int SALE_ORDERS = 80;

    /** In cents: orders from this total ship free, the rest pay the flat rate. */
    public const int FREE_SHIPPING_FROM = 75_000;

    /** Calendar month (1 to 12) to order volume: a quiet late winter, a November and December peak. */
    private const array SEASON = [1 => 0.8, 0.7, 0.85, 0.9, 0.95, 0.9, 0.85, 0.9, 1.0, 1.1, 1.5, 1.8];

    /** [name, colour, children as [name, colour]] */
    private const array CATEGORIES = [
        ['Audio', '#6366f1', [['Headphones', '#818cf8'], ['Speakers', '#4f46e5'], ['Turntables', '#4338ca']]],
        ['Computing', '#0ea5e9', [['Laptops', '#38bdf8'], ['Keyboards', '#0284c7'], ['Monitors', '#0369a1']]],
        ['Home', '#f59e0b', [['Lighting', '#fbbf24'], ['Furniture', '#d97706'], ['Textiles', '#b45309']]],
        ['Kitchen', '#ef4444', [['Cookware', '#f87171'], ['Coffee', '#dc2626'], ['Knives', '#b91c1c']]],
        ['Outdoor', '#22c55e', [['Camping', '#4ade80'], ['Cycling', '#16a34a'], ['Garden', '#15803d']]],
        ['Wellness', '#ec4899', [['Fitness', '#f472b6'], ['Sleep', '#db2777'], ['Skincare', '#be185d']]],
    ];

    private const array BRANDS = [
        'Alder & Pine', 'Brightwater', 'Cobalt Works', 'Driftwood Supply', 'Ember Labs',
        'Fjordline', 'Granite Gear Co', 'Harbor Lane', 'Ironbark', 'Juniper Home',
        'Kestrel Outdoor', 'Lumen & Co', 'Meridian Sound', 'Nimbus Devices', 'Oakhaven',
        'Polar Peak', 'Quarry Kitchen', 'Rookwood', 'Saltmarsh', 'Tidewell',
    ];

    /** In id order: [name, category, price in dollars]. Id 1 is the flagship. */
    private const array PRODUCTS = [
        ['Arc Over-Ear Headphones', 'Headphones', 249],
        ['Pulse Wireless Earbuds', 'Headphones', 129],
        ['Drift Portable Speaker', 'Speakers', 89],
        ['Stylus Cartridge Kit', 'Turntables', 59],
        ['Wrist Rest', 'Keyboards', 25],
        ['Glow Smart Bulb Pack', 'Lighting', 49],
        ['Paring Knife', 'Knives', 39],
        ['Mineral Sunscreen', 'Skincare', 24],
        ['Espresso Machine', 'Coffee', 649],
        ['Vector 16 Laptop', 'Laptops', 1799],
        ['Vinyl Care Set', 'Turntables', 29],
        ['Whetstone', 'Knives', 49],
        ['Clarity 32" 4K Monitor', 'Monitors', 699],
        ['Silk Sleep Mask', 'Sleep', 25],
        ['Studio Monitor Headphones', 'Headphones', 179],
        ['Noise-Cancelling Headphones', 'Headphones', 349],
        ['Ember Bookshelf Speakers', 'Speakers', 349],
        ['Atrium Soundbar', 'Speakers', 399],
        ['Revolve Turntable', 'Turntables', 299],
        ['Vector 14 Laptop', 'Laptops', 1299],
        ['Laptop Sleeve 13"', 'Laptops', 39],
        ['Tactile Mechanical Keyboard', 'Keyboards', 149],
        ['Low Profile Keyboard', 'Keyboards', 99],
        ['Wireless Mouse', 'Keyboards', 49],
        ['Clarity 27" Monitor', 'Monitors', 449],
        ['Monitor Arm', 'Monitors', 119],
        ['Halo Floor Lamp', 'Lighting', 189],
        ['Orbit Desk Lamp', 'Lighting', 79],
        ['Linden Lounge Chair', 'Furniture', 599],
        ['Alder Side Table', 'Furniture', 149],
        ['Birch Bookshelf', 'Furniture', 329],
        ['Merino Throw Blanket', 'Textiles', 119],
        ['Linen Cushion Cover', 'Textiles', 35],
        ['Linen Duvet Cover', 'Textiles', 189],
        ['Cotton Towel Set', 'Textiles', 59],
        ['Cast Iron Skillet', 'Cookware', 69],
        ['Enamel Dutch Oven', 'Cookware', 159],
        ['Stainless Saucepan Set', 'Cookware', 199],
        ['Pour-Over Kettle', 'Coffee', 79],
        ['Burr Coffee Grinder', 'Coffee', 189],
        ['Ceramic Dripper', 'Coffee', 29],
        ['Chef\'s Knife', 'Knives', 129],
        ['Ridge Two-Person Tent', 'Camping', 279],
        ['Down Sleeping Bag', 'Camping', 229],
        ['Trail Stove', 'Camping', 69],
        ['Hiking Daypack', 'Camping', 99],
        ['Commuter Light Set', 'Cycling', 45],
        ['Folding Bike Lock', 'Cycling', 59],
        ['Cycling Rain Jacket', 'Cycling', 139],
        ['Pruning Shears', 'Garden', 35],
        ['Raised Planter', 'Garden', 119],
        ['Watering Can', 'Garden', 29],
        ['Adjustable Dumbbells', 'Fitness', 299],
        ['Yoga Mat', 'Fitness', 59],
        ['Resistance Band Set', 'Fitness', 29],
        ['Foam Roller', 'Fitness', 35],
        ['Weighted Blanket', 'Sleep', 169],
        ['Sunrise Alarm Clock', 'Sleep', 99],
        ['Daily Moisturiser', 'Skincare', 32],
        ['Cleansing Balm', 'Skincare', 28],
    ];

    private Generator $faker;

    private CarbonImmutable $now;

    /** @var array<string, array{id: int, color: string, parent: int|null}> */
    private array $categories = [];

    /** @var array<int, int> product id to price in cents, sellable products only */
    private array $prices = [];

    /** @var array<int, list<array{0: string, 1: string, 2: string, 3: string|null, 4: string}>> customer id to addresses */
    private array $customerAddresses = [];

    /** @var array<int, list<array{0: int, 1: int}>> product id to [customer id, ordered at timestamp] */
    private array $buyers = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $rows = [];

    public function run(): void
    {
        // Faker draws from the process wide mt_rand engine, and every Faker\Generator calls mt_srand() when
        // destroyed: free any unreachable one now, or the collector may free it mid-seed and scramble the data.
        gc_collect_cycles();
        $this->faker = FakerFactory::create('en_US');
        $this->faker->seed(1100);
        $this->now = CarbonImmutable::now()->startOfSecond();
        $this->rows = [];
        Storage::disk('public')->deleteDirectory('shop/products');

        $this->categories();
        $this->brands();
        $this->products();
        $eligible = $this->customers();
        $this->orders($eligible);
        $this->comments();

        DB::transaction(function (): void {
            // Parents before children, for the foreign keys.
            foreach (['shop_product_categories', 'shop_brands', 'shop_products', 'shop_product_category_product', 'shop_customers', 'shop_addresses', 'shop_addressables', 'shop_orders', 'shop_order_items', 'shop_order_addresses', 'shop_payments', 'comments'] as $table) {
                foreach (array_chunk($this->rows[$table], 500) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
        });

        $this->orderNotifications();
    }

    /**
     * The demo seeder's "New order" database notifications, each with its View action, on six of the orders: for the demo
     * reader, and for the signed in demo account (DemoUserSeeder).
     */
    private function orderNotifications(): void
    {
        $reader = DemoNotifiable::current();

        if ($reader === null) {
            return;
        }

        $readers = [$reader];
        $account = User::query()->firstWhere('email', DemoUserSeeder::EMAIL);

        if ($account !== null && ! $account->is($reader)) {
            $readers[] = $account;
        }

        $ids = $this->faker->randomElements(array_column(array_filter($this->rows['shop_orders'], fn (array $row): bool => $row['deleted_at'] === null), 'id'), 6);

        foreach (Order::query()->with('customer')->withCount('orderItems')->whereIn('id', $ids)->orderBy('id')->get() as $order) {
            Notification::make()
                ->title('New order')
                ->icon('shopping-bag')
                ->body(($order->customer->name ?? 'A guest customer')." ordered {$order->order_items_count} products.")
                ->actions([Action::make('View')->url(OrderResource::getUrl('edit', ['record' => $order]))])
                ->sendToDatabase($readers);
        }
    }

    private function categories(): void
    {
        $id = 0;

        foreach (self::CATEGORIES as $position => [$name, $color, $children]) {
            $parent = ++$id;
            $this->category($parent, $name, $color, null, $position);

            foreach ($children as $childPosition => [$childName, $childColor]) {
                $this->category(++$id, $childName, $childColor, $parent, $childPosition);
            }
        }
    }

    private function category(int $id, string $name, string $color, ?int $parent, int $position): void
    {
        $this->categories[$name] = ['id' => $id, 'color' => $color, 'parent' => $parent];
        $at = $this->at($this->now->subDays(30 * 27)->addDays($id));

        $this->rows['shop_product_categories'][] = [
            'id' => $id,
            'parent_id' => $parent,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => '<p>'.$this->faker->sentence(12).'</p>',
            'position' => $position,
            'is_visible' => true,
            'color' => $color,
            'seo_title' => null,
            'seo_description' => null,
            'created_at' => $at,
            'updated_at' => $at,
        ];
    }

    private function brands(): void
    {
        foreach (self::BRANDS as $index => $name) {
            $id = $index + 1;
            $at = $this->at($this->now->subDays(30 * 27)->addDays($id));

            $this->rows['shop_brands'][] = [
                'id' => $id,
                'name' => $name,
                'slug' => Str::slug($name),
                // The reserved .example top-level domain, so no link leads to a real site.
                'website' => $id === self::BRAND_WITHOUT_WEBSITE ? null : 'https://'.Str::slug($name).'.example',
                'description' => '<p>'.$this->faker->paragraph().'</p>',
                'position' => 0,
                'is_visible' => ! in_array($id, [17, 18], true),
                'seo_title' => null,
                'seo_description' => null,
                'sort' => $id,
                'created_at' => $at,
                'updated_at' => $at,
            ];

            foreach (range(1, $this->faker->numberBetween(1, 3)) as $ignored) {
                $this->address(Brand::class, $id, $this->randomAddress());
            }
        }
    }

    private function products(): void
    {
        foreach (self::PRODUCTS as $index => [$name, $categoryName, $dollars]) {
            $id = $index + 1;
            $flagship = $id === 1;
            $category = $this->categories[$categoryName];
            $price = $dollars * 100;

            [$margin, $qty, $security] = match (true) {
                $flagship => [45, 120, 10],
                in_array($id, self::LOW_STOCK, true) => [$this->faker->numberBetween(30, 55), null, $this->faker->numberBetween(8, 15)],
                isset(self::OUTLIERS[$id]) => self::OUTLIERS[$id],
                default => [$this->faker->numberBetween(25, 60), null, $this->faker->numberBetween(5, 15)],
            };
            // Stock falls as margin rises (the margin chart's trend); low stock sits under its safety line.
            $qty ??= in_array($id, self::LOW_STOCK, true)
                ? $this->faker->numberBetween(0, $security - 1)
                : (int) round(130 - 1.6 * $margin) + $this->faker->numberBetween(-12, 12);

            $visible = ! in_array($id, self::HIDDEN_PRODUCTS, true);
            $created = $this->now->subDays(30 * 26)->addDays($id);
            $images = array_map(
                fn (int $n): string => "shop/products/{$id}-{$n}.jpg",
                range(1, $flagship ? 5 : $this->faker->numberBetween(1, 4)),
            );

            foreach ($images as $n => $path) {
                Storage::disk('public')->put($path, $this->drawImage($name, $category['color'], $n));
            }

            if ($visible) {
                $this->prices[$id] = $price;
            }

            $this->rows['shop_products'][] = [
                'id' => $id,
                'brand_id' => $this->faker->numberBetween(1, count(self::BRANDS)),
                'name' => $name,
                'slug' => Str::slug($name),
                'sku' => $this->faker->unique()->ean8(),
                'barcode' => $this->faker->unique()->ean13(),
                'description' => '<p>'.$this->faker->paragraph(4).'</p>',
                'qty' => $qty,
                'security_stock' => $security,
                'featured' => $flagship || $this->faker->boolean(15),
                'is_visible' => $visible,
                'old_price' => $flagship || $this->faker->boolean(40) ? $this->money((int) round($price * 1.2, -2)) : null,
                'price' => $this->money($price),
                'cost' => $this->money((int) round($price * (100 - $margin) / 100)),
                'type' => 'deliverable',
                'backorder' => $flagship || in_array($id, self::LOW_STOCK, true) && $qty === 0,
                'requires_shipping' => true,
                'published_at' => $visible ? $created->toDateString() : null,
                'seo_title' => $flagship ? $name.' | Studio sound at home' : null,
                'seo_description' => $flagship ? 'Closed-back over-ear headphones with a 40 hour battery and a fold-flat frame.' : null,
                'weight_value' => $this->money($this->faker->numberBetween(10, 2000)),
                'weight_unit' => 'kg',
                'height_value' => $flagship ? '21.50' : 0,
                'height_unit' => 'cm',
                'width_value' => $flagship ? '18.00' : 0,
                'width_unit' => 'cm',
                'depth_value' => $flagship ? '8.50' : 0,
                'depth_unit' => 'cm',
                'volume_value' => $flagship ? '3.29' : 0,
                'volume_unit' => 'l',
                'images' => json_encode($images),
                'created_at' => $this->at($created),
                'updated_at' => $this->at($created),
            ];

            // Its own category and that category's parent, sometimes a second one: children are linked,
            // so a filter on any category finds products (the demo links only parents).
            $linked = [$category['id'], $category['parent']];

            if ($flagship || $this->faker->boolean(40)) {
                $linked[] = $flagship ? $this->categories['Speakers']['id'] : $this->faker->numberBetween(1, 24);
            }

            foreach (array_values(array_unique(array_filter($linked))) as $categoryId) {
                $this->rows['shop_product_category_product'][] = [
                    'id' => count($this->rows['shop_product_category_product'] ?? []) + 1,
                    'product_category_id' => $categoryId,
                    'product_id' => $id,
                    'created_at' => $this->at($created),
                    'updated_at' => $this->at($created),
                ];
            }
        }
    }

    /**
     * Customers 1 to 3 are placed by hand; the rest grow over 24 windows of 30 days.
     *
     * @return list<array{0: int, 1: int}> [id, signed up at timestamp] of customers random orders may pick, by signup
     */
    private function customers(): array
    {
        $eligible = [];
        $curated = [
            self::VIP => ['Margot Fairweather', $this->now->subDays(30 * 24)->addDays(3), [CountryCode::Us, CountryCode::De, CountryCode::Gb]],
            self::DELETED_CUSTOMER => ['Desmond Hale', $this->now->subDays(30 * 10), [CountryCode::Ca]],
            self::CUSTOMER_WITHOUT_ORDERS => ['Priya Raman', $this->now->subDays(30 * 2), [CountryCode::In]],
        ];

        foreach ($curated as $id => [$name, $created, $countries]) {
            $this->customer($id, $name, $created, $countries);
        }

        $id = count($curated);

        foreach ($this->spread(1000 - count($curated), fn (int $window): float => 1 + 0.1 * $window) as [$from, $to]) {
            $created = CarbonImmutable::instance($this->faker->dateTimeBetween($from, $to));
            $count = $this->faker->numberBetween(1, 20);
            $countries = array_map(fn (): CountryCode => $this->pick(CountryCode::cases()), range(1, $count <= 15 ? 1 : ($count <= 19 ? 2 : 3)));
            $this->customer(++$id, $this->faker->name(), $created, $countries);
            $eligible[] = [$id, $created->getTimestamp()];
        }

        $eligible[] = [self::DELETED_CUSTOMER, $curated[self::DELETED_CUSTOMER][1]->getTimestamp()];
        usort($eligible, fn (array $a, array $b): int => [$a[1], $a[0]] <=> [$b[1], $b[0]]);

        return $eligible;
    }

    /** @param  list<CountryCode>  $countries */
    private function customer(int $id, string $name, CarbonImmutable $created, array $countries): void
    {
        $this->rows['shop_customers'][] = [
            'id' => $id,
            'name' => $name,
            // Unique by id, on the reserved example.com domain.
            'email' => Str::slug($name, '.').($id > 3 ? ".{$id}" : '').'@example.com',
            'photo' => null,
            // 555-0100 to 555-0199 are reserved for fiction in every North American area code.
            'phone' => sprintf('+1%d55501%02d', $this->pick([201, 212, 305, 312, 415, 503, 617, 702]), $this->faker->numberBetween(0, 99)),
            'birthday' => $this->faker->dateTimeBetween($this->now->subDays(365 * 70), $this->now->subDays(365 * 18))->format('Y-m-d'),
            'created_at' => $this->at($created),
            'updated_at' => $this->at($created),
            'deleted_at' => $id === self::DELETED_CUSTOMER ? $this->at($this->now->subDays(20)) : null,
        ];

        foreach ($countries as $country) {
            $address = $this->randomAddress($country);
            $this->customerAddresses[$id][] = $address;
            $this->address(Customer::class, $id, $address);
        }
    }

    /** @param  list<array{0: int, 1: int}>  $eligible */
    private function orders(array $eligible): void
    {
        $id = 0;

        foreach ([690, 630, 560, 500, 430, 370, 300, 240, 170, 110, 45, 12] as $index => $daysAgo) {
            $this->order(++$id, $this->now->subDays($daysAgo)->setTime(11, 20), self::VIP, euro: $index % 2 === 1);
        }

        $this->order(++$id, $this->now->subDays(5), $this->pickCustomer($eligible, $this->now->subDays(5)), OrderStatus::New);
        $this->order(++$id, $this->now->subDays(9), $this->pickCustomer($eligible, $this->now->subDays(9)), OrderStatus::Processing);
        $this->order(++$id, $this->now->subDays(40), $this->pickCustomer($eligible, $this->now->subDays(40)), deleted: true);
        $this->order(++$id, $this->now->subDays(20), null);

        // The last ten days carry a sale's extra orders, so every open status holds a working queue.
        $windows = [
            ...$this->spread(1100 - $id - self::SALE_ORDERS, fn (int $window, int $month): float => 1.1 ** $window * self::SEASON[$month]),
            ...array_fill(0, self::SALE_ORDERS, [$this->now->subDays(10), $this->now]),
        ];

        foreach ($windows as [$from, $to]) {
            $created = CarbonImmutable::instance($this->faker->dateTimeBetween($from, $to));
            $this->order(++$id, $created, $this->faker->boolean(8) ? null : $this->pickCustomer($eligible, $created));
        }
    }

    private function order(int $id, CarbonImmutable $created, ?int $customer, ?OrderStatus $status = null, bool $euro = false, bool $deleted = false): void
    {
        $status ??= $this->statusFor($created);
        $count = $this->weighted([1 => 30, 2 => 25, 3 => 20, 4 => 12, 5 => 8, 6 => 5]);
        $products = $this->faker->randomElements(array_keys($this->prices), $count);
        $total = 0;

        foreach ($products as $sort => $productId) {
            $qty = $this->weighted([1 => 70, 2 => 22, 3 => 8]);
            $total += $qty * $this->prices[$productId];

            $this->rows['shop_order_items'][] = [
                'id' => count($this->rows['shop_order_items'] ?? []) + 1,
                'order_id' => $id,
                'product_id' => $productId,
                'qty' => $qty,
                'unit_price' => $this->money($this->prices[$productId]),
                'sort' => $sort,
                'created_at' => $this->at($created),
                'updated_at' => $this->at($created),
            ];

            if ($customer !== null) {
                $this->buyers[$productId][] = [$customer, $created->getTimestamp()];
            }
        }

        $shipping = $total >= self::FREE_SHIPPING_FROM ? 0 : 695;
        $touched = min($created->addDays(match ($status) {
            OrderStatus::New => 0,
            OrderStatus::Processing, OrderStatus::Cancelled => 1,
            OrderStatus::Shipped => 3,
            OrderStatus::Delivered => 7,
        }), $this->now);

        $this->rows['shop_orders'][] = [
            'id' => $id,
            'customer_id' => $customer,
            'number' => sprintf('OR%06d', $this->faker->unique()->numberBetween(100_000, 999_999)),
            'total_price' => $this->money($total),
            'status' => $status->value,
            'shipping_price' => $this->money($shipping),
            'shipping_method' => $shipping === 0 ? 'free' : 'flat_rate',
            'notes' => $this->faker->boolean(15) ? '<p>'.$this->faker->sentence().'</p>' : null,
            'created_at' => $this->at($created),
            'updated_at' => $this->at($touched),
            'deleted_at' => $deleted ? $this->at($created->addDays(2)) : null,
        ];

        $this->rows['shop_order_addresses'][] = [
            'id' => $id,
            'addressable_type' => Order::class,
            'addressable_id' => $id,
            ...array_combine(['country', 'street', 'city', 'state', 'zip'], $customer === null ? $this->randomAddress() : $this->customerAddresses[$customer][0]),
            'created_at' => $this->at($created),
            'updated_at' => $this->at($created),
        ];

        if ($status === OrderStatus::Cancelled) {
            return;
        }

        // Paid at checkout, in full; one order in ten splits across two payments.
        $due = $total + $shipping;
        $first = $this->faker->boolean(10) ? (int) round($due * $this->faker->numberBetween(30, 70) / 100) : $due;
        $paidAt = $created->addMinutes($this->faker->numberBetween(1, 30));

        foreach (array_filter([$first, $due - $first]) as $part => $amount) {
            $method = PaymentMethod::from($this->weighted(['credit_card' => 45, 'paypal' => 20, 'apple_pay' => 15, 'google_pay' => 10, 'bank_transfer' => 10]));

            $this->rows['shop_payments'][] = [
                'id' => count($this->rows['shop_payments'] ?? []) + 1,
                'order_id' => $id,
                'reference' => sprintf('PAY-%08d', $this->faker->unique()->numberBetween(10_000_000, 99_999_999)),
                'provider' => $method === PaymentMethod::Paypal ? 'paypal' : 'stripe',
                'method' => $method->value,
                'amount' => $this->money($amount),
                // An order carries no currency; a payment in euros settles the same figure.
                'currency' => $euro ? 'EUR' : 'USD',
                'paid_at' => $this->at($paidAt->addMinutes($part)),
                'created_at' => $this->at($paidAt->addMinutes($part)),
                'updated_at' => $this->at($paidAt->addMinutes($part)),
            ];
        }
    }

    /**
     * New for a day or two, Processing up to five days, Shipped up to ten, then Delivered; one in
     * twenty older than a day is cancelled. So the dashboard's flagged orders (New three days or
     * more, Processing seven days or more) are only the two placed by hand.
     */
    private function statusFor(CarbonImmutable $created): OrderStatus
    {
        $hours = $created->diffInHours($this->now);

        return match (true) {
            $hours < 24 => OrderStatus::New,
            $this->faker->boolean(5) => OrderStatus::Cancelled,
            $hours < 48 => $this->faker->boolean(60) ? OrderStatus::New : OrderStatus::Processing,
            $hours < 5 * 24 => $this->faker->boolean(45) ? OrderStatus::Processing : OrderStatus::Shipped,
            $hours < 10 * 24 => $this->faker->boolean(75) ? OrderStatus::Shipped : OrderStatus::Delivered,
            default => OrderStatus::Delivered,
        };
    }

    /** Each comment's author bought the product, and wrote after ordering it. */
    private function comments(): void
    {
        $id = 0;

        foreach (array_keys(self::PRODUCTS) as $index) {
            $productId = $index + 1;
            $buyers = $this->buyers[$productId] ?? [];

            if ($buyers === []) {
                continue;
            }

            foreach (range(1, $productId === 1 ? 10 : $this->faker->numberBetween(6, 12)) as $ignored) {
                [$customer, $orderedAt] = $this->pick($buyers);
                $at = $this->at(min(CarbonImmutable::createFromTimestamp($orderedAt)->addDays($this->faker->numberBetween(3, 30)), $this->now));

                $this->rows['comments'][] = [
                    'id' => ++$id,
                    'customer_id' => $customer,
                    'commentable_type' => Product::class,
                    'commentable_id' => $productId,
                    'title' => rtrim($this->faker->sentence($this->faker->numberBetween(3, 6)), '.'),
                    'content' => '<p>'.$this->faker->paragraph().'</p>',
                    'is_visible' => $this->faker->boolean(85),
                    'created_at' => $at,
                    'updated_at' => $at,
                ];
            }
        }
    }

    /**
     * Splits a count over 24 windows of 30 days ending now by weight (largest remainder, so the counts
     * are exact), and returns one [from, to] window per row to date. Whole days, not calendar months,
     * so the rows are the same on any day of a month; the season follows the month a window stands for.
     *
     * @param  callable(int, int): float  $weight  window index (0 oldest) and calendar month to weight
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function spread(int $count, callable $weight): array
    {
        $windows = array_map(fn (int $i): array => [
            $this->now->subDays(30 * (24 - $i)),
            $this->now->subDays(30 * (23 - $i)),
        ], range(0, 23));
        $weights = array_map(fn (int $i): float => $weight($i, ($this->now->month + $i) % 12 + 1), range(0, 23));
        $shares = array_map(fn (float $w): float => $count * $w / array_sum($weights), $weights);
        $counts = array_map(fn (float $share): int => (int) floor($share), $shares);
        $remainders = array_map(fn (float $share, int $floor): float => $share - $floor, $shares, $counts);
        arsort($remainders);

        foreach (array_slice(array_keys($remainders), 0, $count - array_sum($counts)) as $i) {
            $counts[$i]++;
        }

        $rows = [];

        foreach ($counts as $i => $n) {
            for ($k = 0; $k < $n; $k++) {
                $rows[] = $windows[$i];
            }
        }

        return $rows;
    }

    /** @param  list<array{0: int, 1: int}>  $eligible */
    private function pickCustomer(array $eligible, CarbonImmutable $at): ?int
    {
        // Customers are sorted by signup, so those who existed at $at are a prefix.
        $signedUp = count(array_filter($eligible, fn (array $customer): bool => $customer[1] <= $at->getTimestamp()));

        return $signedUp === 0 ? null : $eligible[$this->faker->numberBetween(0, $signedUp - 1)][0];
    }

    /**
     * One of the items, drawn exactly as faker's randomElement() draws it (one mt_rand over the
     * indexes), so the seeded rows are unchanged, but typed.
     *
     * @template T
     *
     * @param  array<T>  $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        if ($items === []) {
            throw new LogicException('Nothing to pick from.');
        }

        return $items[array_keys($items)[$this->faker->numberBetween(0, count($items) - 1)]];
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $weights
     * @return TKey
     */
    private function weighted(array $weights): int|string
    {
        $draw = $this->faker->numberBetween(1, array_sum($weights));

        foreach ($weights as $value => $weight) {
            if (($draw -= $weight) <= 0) {
                return $value;
            }
        }

        throw new LogicException('No positive weight to draw from.');
    }

    /**
     * A state only for the United States: faker's are American, and a German address has none.
     *
     * @return array{0: string, 1: string, 2: string, 3: string|null, 4: string} country, street, city, state, zip
     */
    private function randomAddress(?CountryCode $country = null): array
    {
        $country ??= $this->pick(CountryCode::cases());

        return [
            $country->value,
            $this->faker->streetAddress(),
            $this->faker->city(),
            $country === CountryCode::Us ? $this->pick(['California', 'Colorado', 'Illinois', 'Massachusetts', 'New York', 'Oregon', 'Texas', 'Washington']) : null,
            $this->faker->postcode(),
        ];
    }

    /** @param  array{0: string, 1: string, 2: string, 3: string|null, 4: string}  $address */
    private function address(string $type, int $owner, array $address): void
    {
        $id = count($this->rows['shop_addresses'] ?? []) + 1;
        $at = $this->at($this->now->subDays(30 * 24));

        $this->rows['shop_addresses'][] = [
            'id' => $id,
            ...array_combine(['country', 'street', 'city', 'state', 'zip'], $address),
            'created_at' => $at,
            'updated_at' => $at,
        ];
        $this->rows['shop_addressables'][] = ['address_id' => $id, 'addressable_type' => $type, 'addressable_id' => $owner];
    }

    /**
     * A JPEG, the one type the images field accepts: a gradient in the category's colour with the
     * product's initials. GD's own encoder at a fixed quality, so a run writes the same bytes. BlogSeeder draws its post covers with it.
     */
    public function drawImage(string $name, string $color, int $n): string
    {
        $initials = Str::upper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice(explode(' ', $name), 0, 2))));
        $channels = array_map(fn (string $pair): int => (int) hexdec($pair), str_split(substr($color, 1), 2));
        $image = imagecreatetruecolor(400, 400);

        // From the colour at one edge to the colour over slate at the other, turning per image.
        foreach (range(0, 399) as $line) {
            $mix = ($n % 2 === 0 ? $line : 400 - $line) / 400 * 0.65;
            [$red, $green, $blue] = array_map(fn (int $channel, int $slate): int => max(0, min(255, (int) round($channel + ($slate - $channel) * $mix))), $channels, [15, 23, 42]);
            $shade = $this->colour($image, $red, $green, $blue);
            $n < 2 ? imageline($image, 0, $line, 400, $line, $shade) : imageline($image, $line, 0, $line, 400, $shade);
        }

        // GD's built in font, drawn small and scaled up: no font file to ship.
        $glyphs = imagecreatetruecolor(max(1, imagefontwidth(5) * strlen($initials)), max(1, imagefontheight(5)));
        imagecolortransparent($glyphs, $this->colour($glyphs, 0, 0, 0));
        imagestring($glyphs, 5, 0, 0, $initials, $this->colour($glyphs, 255, 255, 255));
        $width = 100 * strlen($initials);
        imagecopyresized($image, $glyphs, intdiv(400 - $width, 2), 120, 0, 0, $width, 160, imagesx($glyphs), imagesy($glyphs));

        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * @param  int<0, 255>  $red
     * @param  int<0, 255>  $green
     * @param  int<0, 255>  $blue
     */
    private function colour(\GdImage $image, int $red, int $green, int $blue): int
    {
        $colour = imagecolorallocate($image, $red, $green, $blue);

        // Black is 0 on a true colour image, so only false is the failure.
        return $colour === false ? throw new \RuntimeException('GD could not allocate a colour.') : $colour;
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function at(CarbonImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s');
    }
}
