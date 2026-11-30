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

it('attaches a picked image to the description through the products\' attachments route and saves it in the description', function () {
    $product = Product::factory()->create(['description' => '<p>Before</p>']);
    $product->productCategories()->attach(ProductCategory::factory()->create());
    // A real name, so the browser sends it and the editor uses it as the image's alt text.
    $directory = sys_get_temp_dir().'/oriel-attach-'.bin2hex(random_bytes(4));
    mkdir($directory);
    $picked = $directory.'/diagram.png';
    file_put_contents($picked, UploadedFile::fake()->image('diagram.png', 120, 80)->getContent());

    $page = withoutMotion(visit("/shop/products/{$product->id}/edit"));
    $page->script(<<<'JS'
        (function () {
            var open = XMLHttpRequest.prototype.open, setHeader = XMLHttpRequest.prototype.setRequestHeader, send = XMLHttpRequest.prototype.send;
            window.__attachments = [];
            XMLHttpRequest.prototype.open = function (method, url) { this.__request = { method: String(method).toUpperCase(), path: new URL(String(url), location.href).pathname, xsrf: false }; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) { if (this.__request && String(name).toLowerCase() === 'x-xsrf-token' && value) this.__request.xsrf = true; return setHeader.call(this, name, value); };
            XMLHttpRequest.prototype.send = function (body) {
                if (this.__request && this.__request.path === '/shop/products/attachments') { window.__attachments.push({ method: this.__request.method, xsrf: this.__request.xsrf, file: body.get('file').name }); }
                return send.apply(this, arguments);
            };
            var fetched = window.fetch;
            window.fetch = function (input, init) {
                var request = new Request(input, init);
                if (new URL(request.url).pathname === '/shop/products/attachments') { window.__attachments.push({ method: request.method, xsrf: request.headers.has('x-xsrf-token'), file: init && init.body instanceof FormData ? init.body.get('file').name : null }); }
                return fetched.apply(this, arguments);
            };
        })()
    JS);

    $editor = '[data-slot="field"]:has-text("Description")';
    $page->assertPresent("{$editor} button[aria-label^=\"Attach\"]")
        ->attach("{$editor} input[type=file]", $picked);
    unlink($picked);
    rmdir($directory);

    eventually(fn () => expect($page->script("document.querySelector('[data-slot=\"field\"] .ProseMirror img')?.getAttribute('src') ?? ''"))->toContain('/storage/shop/attachments/'));
    expect($page->script('window.__attachments'))->toBe([['method' => 'POST', 'xsrf' => true, 'file' => 'diagram.png']]);

    $page->click('Save changes')->assertVisible('[data-sonner-toast][data-type="success"]');

    $description = (string) $product->fresh()->description;
    expect($description)->toContain('Before')->toContain('/storage/shop/attachments/')->toContain('alt="diagram.png"');
    Storage::disk('public')->assertExists('shop/attachments/'.basename((string) parse_url((string) str($description)->match('/src="([^"]+)"/'), PHP_URL_PATH)));
    $page->assertNoJavaScriptErrors();
});
