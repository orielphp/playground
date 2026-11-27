<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Payment;
use App\Models\Shop\Product;

// The Shop's tables at phone width and the order items at desktop width, by painted geometry: the
// page never scrolls sideways and every row's actions can be reached. A stacked table draws them
// inside the screen, and so does the order items table, whose rows stack below the xl container
// width as v5's table repeater does (ADR-0161). That the tables ask to stack is
// tests/Feature/Shop/ShopOrdersTest.php and ShopProductsTest.php.

/**
 * The page's sideways overflow, and for the first match of each selector whether a reader can
 * reach it: painted inside the screen with nothing clipping it, or inside a box that scrolls.
 */
function shopReach($page, array $selectors): array
{
    $list = json_encode($selectors);

    return $page->script(<<<JS
        (() => {
            const root = document.scrollingElement;
            const reach = (selector) => {
                const element = document.querySelector(selector);
                if (!element) { return 'missing'; }
                const box = element.getBoundingClientRect();
                for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
                    const overflow = getComputedStyle(parent).overflowX;
                    if (overflow === 'visible') { continue; }
                    const frame = parent.getBoundingClientRect();
                    const inside = box.left >= frame.left - 0.5 && box.right <= frame.right + 0.5;
                    if (inside) { continue; }
                    return (overflow === 'auto' || overflow === 'scroll') && parent.scrollWidth > parent.clientWidth ? 'scrolls' : 'clipped';
                }
                return box.width > 0 && box.left >= -0.5 && box.right <= window.innerWidth + 0.5 ? 'visible' : 'offscreen';
            };
            return { overflow: root.scrollWidth - root.clientWidth, reach: Object.fromEntries({$list}.map((selector) => [selector, reach(selector)])) };
        })()
    JS);
}

it('stacks the orders and products lists on a phone, with each row\'s menu on the screen', function (string $path, Closure $seed) {
    $seed();
    $page = withoutMotion(visit($path));
    resizeAndSettle($page, 390, 844)->assertPresent('[data-slot="table-row-actions"] button');

    expect(shopReach($page, ['[data-slot="table-row-actions"] button']))
        ->toBe(['overflow' => 0, 'reach' => ['[data-slot="table-row-actions"] button' => 'visible']]);

    $page->assertNoAccessibilityIssues();
})->with([
    'orders' => ['/shop/orders', fn () => Order::factory()->count(3)->create()],
    'products' => ['/shop/products', fn () => Product::factory()->count(3)->create(['name' => 'A product with a fairly long name'])],
]);

it('keeps the order edit page\'s items and payments usable on a phone', function () {
    $order = Order::factory()->create();
    OrderItem::factory()->count(2)->create(['order_id' => $order->id]);
    Payment::factory()->create(['order_id' => $order->id]);

    $page = withoutMotion(visit("/shop/orders/{$order->id}/edit"));
    resizeAndSettle($page, 390, 844)->assertPresent('[data-slot="oriel-item-actions"] button');
    // The payments manager asks for its rows when it scrolls into view, and the notes editor's held
    // minimum box puts it below a phone's first screen.
    showManagers($page)->assertPresent('[data-slot="table-row-actions"] button');

    // Both stack: the items as v5's table repeater does below its xl container width, the payments as a stacked table.
    expect(shopReach($page, ['[data-slot="oriel-item-actions"] button', '[data-slot="table-row-actions"] button']))
        ->toBe(['overflow' => 0, 'reach' => ['[data-slot="oriel-item-actions"] button' => 'visible', '[data-slot="table-row-actions"] button' => 'visible']]);

    $page->assertNoAccessibilityIssues();
});

it('keeps the product edit page\'s comments usable on a phone', function () {
    $product = Product::factory()->create();
    Comment::factory()->create(['commentable_id' => $product->id, 'title' => 'A long comment title that would not fit in a narrow column']);

    $page = showManagers(withoutMotion(visit("/shop/products/{$product->id}/edit")));
    resizeAndSettle($page, 390, 844)->assertPresent('[data-slot="table-row-actions"] button');

    expect(shopReach($page, ['[data-slot="table-row-actions"] button']))
        ->toBe(['overflow' => 0, 'reach' => ['[data-slot="table-row-actions"] button' => 'visible']]);

    $page->assertNoAccessibilityIssues();
});

it('draws every order item\'s actions inside the items card at desktop width', function () {
    $order = Order::factory()->create();
    OrderItem::factory()->count(2)->create(['order_id' => $order->id]);

    $page = withoutMotion(visit("/shop/orders/{$order->id}/edit"));
    resizeAndSettle($page, 1280, 900)->assertPresent('[data-slot="oriel-item-actions"] button');

    expect(shopReach($page, ['[data-slot="oriel-item-actions"] button', '[data-slot="oriel-item-actions"] button:last-child']))
        ->toBe(['overflow' => 0, 'reach' => ['[data-slot="oriel-item-actions"] button' => 'visible', '[data-slot="oriel-item-actions"] button:last-child' => 'visible']]);
});
