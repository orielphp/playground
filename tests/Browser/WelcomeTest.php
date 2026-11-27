<?php

declare(strict_types=1);

use Database\Seeders\BlogSeeder;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Support\Facades\Storage;

// The welcome page where only a browser proves it: the features overview scans clean, keeps the page from scrolling sideways at 390 and 1280, and a feature's link opens its page. What the server sends is tests/Feature/WelcomePageTest.php.

it('draws the features overview clean at 1280 and 390 and opens a feature\'s page from its link', function () {
    Storage::fake('public');
    $this->seed([ShopSeeder::class, HrSeeder::class, HrProjectsSeeder::class, BlogSeeder::class]);
    $overflow = 'document.scrollingElement.scrollWidth - document.scrollingElement.clientWidth';

    $page = awaitMounted(visit('/'))->assertSee('Welcome to the Oriel Playground!')->assertSee('61 features');
    resizeAndSettle($page, 1280);

    expect($page->script($overflow))->toBe(0);
    $page->assertNoAccessibilityIssues();

    resizeAndSettle($page, 390, 844);

    expect($page->script($overflow))->toBe(0);
    $page->assertNoAccessibilityIssues()
        ->click('text="Drag-and-drop reordering"')
        ->assertPathIs('/shop/brands')
        ->assertNoJavaScriptErrors();
});
