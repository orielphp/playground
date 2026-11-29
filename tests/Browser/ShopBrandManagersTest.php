<?php

declare(strict_types=1);

use App\Models\Shop\Address;
use App\Models\Shop\Brand;
use App\Models\Shop\Product;

// A brand's two relation managers drawn as tabs, as v5 draws them: each tab's region fills its own
// panel, and the open tab rides the `relation` parameter so a visit lands on it. A lazy manager asks for
// its rows once the real IntersectionObserver reports it in view (ADR-0163 member 4).

/**
 * Records each XHR's Inertia partial and loaded headers, and wraps (never replaces) the
 * IntersectionObserver so each report on a manager's table is kept. Installed before a client side
 * visit, so the page under test is observed from its first paint.
 */
const SHOP_LAZY_MANAGER_RECORDER = <<<'JS'
    window.__lm = [];
    window.__lmSeen = [];
    if (!window.__lmProbe) {
        window.__lmProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const setHeader = XMLHttpRequest.prototype.setRequestHeader;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__lm = { url: String(url), partial: null, loaded: null };
            window.__lm.push(this.__lm);
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
            const key = String(name).toLowerCase();
            if (this.__lm && key === 'x-inertia-partial-data') this.__lm.partial = value;
            if (this.__lm && key === 'x-oriel-loaded') this.__lm.loaded = value;
            return setHeader.call(this, name, value);
        };
        const Native = window.IntersectionObserver;
        window.IntersectionObserver = class extends Native {
            constructor(callback, options) {
                super((entries, observer) => {
                    entries.forEach((entry) => window.__lmSeen.push({ manager: entry.target.querySelector('[data-slot="table-loading-live"]') !== null, inView: entry.isIntersecting }));
                    callback(entries, observer);
                }, options);
            }
        };
    }
JS;

/** @return list<array{url: string, partial: ?string, loaded: ?string}> */
function shopManagerRequests(mixed $page): array
{
    return array_values(array_filter(array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__lm')), fn (array $request): bool => $request['loaded'] !== null));
}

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

it('asks for a manager above the fold at once, and for one below the fold only once it is scrolled into view, exactly once', function () {
    $brand = Brand::factory()->create(['name' => 'Acme']);
    $product = Product::factory()->create(['brand_id' => $brand->id, 'name' => 'Trail runner']);
    $product->comments()->create(['title' => 'Fits well', 'content' => '<p>Great.</p>', 'is_visible' => true]);

    // Above the fold: the brand's short form leaves its products manager in view.
    $page = resizeAndSettle(withoutMotion(visit('/shop/brands'))->assertSee('Acme'), 1280, 900);
    $page->script(SHOP_LAZY_MANAGER_RECORDER);
    $page->click('[data-slot="table-body"] tr:has-text("Acme") >> text=Edit')->assertSee('Trail runner');

    expect(shopManagerRequests($page))->toHaveCount(1)
        ->and(shopManagerRequests($page)[0]['partial'])->toStartWith('regions.');

    // Below the fold: the product's long form keeps its comments manager out of view.
    $page = resizeAndSettle(withoutMotion(visit('/shop/products'))->assertSee('Trail runner'), 1280, 900);
    $page->script(SHOP_LAZY_MANAGER_RECORDER);
    $page->click('[data-slot="table-body"] tr:has-text("Trail runner") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Edit')
        ->assertPresent('[data-slot="table-loading-live"]');

    // The settled signal: the observer has reported the manager's table out of view.
    eventually(fn () => expect(array_map(fn (mixed $seen): array => (array) $seen, (array) $page->script('window.__lmSeen')))->toContain(['manager' => true, 'inView' => false]));
    expect(shopManagerRequests($page))->toBe([]);
    $page->assertDontSee('Fits well');

    $page->script('document.querySelector(\'[data-slot="table-loading-live"]\').parentElement.scrollIntoView({ block: "center" })');
    $page->assertSee('Fits well');

    $requests = shopManagerRequests($page);
    expect($requests)->toHaveCount(1)
        ->and($requests[0]['partial'])->toStartWith('regions.')
        ->and($requests[0]['loaded'])->not->toBe('');
    $page->assertNoJavaScriptErrors();
});

it('lands a manager\'s create, delete and bulk delete back on the edit page and tab they were made from', function () {
    $brand = Brand::factory()->create(['name' => 'Acme']);
    $brand->addresses()->attach(Address::factory()->count(2)->sequence(['street' => '1 Harbour Road', 'city' => 'Leith'], ['street' => '2 Quay Street', 'city' => 'Perth'])->create());
    $here = "/shop/brands/{$brand->id}/edit?relation=addresses";
    $landed = fn ($page): string => $page->script('location.pathname + location.search');

    $page = withoutMotion(visit($here))->assertSee('1 Harbour Road')->click('text=New address');
    awaitDialogOpen($page)
        ->fill('[data-slot="dialog-content"] [data-slot="field"]:has(label:text-is("Street")) input', '3 Dock Lane')
        ->click('[data-slot="dialog-content"] button[type=submit]');
    awaitDialogClosed($page)->assertSee('3 Dock Lane');
    expect($landed($page))->toBe($here);

    $page->click('[data-slot="table-body"] tr:has-text("2 Quay Street") >> text=Delete');
    awaitDialogOpen($page)->click('[role="alertdialog"] button >> text=Delete');
    awaitDialogClosed($page);
    eventually(fn () => expect($brand->addresses()->pluck('street')->sort()->values()->all())->toBe(['1 Harbour Road', '3 Dock Lane']));
    $page->assertDontSee('2 Quay Street');
    expect($landed($page))->toBe($here);

    $page->click('[data-slot="table-body"] tr:has-text("1 Harbour Road") [data-slot="table-select-row"]')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('[role="menuitem"] >> text=Delete selected');
    awaitDialogOpen($page)->click('[role="alertdialog"] button >> text=Delete');
    awaitDialogClosed($page);
    eventually(fn () => expect($brand->addresses()->pluck('street')->all())->toBe(['3 Dock Lane']));
    $page->assertDontSee('1 Harbour Road')->assertNoJavaScriptErrors();
    expect($landed($page))->toBe($here);
});
