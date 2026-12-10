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

// A filter change is a full visit of the same page, which answers without the lazy widgets until their band loads again. A widget already drawn keeps its content, marked busy, and is swapped in place when the new content arrives; no skeleton is drawn over it (ADR-0070 amendment, 2026-12-10).
it('keeps the drawn widgets, marked busy, while a filter change reloads them, and swaps them in place', function () {
    shopDashboardSeed();

    $cancellation = "[...document.querySelectorAll('[data-slot=stat]')].find((stat) => stat.querySelector('[data-slot=stat-label]').textContent.trim() === 'Cancellation Rate').querySelector('[data-slot=stat-value]').textContent.trim()";
    $count = fn (string $selector): string => 'document.querySelectorAll('.json_encode($selector).').length';
    $page = withoutMotion(visit('/shop'))->assertScript($cancellation, '33.3%');

    // Every widget is drawn before the change, so a skeleton afterwards is one the change brought.
    eventually(fn () => expect($page->script($count('[data-slot="region-skeleton"]')))->toBe(0));

    // Installed before the change: every skeleton added to the page, and the band's reload held in the browser so the wait is observable.
    $page->script(holdBackgroundReads('^never$'));
    $page->script(<<<'JS'
        (() => {
            window.__skeletons = 0;
            new MutationObserver((records) => {
                for (const record of records) {
                    for (const node of record.addedNodes) {
                        if (node.nodeType === 1 && (node.matches('[data-slot="region-skeleton"]') || node.querySelector('[data-slot="region-skeleton"]'))) window.__skeletons++;
                    }
                }
            }).observe(document.body, { childList: true, subtree: true });
            return true;
        })()
    JS);

    $page->click('[data-oriel-select$="orderStatuses"] input')
        ->click('[role="option"] >> text="Cancelled"')
        ->keys('[data-oriel-select$="orderStatuses"] input', 'Escape')
        ->keys('[data-oriel-select$="orderStatuses"] input', 'Tab');

    // The visit has answered and the reload is held: the widgets wait, marked busy.
    eventually(fn () => expect($page->script($count('[data-slot="region-stale"][aria-busy="true"]')))->toBeGreaterThan(0));
    eventually(fn () => expect(array_filter(backgroundReadRequests($page), fn (array $read): bool => $read['held'] && $read['partial'] !== null))->not->toBeEmpty());

    $page->assertScript($cancellation, '33.3%')
        ->assertScript($count('[data-slot="stat"]'), 4)
        ->assertScript('window.__skeletons', 0);

    // The new content replaces it, in place and with no skeleton on the way.
    $page->script('(() => { window.__bgRelease(); return true; })()');
    eventually(fn () => expect($page->script($cancellation))->toBe('100%'));

    $page->assertScript($count('[data-slot="region-stale"]'), 0)
        ->assertScript($count('[data-slot="region-skeleton"]'), 0)
        ->assertScript('window.__skeletons', 0)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

/** Records every POST the page sends: its path, its query and its decoded JSON body. */
const SHOP_DASHBOARD_POSTS = <<<'JS'
    (() => {
        window.__posts = [];
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) { this.__call = { method: String(method).toUpperCase(), url: new URL(String(url), location.href) }; return open.apply(this, arguments); };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__call && this.__call.method === 'POST') {
                window.__posts.push({ path: this.__call.url.pathname, search: this.__call.url.search });
            }
            return send.apply(this, arguments);
        };
    })()
JS;

// D35: the cancellation rate tile carries an action that runs a closure on the page's call route. The click sends that address with the region the tile is drawn in, and the toast the closure sent arrives.
it('runs the cancellation rate tile\'s action: the call is posted to its address and the closure\'s toast arrives', function (string $mode) {
    shopDashboardSeed();

    $page = withoutMotion(visit('/shop')->{$mode}());
    resizeAndSettle($page, 1280, 900)->assertSee('Flagged Orders')->assertSee('Count cancelled');
    $page->assertNoAccessibilityIssues();
    $page->script(SHOP_DASHBOARD_POSTS);

    $page->click('[data-slot="stat"] button:has-text("Count cancelled")')
        ->assertSeeIn('[data-sonner-toast]', 'Cancelled orders in the shop: 1');

    expect($page->script('window.__posts'))->toBe([['path' => '/shop/_oriel/call/count-cancelled', 'search' => '?region=widgets-footer-0']]);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);
