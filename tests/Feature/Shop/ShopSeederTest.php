<?php

use App\Enums\CurrencyCode;
use App\Enums\OrderStatus;
use App\Models\Comment;
use App\Models\Shop\Address;
use App\Models\Shop\Brand;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\OrderAddress;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Payment;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use App\Models\User;
use App\Support\DemoNotifiable;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ShopSeeder;
use Faker\Factory;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const SHOP_TABLES = [
    'shop_brands' => 'id', 'shop_product_categories' => 'id', 'shop_products' => 'id', 'shop_product_category_product' => 'id',
    'shop_customers' => 'id', 'shop_addresses' => 'id', 'shop_addressables' => 'address_id', 'shop_orders' => 'id',
    'shop_order_items' => 'id', 'shop_order_addresses' => 'id', 'shop_payments' => 'id', 'comments' => 'id',
];

/** Every row of every shop table and every drawn image, as one digest. */
function shopChecksum(): string
{
    $rows = array_map(fn (string $key, string $table): string => DB::table($table)->orderBy($key)->get()->toJson(), SHOP_TABLES, array_keys(SHOP_TABLES));
    $images = array_map(fn (string $path): string => $path.sha1((string) Storage::disk('public')->get($path)), Storage::disk('public')->allFiles('shop'));

    return sha1(implode("\n", [...$rows, ...$images]));
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00:00'));
    Storage::fake('public');
});

it('seeds byte identical data into two fresh databases under a frozen clock', function () {
    $this->seed(ShopSeeder::class);
    $first = shopChecksum();

    $path = tempnam(sys_get_temp_dir(), 'shop-twin-');
    config(['database.connections.shop_twin' => [...config('database.connections.sqlite'), 'database' => $path]]);

    try {
        Artisan::call('migrate', ['--database' => 'shop_twin', '--force' => true]);
        $disk = Storage::fake('public');
        DB::setDefaultConnection('shop_twin');
        // A Faker\Generator calls mt_srand() when destroyed. Leave one in a reference cycle, as an earlier
        // test does, and let the collector run mid-seed, as it does in a long suite.
        Storage::set('public', new class($disk->getDriver(), $disk->getAdapter(), $disk->getConfig()) extends FilesystemAdapter
        {
            public function put($path, $contents, $options = []): string|bool
            {
                gc_collect_cycles();

                return parent::put($path, $contents, $options);
            }
        });
        $stray = new stdClass;
        $stray->self = $stray;
        $stray->faker = Factory::create();
        unset($stray);
        $this->seed(ShopSeeder::class);
        $second = shopChecksum();
    } finally {
        DB::setDefaultConnection('sqlite');
        DB::purge('shop_twin');
        unlink($path);
    }

    expect($second)->toBe($first)
        ->and(array_map(fn (string $table): int => DB::table($table)->count(), array_keys(SHOP_TABLES)))
        ->toMatchArray([20, 24, 60]);
});

it('sends the demo reader six "New order" notifications, each with the demo seeder\'s View action to its order', function () {
    $reader = User::factory()->create(['email' => DemoNotifiable::EMAIL]);

    $this->seed(ShopSeeder::class);

    $stored = $reader->notifications()->get()->pluck('data');

    expect($stored)->toHaveCount(6)
        ->and($stored->pluck('title')->unique()->all())->toBe(['New order'])
        ->and($stored->every(fn (array $data): bool => preg_match('#^/shop/orders/(\d+)/edit$#', $data['actions'][0]['props']['url'], $match) === 1
            && $data['actions'][0]['props']['label'] === 'View'
            && str_ends_with($data['body'], ' ordered '.Order::query()->findOrFail($match[1])->orderItems()->count().' products.')))->toBeTrue();
});

it('seeds the planned volumes', function () {
    $this->seed(ShopSeeder::class);

    expect(Brand::count())->toBe(20)
        ->and(ProductCategory::count())->toBe(24)
        ->and(ProductCategory::whereNull('parent_id')->count())->toBe(6)
        ->and(Product::count())->toBe(60)
        ->and(Customer::withTrashed()->count())->toBe(1000)
        ->and(Order::withTrashed()->count())->toBe(1100)
        // The demo seeds `OR` and digits; only orders made in the app take its `OR-` form.
        ->and(Order::withTrashed()->pluck('number')->reject(fn (string $number): bool => preg_match('/^OR\d{6}$/', $number) === 1)->all())->toBe([])
        ->and(Storage::disk('public')->allFiles('shop/products'))->not->toBeEmpty();
});

