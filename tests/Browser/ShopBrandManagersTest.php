<?php

declare(strict_types=1);

use App\Models\Shop\Address;
use App\Models\Shop\Brand;
use App\Models\Shop\Product;

// A brand's two relation managers drawn as tabs, as v5 draws them: each tab's region fills its own
// panel, and the open tab rides the `relation` parameter so a visit lands on it.

it('opens the brand\'s products tab first, switches to its addresses and lands there again from the url', function () {
    $brand = Brand::factory()->create(['name' => 'Acme']);
    Product::factory()->create(['brand_id' => $brand->id, 'name' => 'Trail runner']);
    $brand->addresses()->attach(Address::factory()->create(['street' => '1 Harbour Road']));

    $page = withoutMotion(visit("/shop/brands/{$brand->id}/edit"))
        ->assertSee('Trail runner')
        ->assertDontSee('1 Harbour Road')
        ->assertNoAccessibilityIssues()
        ->click('[data-oriel-tab-trigger="addresses"]')
        ->assertSee('1 Harbour Road')
        ->assertDontSee('Trail runner')
        ->assertNoAccessibilityIssues();

    expect($page->script('new URLSearchParams(location.search).get("relation")'))->toBe('addresses');

    withoutMotion(visit("/shop/brands/{$brand->id}/edit?relation=addresses"))
        ->assertSee('1 Harbour Road')
        ->assertDontSee('Trail runner')
        ->assertNoJavaScriptErrors();
});
