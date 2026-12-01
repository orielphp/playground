<?php

use App\Models\Shop\Order;
use App\Models\Shop\Product;

// The product and order forms lay their sections out in two stacked columns, as the demo's Group columns do. A stack
// keeps the form's own gap between its sections (gap-4), so the sections never touch.

/**
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function shopFormStacks(array $node): array
{
    $stacks = ($node['type'] ?? null) === 'stack' ? [$node] : [];

    foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
        foreach ($children as $child) {
            $stacks = [...$stacks, ...shopFormStacks($child)];
        }
    }

    return $stacks;
}

it('spaces the sections of each stacked form column as the form spaces its own', function (string $url) {
    $url = strtr($url, ['{product}' => (string) Product::factory()->create()->id, '{order}' => (string) Order::factory()->create()->id]);
    $stacks = shopFormStacks(findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'form'));

    expect($stacks)->not->toBe([])
        ->and(array_map(fn (array $stack): mixed => $stack['props']['gap'] ?? null, $stacks))->each->toBe(4);
})->with([
    'product create' => ['/shop/products/create'],
    'product edit' => ['/shop/products/{product}/edit'],
    'order edit' => ['/shop/orders/{order}/edit'],
]);
