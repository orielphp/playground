<?php

declare(strict_types=1);

use App\Models\Shop\Product;

// The lazy stats over the Products and Orders lists reached through the sidebar from a page with a
// lazy header band of its own. Band and region names repeat across pages, and the outgoing page's
// unmount once emptied the incoming band's members, leaving its placeholders unasked.

/**
 * The stat labels drawn on the page in order; empty while the band is still placeholders.
 *
 * @return list<string>
 */
function shopListStatLabels(mixed $page): array
{
    return (array) $page->script(<<<'JS'
        [...document.querySelectorAll('[data-slot="stat"] [data-slot="stat-label"]')].map((el) => el.textContent.trim())
    JS);
}

it('loads the lazy stats of the Products and Orders lists reached from pages with a lazy band of their own', function () {
    Product::factory()->count(2)->create();

    $page = withoutMotion(visit('/hr'))->assertSee('Avg Tenure');

    $page->click('[aria-label="Main"] >> text=Products')->assertSee('Average price');
    expect(shopListStatLabels($page))->toBe(['Total products', 'Product inventory', 'Average price']);

    $page->click('[aria-label="Main"] >> text=Orders')->assertSee('Average order value');
    expect(shopListStatLabels($page))->toBe(['Orders', 'Open orders', 'Average order value']);

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
});

it('loads the list stats again on going back and forward between pages with lazy bands', function () {
    Product::factory()->count(2)->create();

    $page = withoutMotion(visit('/hr'))->assertSee('Avg Tenure');
    $page->click('[aria-label="Main"] >> text=Products')->assertSee('Average price');
    $page->click('[aria-label="Main"] >> text=Orders')->assertSee('Average order value');

    $page->back();
    eventually(fn () => expect(shopListStatLabels($page))->toBe(['Total products', 'Product inventory', 'Average price']));
    $page->back();
    $page->assertSee('Avg Tenure');
    $page->forward();
    eventually(fn () => expect(shopListStatLabels($page))->toBe(['Total products', 'Product inventory', 'Average price']));
    $page->forward();
    eventually(fn () => expect(shopListStatLabels($page))->toBe(['Orders', 'Open orders', 'Average order value']));

    $page->assertNoJavaScriptErrors();
});

it('loads the Orders stats on coming back to a chosen tab from another list with a lazy band', function () {
    $page = withoutMotion(visit('/hr'))->assertSee('Avg Tenure');
    $page->click('[aria-label="Main"] >> text=Orders')->assertSee('Average order value');
    $page->click('[data-slot="table-tab"][data-tab-key="cancelled"]')
        ->assertAttribute('[data-slot="table-tab"][data-tab-key="cancelled"]', 'aria-current', 'true');
    eventually(fn () => expect($page->script('location.search'))->toBe('?tab=cancelled'));

    $page->click('[aria-label="Main"] >> text=Employees');
    eventually(fn () => expect($page->script('location.pathname'))->toBe('/hr/employees'));
    $page->back();

    eventually(fn () => expect(shopListStatLabels($page))->toBe(['Orders', 'Open orders', 'Average order value']));
    $page->assertAttribute('[data-slot="table-tab"][data-tab-key="cancelled"]', 'aria-current', 'true')
        ->assertNoJavaScriptErrors();
});

it('asks for the Products stats only once they are scrolled into view after arriving from a page with a lazy band', function () {
    Product::factory()->count(2)->create();

    $page = withoutMotion(visit('/hr'))->assertSee('Avg Tenure');
    // A viewport shorter than the heading, so the stats arrive below the fold.
    resizeAndSettle($page, 1280, 130);
    $page->script(<<<'JS'
        [...document.querySelectorAll('[aria-label="Main"] a')].find((a) => a.textContent.trim() === 'Products').click()
    JS);
    eventually(fn () => expect($page->script('location.pathname'))->toBe('/shop/products'));
    $page->assertPresent('[data-slot="region-skeleton"]');

    expect($page->script('document.querySelector(\'[data-slot="region-skeleton"]\').getBoundingClientRect().top >= innerHeight'))->toBeTrue()
        ->and(shopListStatLabels($page))->toBe([]);

    $page->script('document.querySelector(\'[data-slot="region-skeleton"]\').scrollIntoView({ block: "center" })');
    eventually(fn () => expect(shopListStatLabels($page))->toBe(['Total products', 'Product inventory', 'Average price']));

    $page->assertNoJavaScriptErrors();
});
