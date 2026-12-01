<?php

declare(strict_types=1);

use App\Models\Blog\Post;
use App\Models\Comment;
use App\Models\Shop\Product;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;

// The showcase at a phone's width (390 by 844), where the round 20 review found four layouts running past the screen or
// out of their box: what each now draws, measured, beside a positive control where the property could pass vacuously.

/** @return array<string, float> the element's box, read once it has painted. */
function phoneBox($page, string $expression): array
{
    return eventually(function () use ($page, $expression): array {
        $box = $page->script("(() => { const el = {$expression}; if (!el) return null; const r = el.getBoundingClientRect(); return r.width > 0 ? { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width, height: r.height } : null; })()");
        expect($box)->toBeArray();

        return $box;
    });
}

it('wraps the header actions onto a second line at a phone\'s width, and keeps them on one at a desktop\'s', function () {
    $page = resizeAndSettle(withoutMotion(visit('/shop/categories')), 390, 844)->assertSee('New product category');
    $action = fn (string $label): string => "[...document.querySelectorAll('main a, main button')].find((el) => el.textContent.trim() === '{$label}')";

    $import = phoneBox($page, $action('Import product categories'));
    $new = phoneBox($page, $action('New product category'));

    expect($new['right'])->toBeLessThanOrEqual(390.0)
        ->and($new['top'])->toBeGreaterThan($import['bottom'] - 1)
        ->and($page->script('document.documentElement.scrollWidth'))->toBe(390);
    $page->assertNoAccessibilityIssues();

    $wide = resizeAndSettle($page, 1280);

    expect(phoneBox($wide, $action('New product category'))['top'])->toBe(phoneBox($wide, $action('Import product categories'))['top']);
});

it('wraps a long comment title inside its stacked card instead of cutting it at the card\'s edge', function () {
    $post = Post::factory()->create();
    Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $post->id, 'title' => 'Iste illo earum esse fugit assumenda est perspiciatis']);
    Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $post->id, 'title' => 'Short']);

    $page = resizeAndSettle(withoutMotion(visit("/blog/posts/{$post->id}/comments")), 390, 844)->assertSee('Short');
    $title = fn (string $text): string => "[...document.querySelectorAll('[data-slot=\"table-record-action\"] button')].find((el) => el.textContent.includes('{$text}'))";

    $long = phoneBox($page, $title('Iste illo'));
    $short = phoneBox($page, $title('Short'));
    $card = phoneBox($page, $title('Iste illo').".closest('tr')");

    // Two lines where the short title takes one.
    expect($long['right'])->toBeLessThanOrEqual($card['right'] + 0.5)
        ->and($long['height'])->toBeGreaterThan($short['height'] * 1.5);
    $page->assertNoAccessibilityIssues();
});

it('keeps the filters dropdown 5px off the screen\'s edge', function () {
    $page = resizeAndSettle(withoutMotion(visit('/shop/orders')), 390, 844);
    $page->click('[data-slot="table-filters-trigger"]');

    $panel = phoneBox($page, "[...document.querySelectorAll('[data-slot=\"table-filters\"]')].find((el) => el.getBoundingClientRect().width > 0)");

    expect($panel['left'])->toBeGreaterThanOrEqual(4.5)
        ->and($panel['right'])->toBeLessThanOrEqual(385.5);
    $page->assertNoAccessibilityIssues();
});

it('keeps the global search results inside the phone sheet', function () {
    Product::factory()->create(['name' => 'Adjustable Dumbbells']);

    $page = resizeAndSettle(withoutMotion(visit('/shop/products')), 390, 844);
    $page->click('[data-slot="sidebar-trigger"]');
    $page->type('[data-mobile="true"] [data-slot="global-search-input"]', 'Adjust');

    $panel = phoneBox($page, "document.querySelector('[data-mobile=\"true\"] [data-slot=\"global-search-results\"]')");
    $sheet = phoneBox($page, "document.querySelector('[data-mobile=\"true\"]')");
    $page->assertSee('Adjustable Dumbbells');

    expect($panel['left'])->toBeGreaterThanOrEqual($sheet['left'] - 0.5)
        ->and($panel['right'])->toBeLessThanOrEqual($sheet['right'] + 0.5);
    $page->assertNoAccessibilityIssues();
});

it('draws a chart square on a phone and 1.5 wide on a desktop, as v5\'s frame does', function () {
    $this->seed([HrSeeder::class, HrProjectsSeeder::class]);
    $frame = "document.querySelector('[data-slot=\"chart-canvas\"]')";

    $page = resizeAndSettle(withoutMotion(visit('/hr')), 390, 844);
    $phone = phoneBox($page, $frame);

    expect(abs($phone['width'] - $phone['height']))->toBeLessThan(1.0);

    $desktop = phoneBox(resizeAndSettle($page, 1280), $frame);

    expect(abs($desktop['width'] / $desktop['height'] - 1.5))->toBeLessThan(0.02);
});

it('keeps a list\'s search field inside the screen, at the toolbar\'s trailing edge', function () {
    $page = resizeAndSettle(withoutMotion(visit('/shop/products')), 390, 844);

    $search = phoneBox($page, "document.querySelector('[data-slot=\"table-search\"] input')");
    $toolbar = phoneBox($page, "document.querySelector('[data-slot=\"table-toolbar\"]')");

    expect($search['left'])->toBeGreaterThanOrEqual(0.0)
        ->and($search['right'])->toBeLessThanOrEqual(390.0)
        ->and(abs($search['right'] - $toolbar['right']))->toBeLessThan(1.0);
});
