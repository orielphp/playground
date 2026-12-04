<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Comment;
use App\Models\Shop\Brand;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\Payment;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;

const BRAND_NAME = '[data-slot="field"]:has(label:text-is("Name")) input';
const BRAND_SLUG = '[data-slot="field"]:has(label:text-is("Slug")) input';
const BRAND_WEBSITE = '[data-slot="field"]:has(label:text-is("Website")) input';

// ADR-0160 on the Shop pages, where only a browser proves it: a row click and the keyboard both
// reach the row's record action, and the create page's second submit really sends the create
// another key and lands on an empty form.

it('opens a comment\'s View modal from a click on a plain cell of its row, as the demo does', function () {
    $product = Product::factory()->create();
    Comment::factory()->create([
        'commentable_id' => $product->id,
        'title' => 'Fits well',
        'customer_id' => Customer::factory()->create(['name' => 'Grace Hopper'])->id,
        'content' => '<p>Runs <strong>small</strong>.</p>',
    ]);

    $page = showManagers(withoutMotion(visit("/shop/products/{$product->id}/edit")))
        ->click('[data-slot="table-body"] tr:has-text("Fits well") td:has-text("Grace Hopper")');

    awaitDialogOpen($page)
        ->assertSeeIn('[data-slot="dialog-title"]', 'View comment')
        ->assertSeeIn('[data-slot="dialog-content"]', 'Runs small.')
        ->assertMissing('[data-slot="dialog-content"] button[type="submit"]')
        ->assertNoAccessibilityIssues()
        ->keys('[data-slot="dialog-content"]', 'Escape');

    awaitDialogClosed($page)->assertNoJavaScriptErrors();
});

it('reaches a payment row\'s record action with Tab and opens its Edit modal with Enter', function () {
    $order = Order::factory()->create();
    Payment::factory()->create(['order_id' => $order->id, 'reference' => 'PAY-77']);

    $page = showManagers(withoutMotion(visit("/shop/orders/{$order->id}/edit")));
    // The reference cell's copy button comes first, so the amount cell carries the record action.
    $page->keys('[data-slot="table-body"] [data-slot="table-select-row"]', 'Tab')
        ->keys('[data-slot="table-body"] [data-slot="table-cell-copy"]', 'Tab');

    expect($page->script('document.activeElement.closest(\'[data-slot="table-record-action"]\') !== null && document.activeElement.tagName'))->toBe('BUTTON');

    $page->keys('[data-slot="table-record-action"] button', 'Enter');

    awaitDialogOpen($page)
        ->assertValue('[data-slot="dialog-content"] [data-slot="field"]:has(label:text-is("Reference")) input', 'PAY-77')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('creates a brand with Create & create another, posting the key, and lands on an empty create form', function () {
    $page = withoutMotion(visit('/shop/brands/create'));
    $page->script(<<<'JS'
        (() => {
            window.__posts = [];
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__call = { method: String(method).toUpperCase(), url: String(url) }; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function (body) { if (this.__call?.method === 'POST') { window.__posts.push({ url: this.__call.url, body: typeof body === 'string' ? body : null }); } return send.apply(this, arguments); };
            const fetch = window.fetch;
            window.fetch = function (input, init) { if (String(init?.method ?? 'GET').toUpperCase() === 'POST') { window.__posts.push({ url: String(input?.url ?? input), body: typeof init?.body === 'string' ? init.body : null }); } return fetch.apply(this, arguments); };
        })()
    JS);

    $page->fill(BRAND_NAME, 'Northwind')
        ->click(BRAND_WEBSITE)
        ->assertValue(BRAND_SLUG, 'northwind')
        ->fill(BRAND_WEBSITE, 'https://northwind.example')
        ->click('button[type="submit"] >> text="Create & create another"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertPathIs('/shop/brands/create')
        ->assertValue(BRAND_NAME, '')
        ->assertValue(BRAND_SLUG, '');

    // The last one: the name's live validation posts to the same url first.
    $store = collect($page->script('window.__posts'))->last(fn (array $post): bool => parse_url($post['url'], PHP_URL_PATH) === '/shop/brands');

    expect(json_decode((string) $store['body'], true))->toMatchArray(['name' => 'Northwind', '_oriel_another' => true])
        ->and(Brand::query()->where('slug', 'northwind')->exists())->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('replicates an order from its edit page header through Oriel\'s ReplicateAction, posting to the page\'s call route', function () {
    $order = Order::factory()->create(['number' => 'OR-600600']);

    $page = withoutMotion(visit("/shop/orders/{$order->id}/edit"))->assertSee('OR-600600');
    $page->script(<<<'JS'
        (() => {
            window.__posts = [];
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) { if (String(method).toUpperCase() === 'POST') { window.__posts.push(new URL(String(url), location.href).pathname); } return open.apply(this, arguments); };
        })()
    JS);

    $page->click('button:has-text("Replicate")');
    awaitDialogOpen($page)->assertSeeIn('[role="alertdialog"]', 'Replicate OR-600600')
        ->click('[role="alertdialog"] button >> text=Replicate');
    awaitDialogClosed($page)->assertSee('Replicated');

    expect($page->script('window.__posts'))->toBe(["/shop/orders/{$order->id}/edit/_oriel/call/replicate"])
        ->and(Order::query()->whereKeyNot($order->id)->sole()->only(['status', 'customer_id']))->toEqual(['status' => OrderStatus::New, 'customer_id' => $order->customer_id]);

    $page->assertNoJavaScriptErrors();
});

// D33: the category products manager's Delete sets its own success title, and the browser draws it.
it('draws the category products manager\'s own delete toast, not the fixed one', function () {
    $category = ProductCategory::factory()->create();
    $product = Product::factory()->create(['name' => 'Trail runner']);
    $category->products()->attach($product);

    $page = showManagers(withoutMotion(visit("/shop/categories/{$category->id}/edit?relation=products")))
        ->assertSee('Trail runner')
        ->click('[data-slot="table-body"] tr:has-text("Trail runner") >> text=Delete');
    awaitDialogOpen($page)->click('[role="alertdialog"] button >> text=Delete');
    awaitDialogClosed($page);

    eventually(fn () => expect($page->script('document.querySelector(\'[data-sonner-toast][data-type="success"]\')?.textContent ?? \'\''))->toContain('Product deleted, so it leaves every category'));
    expect(Product::query()->whereKey($product->id)->exists())->toBeFalse();
    $page->assertNoJavaScriptErrors();
});
