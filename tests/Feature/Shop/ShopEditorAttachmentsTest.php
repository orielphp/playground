<?php

use App\Models\Shop\Customer;
use Illuminate\Support\Facades\Storage;

// The demo's Shop rich editors keep v5's default toolbar, Attach files in it; here each stores through the Shop's one
// attachments route (its upload, refusal, 403 and 419 tests sit with the product description's in ShopProductsTest and
// ShopAuthorizationTest).

beforeEach(function (): void {
    Storage::fake('public');
});

it('gives the brand and category descriptions, the order notes and the send email body Attach files', function (string $url, string $name) {
    $url = str_replace('{customer}', (string) Customer::factory()->create()->id, $url);
    $schema = shopProps($url)['envelope']['schema'];
    $editor = findFirstNodeNamed($schema, 'rich-editor', $name);

    expect($editor)->not->toBeNull()
        ->and($editor['props'])->not->toHaveKey('toolbarButtons')
        ->and($editor['props']['fileAttachmentsUrl'])->toBe('/shop/products/attachments');
})->with([
    'brand description' => ['/shop/brands/create', 'description'],
    'category description' => ['/shop/categories/create', 'description'],
    'order notes' => ['/shop/orders/create', 'notes'],
    'send email body' => ['/shop/customers/{customer}/edit', 'body'],
]);
