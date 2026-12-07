<?php

declare(strict_types=1);

use App\Models\Comment;
use App\Models\Shop\Customer;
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
    // A customer name shorter than the "Customer" label is what brings axe's link-in-text-block rule to the row link
    // (the next test), so the scan always meets it instead of one random name in a thousand.
    'orders' => ['/shop/orders', function () {
        Order::factory()->for(Customer::factory()->state(['name' => 'Jo Rau']))->create();
        Order::factory()->count(2)->create();
    }],
    'products' => ['/shop/products', fn () => Product::factory()->count(3)->create(['name' => 'A product with a fairly long name'])],
]);

it('draws a stacked row link on a line of its own, which axe reads as running text only where the link is shorter than the label', function () {
    // Seven characters or fewer against the 8 of "Customer", and one name longer than the label as the control.
    Order::factory()->for(Customer::factory()->state(['name' => 'Jo Rau']))->create();
    Order::factory()->for(Customer::factory()->state(['name' => 'Kale Green']))->create();

    $page = withoutMotion(visit('/shop/orders'));
    resizeAndSettle($page, 390, 844)->assertPresent('[data-slot="table-row-link"]');
    $page->script('document.querySelector(\'[data-slot="table-row-link"]\').scrollIntoView({ block: "center" })');

    // The label is a block above the link and nothing else shares the link's line, so there is no running text.
    // The element axe finds painted on top of the link at its centre is the link's own text.
    expect($page->script(<<<'JS'
        (() => [...document.querySelectorAll('[data-slot="table-row-link"]')].sort((a, b) => a.textContent.localeCompare(b.textContent)).map((link) => {
            const cell = link.closest('td');
            const label = cell.querySelector('[data-slot="table-cell-label"]');
            const box = link.getBoundingClientRect();
            const top = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
            const words = [...cell.childNodes].filter((node) => node !== label && node !== link).map((node) => node.textContent.trim()).join('');
            return {
                link: link.textContent.trim(),
                labelIsBlock: getComputedStyle(label).display === 'block',
                labelAboveLink: label.getBoundingClientRect().bottom <= box.top + 0.5,
                otherTextInCell: words,
                lines: link.getClientRects().length,
                topmostIsTheLinksOwnText: top !== link && link.contains(top),
            };
        }))()
        JS))->toBe(array_map(fn (string $name): array => [
        'link' => $name, 'labelIsBlock' => true, 'labelAboveLink' => true, 'otherTextInCell' => '', 'lines' => 1, 'topmostIsTheLinksOwnText' => true,
    ], ['Jo Rau', 'Kale Green']));

    // axe's rule for links inside text applies to the short name only, and fails on neither, while the
    // link's text passes the contrast rule against the background it is drawn on.
    $scan = settledScript(withAxe($page), <<<'JS'
        (async () => {
            const result = await window.axe.run();
            const nodes = (list, id) => list.filter((rule) => rule.id === id).flatMap((rule) => rule.nodes.flatMap((node) => node.any.map((check) => ({ link: document.querySelector(node.target.join(' '))?.textContent.trim(), key: check.data?.messageKey }))));
            return {
                inText: nodes(result.incomplete, 'link-in-text-block'),
                failed: nodes(result.violations, 'link-in-text-block'),
                contrastViolations: result.violations.filter((rule) => rule.id === 'color-contrast').length,
                contrastPasses: result.passes.filter((rule) => rule.id === 'color-contrast').flatMap((rule) => rule.nodes).filter((node) => node.html.includes('table-row-link') || node.target.join(' ').includes('table-row-link')).length,
            };
        })()
        JS, AXE_SCAN_TIMEOUT);

    expect($scan)->toMatchArray(['inText' => [['link' => 'Jo Rau', 'key' => 'bgOverlap']], 'failed' => [], 'contrastViolations' => 0])
        ->contrastPasses->toBeGreaterThan(0);
});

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

