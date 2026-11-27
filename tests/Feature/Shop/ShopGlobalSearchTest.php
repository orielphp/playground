<?php

use App\Models\Shop\Brand;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use Illuminate\Support\Facades\Storage;

// Every Shop resource answers the global search, with the demo's detail lines: a product names its
// brand, an order its customer, and brands, categories and customers carry none.

/** @return array<string, list<array{0: string, 1: array<string, string>|null, 2: string}>> Each group's results. */
function shopSearch(string $term): array
{
    return collect(test()->getJson('/oriel/search?search='.urlencode($term))->assertOk()->json('groups'))
        ->mapWithKeys(fn (array $group): array => [$group['label'] => array_map(fn (array $result): array => [$result['title'], $result['details'] ?? null, $result['url']], $group['results'])])
        ->all();
}

it('finds a record of each Shop resource, with each one\'s detail lines and edit link', function () {
    Storage::fake('public');
    $brand = Brand::factory()->create(['name' => 'Cedar Works']);
    $category = ProductCategory::factory()->create(['name' => 'Cedar goods']);
    $product = Product::factory()->create(['name' => 'Cedar Phone Mount', 'brand_id' => $brand->id]);
    $customer = Customer::factory()->create(['name' => 'Cedric Cedar', 'email' => 'cedric@example.com']);
    $order = Order::factory()->create(['customer_id' => $customer->id]);

    expect(array_intersect_key(shopSearch('cedar'), array_flip(['Brands', 'Product Categories', 'Products', 'Customers', 'Orders'])))->toEqual([
        'Brands' => [['Cedar Works', null, "/shop/brands/{$brand->id}/edit"]],
        'Product Categories' => [['Cedar goods', null, "/shop/categories/{$category->id}/edit"]],
        'Products' => [['Cedar Phone Mount', ['Brand' => 'Cedar Works'], "/shop/products/{$product->id}/edit"]],
        'Customers' => [['Cedric Cedar', null, "/shop/customers/{$customer->id}/edit"]],
        'Orders' => [[$order->number, ['Customer' => 'Cedric Cedar'], "/shop/orders/{$order->id}/edit"]],
    ])
        ->and(shopSearch('cedric@example')['Customers'] ?? null)->toBe([['Cedric Cedar', null, "/shop/customers/{$customer->id}/edit"]]);
});

it('leaves a soft deleted customer and order out of the results', function () {
    $customer = Customer::factory()->create(['name' => 'Gone Away']);
    Order::factory()->create(['customer_id' => $customer->id])->delete();
    $customer->delete();

    expect(shopSearch('Gone Away'))->toBe([]);
});
