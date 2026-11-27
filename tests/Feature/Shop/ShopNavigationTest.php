<?php

use App\Models\Shop\Order;
use Carbon\CarbonImmutable;
use Database\Seeders\ShopSeeder;
use Illuminate\Support\Facades\Storage;

// The Shop group in the sidebar, over the seeded shop: placed before Work, Products badged with
// the seeder's seven products below safety stock and Orders with its new orders.

it('places the Shop group after the ungrouped items and before Work, with the low stock and new orders badges, in the demo\'s order', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00:00'));
    Storage::fake('public');
    $this->seed(ShopSeeder::class);

    $groups = shopProps('/shop/products')['orielNavigation']['groups'];

    expect(array_map(fn (array $group): ?string => $group['label'] ?? null, $groups))->toBe([null, 'Shop', 'HR', 'Projects', 'Blog', 'Work', 'People', 'Settings', 'Forms', 'Tables', 'Showcase'])
        ->and($groups[1]['items'])->toBe([
            ['label' => 'Products', 'url' => '/shop/products', 'icon' => 'package', 'badge' => ['value' => '7', 'tooltip' => 'Below safety stock']],
            ['label' => 'Orders', 'url' => '/shop/orders', 'icon' => 'shopping-bag', 'badge' => ['value' => '16']],
            ['label' => 'Customers', 'url' => '/shop/customers', 'icon' => 'users'],
            ['label' => 'Brands', 'url' => '/shop/brands', 'icon' => 'bookmark'],
            ['label' => 'Product Categories', 'url' => '/shop/categories', 'icon' => 'tag'],
        ])
        ->and(Order::query()->where('status', 'new')->count())->toBe(16);
});
