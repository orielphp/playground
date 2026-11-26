<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Shop\Order;

// Ship from the Orders table: the row menu opens a slide over, focus moves into it, and its second
// footer button ships the order with the reader's notes and says the customer was notified. The
// guard and the write are tests/Feature/Shop/ShopOrdersTest.php.

it('ships a processing order from the slide over\'s second footer button', function () {
    $order = Order::factory()->create(['number' => 'OR-500500', 'status' => OrderStatus::Processing]);

    $page = withoutMotion(visit('/shop/orders'))->assertSee('OR-500500');

    $page->click('[data-slot="table-body"] tr:has-text("OR-500500") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Ship')
        ->assertVisible('[data-slot="sheet-content"]');

    eventually(fn () => expect($page->script('document.querySelector(\'[data-slot="sheet-content"]\').contains(document.activeElement)'))->toBeTrue());

    // A slide over, not a centred dialog: the sheet stands against the right edge, full height.
    $sheet = $page->script('(() => { const box = document.querySelector(\'[data-slot="sheet-content"]\').getBoundingClientRect(); return [Math.round(innerWidth - box.right), Math.round(box.top), Math.round(innerHeight - box.bottom), box.left > innerWidth / 3]; })()');
    expect($sheet)->toBe([0, 0, 0, true]);

    $page->assertNoAccessibilityIssues()
        ->type('[data-slot="sheet-content"] textarea', 'Fragile, two boxes')
        ->click('[data-slot="sheet-content"] >> text=Ship & notify customer')
        ->assertMissing('[data-slot="sheet-content"]')
        ->assertSee('Order shipped & customer notified');

    expect($order->fresh()->only('status', 'notes'))->toBe(['status' => OrderStatus::Shipped, 'notes' => 'Fragile, two boxes']);

    $page->assertNoJavaScriptErrors();
});