it('draws every product image as a JPEG the images field accepts', function () {
    $this->seed(ShopSeeder::class);

    $paths = Product::query()->pluck('images')->flatten();
    $types = $paths->map(fn (string $path): string => (string) Storage::disk('public')->mimeType($path))->unique()->values()->all();

    expect($paths)->toHaveCount(count(Storage::disk('public')->allFiles('shop/products')))
        ->and($types)->toBe(['image/jpeg'])
        ->and(getimagesizefromstring((string) Storage::disk('public')->get($paths->first()))[0])->toBe(400);

    // The upload route takes a seeded image back: the field accepts what the seeder draws.
    Storage::fake('local');
    $this->post(route('shop.products.images'), ['field' => 'images', 'file' => UploadedFile::fake()->createWithContent('1-1.jpg', (string) Storage::disk('public')->get($paths->first()))], ['Accept' => 'application/json'])
        ->assertOk();
});

it('keeps every order total equal to its items, at the product price', function () {
    $this->seed(ShopSeeder::class);

    $orders = Order::withTrashed()->with('orderItems.product')->get();
    $wrongTotals = $orders->filter(fn (Order $order): bool => $order->orderItems->isEmpty()
        || round($order->orderItems->sum(fn ($item): float => $item->qty * $item->unit_price), 2) !== round((float) $order->total_price, 2));
    $wrongPrices = $orders->flatMap->orderItems->filter(fn ($item): bool => (float) $item->unit_price !== (float) $item->product->price);
    $repeated = $orders->filter(fn (Order $order): bool => $order->orderItems->pluck('product_id')->duplicates()->isNotEmpty());

    expect($wrongTotals)->toBeEmpty()->and($wrongPrices)->toBeEmpty()->and($repeated)->toBeEmpty();
});

it('never takes more payment than an order owes, and takes it all unless cancelled', function () {
    $this->seed(ShopSeeder::class);

    $mismatched = Order::withTrashed()->withSum('payments', 'amount')->get()->filter(function (Order $order): bool {
        $paid = round((float) $order->payments_sum_amount, 2);
        $owed = round((float) $order->total_price + (float) $order->shipping_price, 2);

        return $order->status === OrderStatus::Cancelled ? $paid !== 0.0 : $paid !== $owed;
    });

    expect($mismatched)->toBeEmpty()
        ->and(DB::table('shop_payments')->whereColumn('paid_at', '<', 'created_at')->count())->toBe(0);
});

it('fits each order status to its age, so only the two placed orders are flagged', function () {
    $this->seed(ShopSeeder::class);

    // The dashboard's flagged query: New three days or more, Processing seven days or more.
    $flagged = Order::query()
        ->where(fn ($query) => $query
            ->where(fn ($q) => $q->where('status', OrderStatus::New)->where('created_at', '<=', now()->subDays(3)))
            ->orWhere(fn ($q) => $q->where('status', OrderStatus::Processing)->where('created_at', '<=', now()->subDays(7))))
        ->pluck('id')->all();

    $ageLimits = [OrderStatus::New->value => 2, OrderStatus::Processing->value => 5, OrderStatus::Shipped->value => 10];
    $tooOld = Order::withTrashed()->whereNotIn('id', [ShopSeeder::STUCK_NEW_ORDER, ShopSeeder::STUCK_PROCESSING_ORDER])->get()
        ->filter(fn (Order $order): bool => isset($ageLimits[$order->status->value]) && $order->created_at->lt(now()->subDays($ageLimits[$order->status->value])));
    $tooYoung = Order::where('status', OrderStatus::Delivered)->where('created_at', '>', now()->subDays(5))->count();

    expect($flagged)->toBe([ShopSeeder::STUCK_NEW_ORDER, ShopSeeder::STUCK_PROCESSING_ORDER])
        ->and($tooOld)->toBeEmpty()
        ->and($tooYoung)->toBe(0)
        ->and(Order::pluck('status')->unique()->count())->toBe(5);
});

