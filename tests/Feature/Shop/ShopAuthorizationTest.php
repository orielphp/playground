<?php

use App\Models\Shop\Brand;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

// The Shop's own table routes answer the refusals ADR-0155 gives the routes `routes()` registers:
// `viewAny` first, then each write's own ability. Each case checks nothing was written.

/** @return array<string, array{0: string, 1: string, 2: Closure(): array<string, mixed>}> */
function shopTableRoutes(): array
{
    return [
        'product visibility' => ['post', '/shop/products/{product}/visibility', fn (): array => []],
        'product price' => ['patch', '/shop/products/{product}/price', fn (): array => ['price' => '1.00']],
        'product stock' => ['patch', '/shop/products/{product}/stock', fn (): array => ['qty' => 1]],
        'product bulk visibility' => ['post', '/shop/products/bulk-visibility', fn (): array => ['mode' => 'all', 'is_visible' => '0']],
        'product bulk delete' => ['delete', '/shop/products/bulk-delete', fn (): array => ['mode' => 'all']],
        'brand visibility' => ['post', '/shop/brands/{brand}/visibility', fn (): array => []],
        'brand reorder' => ['post', '/shop/brands/reorder', fn (): array => ['keys' => []]],
        'brand bulk delete' => ['delete', '/shop/brands/bulk-delete', fn (): array => ['mode' => 'all']],
        'category visibility' => ['post', '/shop/categories/{category}/visibility', fn (): array => []],
        'category bulk delete' => ['delete', '/shop/categories/bulk-delete', fn (): array => ['mode' => 'all']],
    ];
}

/** @return array{product: Product, brand: Brand, category: ProductCategory, snapshot: Closure(): array<string, mixed>} */
function shopAuthorizationRecords(): array
{
    $brand = Brand::factory()->create(['is_visible' => true, 'sort' => 1]);
    $category = ProductCategory::factory()->create(['is_visible' => true]);
    $product = Product::factory()->create(['brand_id' => $brand->id, 'is_visible' => true, 'price' => 50, 'qty' => 9]);

    return [
        'product' => $product,
        'brand' => $brand,
        'category' => $category,
        'snapshot' => fn (): array => [
            Product::query()->get(['id', 'is_visible', 'price', 'qty'])->toArray(),
            Brand::query()->get(['id', 'is_visible', 'sort'])->toArray(),
            ProductCategory::query()->get(['id', 'is_visible'])->toArray(),
        ],
    ];
}

function shopRouteUrl(string $url, array $records): string
{
    return strtr($url, ['{product}' => $records['product']->id, '{brand}' => $records['brand']->id, '{category}' => $records['category']->id]);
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
})->with(array_intersect_key(shopTableRoutes(), array_flip(['product visibility', 'product price', 'product stock', 'product bulk visibility', 'brand visibility', 'category visibility'])));

it('answers 403 on each bulk delete for a reader deleteAny refuses, and deletes nothing', function (string $method, string $url, Closure $body) {
    $records = shopAuthorizationRecords();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'deleteAny' ? false : null);

    $this->json($method, shopRouteUrl($url, $records), $body())->assertForbidden();

    expect([Product::query()->count(), Brand::query()->count(), ProductCategory::query()->count()])->toBe([1, 1, 1]);
})->with(array_intersect_key(shopTableRoutes(), array_flip(['product bulk delete', 'brand bulk delete', 'category bulk delete'])));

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
]);

it('lets an allowed reader through every table route', function () {
    $records = shopAuthorizationRecords();
    $this->actingAs(User::factory()->create());

    $this->post(shopRouteUrl('/shop/products/{product}/visibility', $records))->assertRedirect();
    $this->post(shopRouteUrl('/shop/brands/{brand}/visibility', $records))->assertRedirect();
    $this->post(shopRouteUrl('/shop/categories/{category}/visibility', $records))->assertRedirect();

    expect([$records['product']->fresh()->is_visible, $records['brand']->fresh()->is_visible, $records['category']->fresh()->is_visible])->toBe([false, false, false]);
});
