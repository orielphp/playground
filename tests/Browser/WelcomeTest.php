<?php

declare(strict_types=1);

use Database\Seeders\BlogSeeder;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Support\Facades\Storage;

// The welcome page where only a browser proves it: the features overview scans clean, flows its cards in three columns at 1280 and one at 412, keeps the page from scrolling sideways, a feature row is one focusable link named by its feature, and the link opens its page. What the server sends is tests/Feature/WelcomePageTest.php.

it('draws the features overview clean in three columns at 1280 and one at 412, each row one named link, and opens a feature\'s page from it', function () {
    Storage::fake('public');
    $this->seed([ShopSeeder::class, HrSeeder::class, HrProjectsSeeder::class, BlogSeeder::class]);
    $overflow = 'document.scrollingElement.scrollWidth - document.scrollingElement.clientWidth';
    // The distinct left edges of the cards, and every feature row's link with the text that names it.
    $cards = <<<'JS'
        (() => {
            const cards = [...document.querySelectorAll('[data-slot="playground-feature-category"]')];
            const links = cards.flatMap((card) => [...card.querySelectorAll('li')].map((row) => [row.querySelectorAll('a').length, row.querySelector('a').contains(document.getElementById(row.querySelector('a').getAttribute('aria-labelledby'))) ? document.getElementById(row.querySelector('a').getAttribute('aria-labelledby')).textContent : null]));
            return { cards: cards.length, columns: new Set(cards.map((card) => Math.round(card.getBoundingClientRect().left))).size, links };
        })()
    JS;

    $page = awaitMounted(visit('/'))->assertSee('Welcome to the Oriel Playground!')->assertSee('61 features');
    resizeAndSettle($page, 1280);

    $drawn = $page->script($cards);
    expect($drawn['cards'])->toBe(7)
        ->and($drawn['columns'])->toBe(3)
        ->and($drawn['links'])->toHaveCount(61)
        ->and($drawn['links'][0])->toBe([1, 'Searchable & sortable'])
        ->and(collect($drawn['links'])->every(fn (array $link): bool => $link[0] === 1 && $link[1] !== null && $link[1] !== ''))->toBeTrue()
        ->and($page->script($overflow))->toBe(0);
    $page->assertNoAccessibilityIssues();

    // Tab from the first row lands on the second, which draws the focus ring.
    $page->keys('[data-slot="playground-feature-category"]:first-child li:first-child a', 'Tab');
    expect($page->script('(() => { const second = document.querySelectorAll(\'[data-slot="playground-feature-category"] li a\')[1]; return [document.activeElement === second, second.matches(":focus-visible"), getComputedStyle(second).boxShadow !== "none"]; })()'))->toBe([true, true, true]);
    $page->assertNoAccessibilityIssues();

    resizeAndSettle($page, 412, 915);

    expect($page->script($cards)['columns'])->toBe(1)
        ->and($page->script($overflow))->toBe(0);
    $page->assertNoAccessibilityIssues()
        ->click('text="Drag-and-drop reordering"')
        ->assertPathIs('/shop/brands')
        ->assertNoJavaScriptErrors();
});