it('keeps a stacked list\'s column headers for assistive technology, drawing none of them', function (string $path, Closure $seed) {
    $seed();
    $page = withoutMotion(visit($path));
    resizeAndSettle($page, 390, 844)->assertPresent('[data-slot="table-stacked-header-row"]')->assertPresent('[data-slot="table-row-actions"] button');

    // td-has-header is an experimental axe rule, which the suite's scans leave out, so it is run on its own.
    $axe = axeRule($page, 'td-has-header');

    expect($axe['violations'])->toBe([])
        ->and($axe['passes'])->toBeGreaterThan(0);

    // The header row paints nothing: it is clipped to at most a pixel, and where each of its cells
    // would sit the page hits what is drawn beneath instead.
    expect($page->script(<<<'JS'
        (() => {
            const row = document.querySelector('[data-slot="table-stacked-header-row"]');
            const box = row.getBoundingClientRect();
            const hit = [...row.querySelectorAll('th')].some((cell) => {
                const area = cell.getBoundingClientRect();
                const point = document.elementFromPoint(area.left + area.width / 2, area.top + area.height / 2);
                return point !== null && row.contains(point);
            });
            return { size: box.width <= 1 && box.height <= 1, hit, cells: row.querySelectorAll('th').length };
        })()
        JS))->toMatchArray(['size' => true, 'hit' => false])->cells->toBeGreaterThan(2);

    // Chromium's own accessibility tree keeps the table: one row of column headers named as the
    // columns, and every data row a cell under each of them, a labelled cell opening with its
    // header's name, so a screen reader announces each value with its column.
    $rows = accessibleTableRows($page);
    $headers = array_column($rows[0], 'name');
    $headerRoles = array_unique(array_column($rows[0], 'role'));
    $labels = $page->script('[...document.querySelectorAll(\'tbody tr:first-child [data-slot="table-cell-label"]\')].map((label) => label.textContent.trim())');

    expect($headerRoles)->toBe(['columnheader'])
        ->and($headers)->toBe($page->script('[...document.querySelectorAll(\'[data-slot="table-stacked-header-row"] th\')].map((cell) => cell.textContent.trim())'))
        ->and(count($rows))->toBeGreaterThanOrEqual(4);

    // The three records.
    foreach (array_slice($rows, 1, 3) as $row) {
        expect(array_unique(array_column($row, 'role')))->toBe(['cell'])
            ->and($row)->toHaveCount(count($headers));

        foreach ($row as $index => $cell) {
            if (in_array($headers[$index], $labels, true)) {
                expect($cell['name'])->toStartWith($headers[$index]);
            }
        }
    }

    // A footer summary row spans its heading over the columns before its first value, so its cells
    // are placed by the table model: each value sits in the column of the header it is labelled with.
    expect($page->script(<<<'JS'
        (() => {
            const headers = [...document.querySelectorAll('[data-slot="table-stacked-header-row"] th')].map((cell) => cell.textContent.trim());
            const placed = [...document.querySelectorAll('tfoot tr')].flatMap((row) => {
                let column = 0;
                return [...row.cells].flatMap((cell) => {
                    const at = column;
                    column += cell.colSpan;
                    const label = cell.querySelector('[data-slot="table-cell-label"]');
                    return label ? [[label.textContent.trim(), headers[at]]] : [];
                });
            });
            return { placed: placed.length, misplaced: placed.filter(([label, header]) => label !== header) };
        })()
        JS))->toBe(['placed' => $path === '/shop/orders' ? 2 : 0, 'misplaced' => []]);
})->with([
    'orders' => ['/shop/orders', fn () => Order::factory()->count(3)->create()],
    'products' => ['/shop/products', fn () => Product::factory()->count(3)->create(['name' => 'A product with a fairly long name'])],
]);

it('keeps every cell of the customers\' stacked column search row under its column\'s header, the inputs drawn and the rest hidden', function () {
    Customer::factory()->count(3)->create();
    $page = withoutMotion(visit('/shop/customers'));
    resizeAndSettle($page, 390, 844)->assertPresent('[data-slot="table-column-search-row"] input');

    $axe = axeRule($page, 'th-has-data-cells');
    $row = $page->script(<<<'JS'
        (() => {
            const cells = [...document.querySelectorAll('[data-slot="table-column-search-row"] td')];
            return {
                cells: cells.length,
                headers: document.querySelectorAll('[data-slot="table-stacked-header-row"] th').length,
                drawn: cells.filter((cell) => cell.getBoundingClientRect().width > 1).map((cell) => cell.querySelector('[data-slot="table-cell-label"]')?.textContent.trim()),
            };
        })()
        JS);

    expect($axe['violations'])->toBe([])
        ->and($axe['passes'])->toBeGreaterThan(0)
        ->and($row['cells'])->toBe($row['headers'])
        ->and($row['drawn'])->toBe(['Name', 'Email address']);
    $page->assertNoAccessibilityIssues();
});
