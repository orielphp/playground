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
