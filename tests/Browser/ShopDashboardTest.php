<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;

// The Shop dashboard in a browser: every chart canvas paints, the grid lays out four stats and two
// charts a row at 1280 and one of each at 390, and the live filter form sends its GET with the filters
// in the URL. Each widget's figures and each filter's effect are tests/Feature/Shop/ShopDashboardTest.php.

function shopDashboardSeed(): void
{
    $product = Product::factory()->create(['name' => 'Arc Over-Ear Headphones', 'price' => 249, 'cost' => 120]);
    $product->productCategories()->attach(ProductCategory::factory()->create());

    foreach ([[OrderStatus::Delivered, 40], [OrderStatus::Shipped, 3], [OrderStatus::Cancelled, 70]] as [$status, $days]) {
        $order = Order::factory()->create(['status' => $status, 'created_at' => now()->subDays($days)]);
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'qty' => 1, 'unit_price' => 249]);
    }
}

/** Painted pixels on each chart's and sparkline's canvas, and the track counts of the stats and charts grids. */
const SHOP_DASHBOARD_PAINT = <<<'JS'
    (() => {
        const painted = (canvas) => {
            const { data } = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height);
            for (let i = 3; i < data.length; i += 4) { if (data[i] > 0) { return true; } }
            return false;
        };
        const tracks = (element) => getComputedStyle(element).gridTemplateColumns.split(' ').length;
        const grid = (element) => { let node = element.parentElement; while (getComputedStyle(node).display !== 'grid') { node = node.parentElement; } return node; };
        const stats = grid(document.querySelector('[data-slot="stat"]'));
        const charts = grid(document.querySelector('[data-slot="chart"]'));
        const root = document.scrollingElement;
        const table = document.querySelector('[data-slot="table-widget"]').getBoundingClientRect();
        const first = stats.getBoundingClientRect();
        return {
            tableSpansGrid: Math.abs(table.width - first.width) < 1,
            charts: [...document.querySelectorAll('[data-slot="chart-canvas"] canvas')].map(painted),
            sparklines: [...document.querySelectorAll('[data-slot="stat-chart"] canvas')].map(painted),
            statTracks: tracks(stats),
            chartTracks: tracks(charts),
            overflow: root.scrollWidth - root.clientWidth,
        };
    })()
JS;

it('paints every chart and lays the widgets out four stats and two charts a row at 1280, one of each at 390', function () {
    shopDashboardSeed();

    $page = withoutMotion(visit('/shop'));
    resizeAndSettle($page, 1280, 900)->assertSee('Flagged Orders');

    eventually(fn () => expect($page->script(SHOP_DASHBOARD_PAINT))->toBe([
        'tableSpansGrid' => true, 'charts' => array_fill(0, 6, true), 'sparklines' => array_fill(0, 4, true), 'statTracks' => 4, 'chartTracks' => 2, 'overflow' => 0,
    ]));

    $page->assertNoAccessibilityIssues();

    resizeAndSettle($page, 390, 844);

    eventually(fn () => expect(array_intersect_key($page->script(SHOP_DASHBOARD_PAINT), array_flip(['statTracks', 'chartTracks', 'overflow'])))->toBe([
        'statTracks' => 1, 'chartTracks' => 1, 'overflow' => 0,
    ]));

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

/** The Flagged Orders card's computed frame beside a chart card's, and whether its heading, table and empty state (the seed flags no order) sit inside it. */
const SHOP_DASHBOARD_TABLE_CARD = <<<'JS'
    (() => {
        const frame = (element, inner) => {
            const style = getComputedStyle(element);
            return [style.borderRadius, style.boxShadow, style.backgroundColor, style.paddingTop, style.paddingBottom, getComputedStyle(inner).paddingLeft];
        };
        const chart = document.querySelector('[data-slot="chart"]');
        const table = document.querySelector('[data-slot="table-widget"]');
                return {
            matchesChart: JSON.stringify(frame(table, table)) === JSON.stringify(frame(chart, chart.querySelector('[data-slot="card-content"]'))),
            radius: getComputedStyle(table).borderRadius,
            transparent: getComputedStyle(table).backgroundColor === 'rgba(0, 0, 0, 0)',
            chrome: [table.querySelector('h2')?.textContent.trim() === 'Flagged Orders', table.querySelector('[data-slot="table"]') !== null, table.querySelector('[data-slot="table-empty-state"]') !== null],
        };
    })()
JS;

it('draws the Flagged Orders table as a card with a chart card\'s radius, ring, surface and padding, at 1280 and at 390', function () {
    shopDashboardSeed();

    $page = withoutMotion(visit('/shop'));

    foreach ([[1280, 900], [390, 844]] as [$width, $height]) {
        resizeAndSettle($page, $width, $height)->assertSee('Flagged Orders');

        eventually(fn () => expect($page->script(SHOP_DASHBOARD_TABLE_CARD))->toBe([
            'matchesChart' => true, 'radius' => '12px', 'transparent' => false, 'chrome' => [true, true, true],
        ]));
    }

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('applies a status filter as it is picked, with a GET that carries it under filters in the URL, and the cancellation rate turns red', function () {
    shopDashboardSeed();

    $cancellation = "[...document.querySelectorAll('[data-slot=stat]')].find((stat) => stat.querySelector('[data-slot=stat-label]').textContent.trim() === 'Cancellation Rate').querySelector('[data-slot=stat-value]').textContent.trim()";
    $page = withoutMotion(visit('/shop'))->assertScript($cancellation, '33.3%');
    $page->script(<<<'JS'
        (() => {
            window.__visits = [];
            const open = XMLHttpRequest.prototype.open;
            const header = XMLHttpRequest.prototype.setRequestHeader;
            XMLHttpRequest.prototype.open = function (method, url) {
                this.__visit = { method: String(method).toUpperCase(), url: String(url), partial: false };
                window.__visits.push(this.__visit);
                return open.apply(this, arguments);
            };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                if (this.__visit && name.toLowerCase() === 'x-inertia-partial-data') this.__visit.partial = true;
                return header.apply(this, arguments);
            };
        })()
    JS);

    // The live form has no submit: the pick itself sends the visit.
    $page->assertMissing('#shop-dashboard-filters button[type=submit], [data-slot="form"] button[type=submit]')
        ->click('[data-oriel-select$="orderStatuses"] input')
        ->click('[role="option"] >> text="Cancelled"')
        ->keys('[data-oriel-select$="orderStatuses"] input', 'Escape')
        // Leaves the combobox, whose closed list otherwise keeps aria-activedescendant on a removed option (a renderer defect any multiple select shows after Escape).
        ->keys('[data-oriel-select$="orderStatuses"] input', 'Tab');

    // The pick's own visit; the band's lazy widgets then load again under the new filters, a partial read.
    eventually(fn () => expect($page->script('window.__visits.filter((visit) => visit.method === "GET" && !visit.partial && new URL(visit.url, location.href).pathname === "/shop").map((visit) => [...new URL(visit.url, location.href).searchParams].filter(([key]) => key.startsWith("filters[orderStatuses]")).map(([, value]) => value))'))->toBe([['cancelled']]));

    // The answer draws the page after the request is sent, so the drawn rate is what is waited on.
    eventually(fn () => expect($page->script($cancellation))->toBe('100%'));

    // The address bar keeps it, so a reload or a shared link applies it.
    $page->assertScript('[...new URLSearchParams(location.search)].filter(([key]) => key.startsWith("filters[orderStatuses]")).map(([, value]) => value)', ['cancelled'])
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