it('gives every status tab a working queue and charges shipping on most orders', function () {
    $this->seed(ShopSeeder::class);

    expect(Order::query()->toBase()->selectRaw('status, count(*) as orders')->groupBy('status')->orderBy('status')->pluck('orders', 'status')->all())
        ->toBe(['cancelled' => 62, 'delivered' => 916, 'new' => 27, 'processing' => 31, 'shipped' => 63])
        ->and(Order::query()->where('shipping_price', '>', 0)->count())->toBe(747)
        ->and(Order::query()->where('shipping_price', 0)->where('total_price', '<', ShopSeeder::FREE_SHIPPING_FROM / 100)->count())->toBe(0);
});

it('dates no order before its customer signed up, nor in the future', function () {
    $this->seed(ShopSeeder::class);

    $early = DB::table('shop_orders')->join('shop_customers', 'shop_customers.id', '=', 'shop_orders.customer_id')
        ->whereColumn('shop_orders.created_at', '<', 'shop_customers.created_at')->count();
    $commentBeforeSignup = DB::table('comments')->join('shop_customers', 'shop_customers.id', '=', 'comments.customer_id')
        ->whereColumn('comments.created_at', '<', 'shop_customers.created_at')->count();

    expect($early)->toBe(0)
        ->and($commentBeforeSignup)->toBe(0)
        ->and(DB::table('shop_orders')->where('created_at', '>', now())->count())->toBe(0)
        ->and(DB::table('shop_customers')->where('created_at', '>', now())->count())->toBe(0);
});

it('never seeds negative stock, and exactly seven products sit below safety stock', function () {
    $this->seed(ShopSeeder::class);

    expect(Product::min('qty'))->toBeGreaterThanOrEqual(0)
        ->and(Product::whereColumn('qty', '<', 'security_stock')->orderBy('id')->pluck('id')->all())->toBe(ShopSeeder::LOW_STOCK)
        ->and(Product::whereColumn('qty', '<', 'security_stock')->count())->toBe(7);
});

it('spreads orders over 24 windows of 30 days on a seasonal, growing curve', function () {
    $this->seed(ShopSeeder::class);

    $windows = collect(range(0, 23))->map(fn (int $i): int => Order::withTrashed()
        ->whereBetween('created_at', [now()->subDays(30 * (24 - $i)), now()->subDays(30 * (23 - $i))])->count());

    expect(Order::withTrashed()->where('created_at', '<', now()->subDays(30 * 24))->count())->toBe(0)
        ->and($windows->min())->toBeGreaterThan(0)
        // The window standing for December 2025 (to 20 December) against the one for March 2026: the peak and the trough.
        ->and($windows[12])->toBeGreaterThan(1.5 * $windows[15])
        ->and($windows->slice(12)->sum())->toBeGreaterThan($windows->take(12)->sum());
});

it('seeds the curated rows', function () {
    $this->seed(ShopSeeder::class);

    $flagship = Product::with('productCategories', 'comments')->findOrFail(1);
    $vip = Customer::with('addresses', 'orders', 'payments')->findOrFail(ShopSeeder::VIP);

    expect($flagship->featured && $flagship->backorder && $flagship->is_visible)->toBeTrue()
        ->and($flagship->qty)->toBeGreaterThan($flagship->security_stock)
        ->and($flagship->images)->toHaveCount(5)
        ->and(collect($flagship->images)->every(fn (string $path): bool => Storage::disk('public')->exists($path)))->toBeTrue()
        ->and($flagship->productCategories)->toHaveCount(3)
        ->and($flagship->comments)->toHaveCount(10)
        ->and(collect(['old_price', 'cost', 'seo_title', 'seo_description', 'weight_value', 'height_value', 'width_value', 'depth_value', 'volume_value'])
            ->filter(fn (string $field): bool => blank($flagship->{$field}) || $flagship->{$field} == 0)->all())->toBe([])
        ->and($vip->addresses->pluck('country')->unique())->toHaveCount(3)
        ->and($vip->orders)->toHaveCount(12)
        ->and($vip->payments->pluck('currency')->unique()->sortBy('value')->values()->all())->toBe([CurrencyCode::Eur, CurrencyCode::Usd])
        ->and(Customer::find(ShopSeeder::DELETED_CUSTOMER))->toBeNull()
        ->and(Customer::withTrashed()->find(ShopSeeder::DELETED_CUSTOMER)?->trashed())->toBeTrue()
        ->and(Customer::findOrFail(ShopSeeder::CUSTOMER_WITHOUT_ORDERS)->orders()->count())->toBe(0)
        ->and(Order::find(ShopSeeder::DELETED_ORDER))->toBeNull()
        ->and(Order::withTrashed()->find(ShopSeeder::DELETED_ORDER)?->trashed())->toBeTrue()
        ->and(Order::findOrFail(ShopSeeder::GUEST_ORDER)->customer_id)->toBeNull()
        ->and(Brand::whereNull('website')->pluck('id')->all())->toBe([ShopSeeder::BRAND_WITHOUT_WEBSITE]);

    // Positive control for the low stock rows above: the outliers sit at their planted margin and stock.
    foreach (ShopSeeder::OUTLIERS as $id => [$margin, $qty]) {
        $product = Product::findOrFail($id);
        expect((int) round(100 * ($product->price - $product->cost) / $product->price))->toBe($margin)
            ->and($product->qty)->toBe($qty);
    }
});

