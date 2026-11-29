<?php

declare(strict_types=1);

use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// A product's images in a real browser: a picked JPEG uploads through the real route to the fake disk, its row moves among the stored ones and the save writes that order. This is the upload write channel's end to end flow.

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    config()->set('oriel.uploads', ['disk' => 'local', 'directory' => 'oriel-tmp', 'ttl' => 60]);
});

it('uploads a picked image, moves it below the first stored one and saves that order', function () {
    foreach (['front', 'back'] as $name) {
        Storage::disk('public')->put("shop/products/{$name}.jpg", UploadedFile::fake()->image("{$name}.jpg")->getContent());
    }

    $product = Product::factory()->create(['images' => ['shop/products/front.jpg', 'shop/products/back.jpg']]);
    $product->productCategories()->attach(ProductCategory::factory()->create());
    $picked = UploadedFile::fake()->image('side.jpg', 200, 200);

    $page = withoutMotion(visit("/shop/products/{$product->id}/edit"))->assertNoAccessibilityIssues();

    $page->script(<<<'JS'
        (function () {
            var open = XMLHttpRequest.prototype.open, send = XMLHttpRequest.prototype.send;
            window.__uploads = [];
            XMLHttpRequest.prototype.open = function (method, url) { this.__url = String(url); return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function (body) {
                if (this.__url.endsWith('/shop/products/images')) { window.__uploads.push({ field: body.get('field'), type: body.get('file').type }); }
                return send.apply(this, arguments);
            };
        })()
    JS);

    $page->attach('input[type=file][name="images"]', $picked->getPathname());

    $page->assertCount('li[data-state=settled]', 3);

    expect($page->script('window.__uploads'))->toBe([['field' => 'images', 'type' => 'image/jpeg']]);

    // A later pick lands first, so one move down puts it between the two stored images.
    $page->click('li[data-state=settled]:first-child [data-slot="oriel-file-move-down"]')
        ->assertNoAccessibilityIssues()
        ->click('Save changes')
        ->assertVisible('[data-sonner-toast][data-type="success"]');

    $images = $product->fresh()->images;

    expect($images)->toHaveCount(3)
        ->and($images[0])->toBe('shop/products/front.jpg')
        ->and($images[1])->toStartWith('shop/products/')->not->toBe('shop/products/back.jpg')
        ->and($images[2])->toBe('shop/products/back.jpg');

    expect(Storage::disk('public')->get($images[1]))->toBe($picked->getContent());
    $page->assertNoJavaScriptErrors();
});

it('loads the products list\'s thumbnails lazily', function () {
    Storage::disk('public')->put('shop/products/thumb.jpg', UploadedFile::fake()->image('thumb.jpg')->getContent());
    Product::factory()->count(3)->create(['images' => ['shop/products/thumb.jpg']]);
    $page = withoutMotion(visit('/shop/products'));

    eventually(fn () => expect($page->script('[...document.querySelectorAll("tbody img")].map((image) => image.loading)'))->toBe(['lazy', 'lazy', 'lazy']));

    // The image lives only on this process's fake disk, so it loads only when /storage serves the test's storage.
    eventually(fn () => expect($page->script('[...document.querySelectorAll("tbody img")].map((image) => image.complete && image.naturalWidth > 0)'))->toBe([true, true, true]));
});
