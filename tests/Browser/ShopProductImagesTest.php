<?php

declare(strict_types=1);

use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Uploads\Upload;

// A product's images in a real browser: a picked JPEG uploads, its row moves among the stored
// ones and the save writes that order. The in-process server does not parse a multipart body, so
// the upload's answer is played in the page (as OrielGalleryTest does), with a real token this test
// minted, which the save then claims for real.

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
    $descriptor = json_encode(Upload::receive(UploadedFile::fake()->image('side.jpg'), 'images')->toArray());

    $page = withoutMotion(visit("/shop/products/{$product->id}/edit"))->assertNoAccessibilityIssues();

    expect($page->script(<<<JS
        (async function () {
            var open = XMLHttpRequest.prototype.open, send = XMLHttpRequest.prototype.send;
            window.__uploads = [];
            XMLHttpRequest.prototype.open = function (method, url) { this.__url = String(url); return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function (body) {
                var xhr = this;
                if (!xhr.__url.endsWith('/shop/products/images')) { return send.apply(this, arguments); }
                window.__uploads.push({ field: body.get('field'), type: body.get('file').type });
                var payload = JSON.stringify({$descriptor});
                var values = { readyState: 4, status: 200, statusText: 'OK', responseText: payload, response: payload, responseURL: xhr.__url };
                Object.keys(values).forEach(function (key) { Object.defineProperty(xhr, key, { value: values[key], configurable: true }); });
                xhr.getAllResponseHeaders = function () { return 'content-type: application/json\\r\\n'; };
                xhr.getResponseHeader = function (name) { return name.toLowerCase() === 'content-type' ? 'application/json' : null; };
                ['readystatechange', 'load', 'loadend'].forEach(function (type) {
                    var event = new ProgressEvent(type);
                    xhr.dispatchEvent(event);
                    if (typeof xhr['on' + type] === 'function') { xhr['on' + type].call(xhr, event); }
                });
            };
            var canvas = document.createElement('canvas');
            canvas.width = 200; canvas.height = 200;
            canvas.getContext('2d').fillRect(0, 0, 200, 200);
            var blob = await new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg'); });
            var input = document.querySelector('input[type=file][name="images"]');
            var transfer = new DataTransfer();
            transfer.items.add(new File([blob], 'side.jpg', { type: 'image/jpeg' }));
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            return true;
        })()
    JS))->toBeTrue();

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

    Storage::disk('public')->assertExists($images[1]);
    $page->assertNoJavaScriptErrors();
});
