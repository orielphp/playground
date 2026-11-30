<?php

use App\Enums\CountryCode;
use App\Enums\OrderStatus;
use App\Models\Shop\Address;
use App\Models\Shop\Brand;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

// What the Shop's routes write beyond one record: select all matching under a search, the low
// stock rule, writes a manager scopes to its owner, and what an enum draws.

it('sets the visibility of every product the search matches, less the deselected, under select all', function () {
    [$alpha, $beta] = Product::factory()->count(2)->sequence(['name' => 'Alpha boot'], ['name' => 'Beta boot'])->create(['is_visible' => true]);
    $gamma = Product::factory()->create(['name' => 'Gamma sock', 'is_visible' => true]);
    $delta = Product::factory()->create(['name' => 'Delta boot', 'is_visible' => true]);

    $this->post('/shop/products/_oriel/call/toggle_visibility?bulk=1&search=boot', ['mode' => 'all', 'deselected' => [(string) $delta->id], 'is_visible' => '0'])->assertRedirect();

    expect(Product::query()->orderBy('name')->pluck('is_visible', 'name')->all())
        ->toBe(['Alpha boot' => false, 'Beta boot' => false, 'Delta boot' => true, 'Gamma sock' => true]);
});

it('deletes every category the search matches under select all, and keeps the rest', function () {
    ProductCategory::factory()->count(2)->sequence(['name' => 'Boots'], ['name' => 'Snow boots'])->create();
    ProductCategory::factory()->create(['name' => 'Socks']);

    $this->post('/shop/categories/_oriel/call/deleteBulk?bulk=1&search=boot', ['mode' => 'all'])->assertRedirect();

    expect(ProductCategory::query()->pluck('name')->all())->toBe(['Socks']);
});

it('counts a product as low stock only below its safety stock, never at it', function () {
    Product::factory()->create(['qty' => 4, 'security_stock' => 5]);
    Product::factory()->create(['qty' => 5, 'security_stock' => 5]);
    Product::factory()->create(['qty' => 9, 'security_stock' => 5]);

    // Read from each response: the count is taken once a request, so the next request sees the write.
    $badge = fn (): string => collect(shopProps('/shop/products')['orielNavigation']['groups'][1]['items'])->firstWhere('label', 'Products')['badge']['value'];

    expect($badge())->toBe('1');

    Product::query()->update(['qty' => 50]);

    expect($badge())->toBe('0');
});

it('keeps a brand manager\'s writes to the brand\'s own products and addresses', function () {
    $brand = Brand::factory()->create();
    $ours = Product::factory()->create(['brand_id' => $brand->id]);
    $theirs = Product::factory()->create(['brand_id' => Brand::factory()->create()->id]);
    $address = Address::factory()->create(['street' => '9 Other Street']);
    Brand::factory()->create()->addresses()->attach($address);

    $this->delete("/shop/brands/{$brand->id}/products/{$theirs->id}")->assertNotFound();
    $this->put("/shop/brands/{$brand->id}/addresses/{$address->id}", ['street' => 'Taken'])->assertNotFound();
    $this->delete("/shop/brands/{$brand->id}/addresses/{$address->id}")->assertNotFound();
    $this->post("/shop/brands/{$brand->id}/products/bulk-destroy", ['mode' => 'explicit', 'records' => [(string) $ours->id, (string) $theirs->id]])->assertRedirect();

    expect(Product::query()->pluck('id')->all())->toBe([$theirs->id])
        ->and($address->fresh()->street)->toBe('9 Other Street');
});

it('keeps a category manager\'s deletes to the category\'s own products', function () {
    $category = ProductCategory::factory()->create();
    $theirs = Product::factory()->create();
    $theirs->productCategories()->attach(ProductCategory::factory()->create());

    $this->delete("/shop/categories/{$category->id}/products/{$theirs->id}")->assertNotFound();

    expect(Product::query()->whereKey($theirs->id)->exists())->toBeTrue();
});

it('draws an order status\'s label, colour and icon from the enum, and a country\'s label', function () {
    $status = ToggleButtons::make('status')->label('Status')->options(OrderStatus::class)->toNode()['props'];

    expect(array_column($status['options'], 'label', 'value'))->toBe(['new' => 'New', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'])
        ->and($status['colors'])->toBe(['new' => 'info', 'processing' => 'warning', 'shipped' => 'success', 'delivered' => 'success', 'cancelled' => 'danger'])
        ->and($status['icons'])->toBe(['new' => 'sparkles', 'processing' => 'refresh-cw', 'shipped' => 'truck', 'delivered' => 'badge-check', 'cancelled' => 'circle-x'])
        ->and(array_column(Select::make('country')->label('Country')->options(CountryCode::class)->toNode()['props']['options'], 'label', 'value'))->toMatchArray(['GB' => 'United Kingdom']);
});

it('refuses a negative stock, a taken slug and an update that drops every category through the product form', function () {
    $product = Product::factory()->create(['slug' => 'taken', 'sku' => 'S-1', 'barcode' => 'B-1', 'qty' => 3]);
    $product->productCategories()->attach($category = ProductCategory::factory()->create());
    $valid = ['name' => 'Boot', 'slug' => 'boot', 'price' => '10', 'old_price' => '12', 'cost' => '5', 'sku' => 'S-2', 'barcode' => 'B-2', 'qty' => 1, 'security_stock' => 0, 'published_at' => '2026-11-01', 'productCategories' => [$category->id]];

    $this->post('/shop/products', [...$valid, 'qty' => -1, 'security_stock' => -1, 'slug' => 'taken'])->assertSessionHasErrors(['qty', 'security_stock', 'slug']);
    $this->put("/shop/products/{$product->id}", [...$valid, 'slug' => 'taken', 'sku' => 'S-1', 'barcode' => 'B-1', 'productCategories' => []])->assertSessionHasErrors(['productCategories']);
    $this->post('/shop/products', $valid)->assertSessionHasNoErrors();

    expect(Product::query()->count())->toBe(2)
        ->and($product->fresh()->productCategories()->count())->toBe(1);
});

it('refuses a category slug another category holds', function () {
    ProductCategory::factory()->create(['slug' => 'boots']);

    $this->post('/shop/categories', ['name' => 'Boots', 'slug' => 'boots', 'is_visible' => true])->assertSessionHasErrors('slug');
    $this->post('/shop/categories', ['name' => 'Socks', 'slug' => 'socks', 'is_visible' => true])->assertSessionHasNoErrors();

    expect(ProductCategory::query()->pluck('slug')->sort()->values()->all())->toBe(['boots', 'socks']);
});

it('keeps an order\'s total equal to its items as items are added, changed and removed', function () {
    $order = Order::factory()->create();
    $boot = OrderItem::factory()->create(['order_id' => $order->id, 'qty' => 2, 'unit_price' => 40]);
    OrderItem::factory()->create(['order_id' => $order->id, 'qty' => 1, 'unit_price' => 5]);

    expect((float) $order->fresh()->total_price)->toBe(85.0);

    $boot->update(['qty' => 1]);
    expect((float) $order->fresh()->total_price)->toBe(45.0);

    $boot->delete();
    expect((float) $order->fresh()->total_price)->toBe(5.0);
});