it('resolves every relation', function () {
    $this->seed(ShopSeeder::class);

    $order = Order::with('customer.addresses', 'orderItems.product.brand', 'payments', 'address')->findOrFail(ShopSeeder::VIP);
    $child = ProductCategory::with('parent', 'products')->whereNotNull('parent_id')->firstOrFail();
    $comment = Comment::with('customer', 'commentable')->firstOrFail();

    expect($order->customer?->id)->toBe(ShopSeeder::VIP)
        ->and($order->orderItems->every(fn ($item): bool => $item->product?->brand instanceof Brand))->toBeTrue()
        ->and($order->payments)->not->toBeEmpty()
        ->and($order->address?->country)->toBe($order->customer->addresses->first()?->country)
        ->and($order->address?->street)->toBe($order->customer->addresses->first()?->street)
        ->and($child->parent?->parent_id)->toBeNull()
        ->and($child->products)->not->toBeEmpty()
        ->and($comment->commentable)->toBeInstanceOf(Product::class)
        ->and($comment->customer)->toBeInstanceOf(Customer::class)
        ->and(Brand::with('addresses')->findOrFail(1)->addresses)->not->toBeEmpty()
        ->and(Address::with('customers')->whereHas('customers')->firstOrFail()->customers)->toHaveCount(1)
        ->and(Order::findOrFail(1)->status)->toBeInstanceOf(OrderStatus::class);
});

it('keeps the shop out of DatabaseSeeder under test, leaving its rows and ids unchanged', function () {
    $this->seed(DatabaseSeeder::class);

    expect(DB::table('users')->count())->toBe(51)
        ->and(DB::table('users')->where('id', 1)->value('email'))->toBe('owner@example.com')
        ->and(DB::table('projects')->count())->toBe(12)
        ->and(DB::table('tasks')->count())->toBe(17)
        ->and(DB::table('teams')->count())->toBe(3)
        ->and(DB::table('labels')->count())->toBe(5)
        ->and(array_sum(array_map(fn (string $table): int => DB::table($table)->count(), array_keys(SHOP_TABLES))))->toBe(0);
});

it('builds every shop model from its factory, pricing items from the product', function () {
    $item = OrderItem::factory()->create();
    $payment = Payment::factory()->create(['order_id' => $item->order_id]);

    expect((float) $item->unit_price)->toBe((float) $item->product->price)
        ->and(Brand::factory()->create()->slug)->not->toBeEmpty()
        ->and(ProductCategory::factory()->create()->color)->toStartWith('#')
        ->and(Address::factory()->create()->country)->toHaveLength(2)
        ->and(OrderAddress::factory()->create()->addressable)->toBeInstanceOf(Order::class)
        ->and(Comment::factory()->create()->commentable)->toBeInstanceOf(Product::class)
        ->and($payment->currency)->toBe(CurrencyCode::Usd)
        ->and($payment->order->status)->toBe(OrderStatus::New)
        ->and($payment->order->number)->toMatch('/^OR\d{6}$/');
});
