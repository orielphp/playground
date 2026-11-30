<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;

// The Orders list's status tabs (ADR-0157) where only a browser can tell: where the strip paints,
// how it wraps, the keyboard and focus along it, the requests a click and the lazy badges send,
// the placeholder while the badges are in flight, the table holding still as the lazy stats land, and a bulk delete scoped to a tab end to end.
// What the server answers is tests/Feature/Shop/ShopOrderTabsTest.php.

/** Seven cancelled orders, two new and one processing, each with one item. */
function seedShopOrderTabs(): void
{
    foreach ([...array_fill(0, 7, OrderStatus::Cancelled), OrderStatus::New, OrderStatus::New, OrderStatus::Processing] as $day => $status) {
        $order = Order::factory()->create(['status' => $status, 'created_at' => now()->subDays($day)]);
        OrderItem::factory()->create(['order_id' => $order->id, 'qty' => 1, 'unit_price' => 10]);
    }
}

/**
 * Records every XHR from before a client side visit to the Orders list: its method, its url and
 * its Inertia partial header. With `window.__otHold` set, the tab badges GET is held in the browser
 * until `window.__otRelease()`, so the placeholder can be scanned (rule 12); `window.__otHoldWidgets`
 * holds the lazy header widgets' requests the same way.
 */
const SHOP_ORDER_TABS_RECORDER = <<<'JS'
    window.__ot = [];
    window.__otHeld = [];
    if (!window.__otProbe) {
        window.__otProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const setHeader = XMLHttpRequest.prototype.setRequestHeader;
        const send = XMLHttpRequest.prototype.send;
        window.__otRelease = function () {
            window.__otHold = false;
            window.__otHoldWidgets = false;
            window.__otHeld.forEach(function (held) { send.call(held.xhr, held.body); });
            window.__otHeld = [];
        };
        XMLHttpRequest.prototype.open = function (method, url) {
            const entry = { method: String(method).toUpperCase(), url: String(url), partial: null, done: false };
            this.__ot = entry;
            this.addEventListener('loadend', () => setTimeout(() => { entry.done = true; }));
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
            if (this.__ot && String(name).toLowerCase() === 'x-inertia-partial-data') this.__ot.partial = value;
            return setHeader.call(this, name, value);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__ot) window.__ot.push(this.__ot);
            if (this.__ot && ((window.__otHold && this.__ot.url.includes('/_oriel/tab-badges/')) || (window.__otHoldWidgets && (this.__ot.partial ?? '').includes('widgets-header')))) {
                window.__otHeld.push({ xhr: this, body: body });
                return;
            }
            return send.call(this, body);
        };
    }
JS;

/** @return list<array{method: string, url: string, partial: ?string, done: bool}> */
function shopOrderTabsRequests(mixed $page): array
{
    return array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__ot'));
}

/** Opens the Orders list through the sidebar, the recorder installed on the page before it. */
function openShopOrdersRecorded(bool $holdBadges = false, bool $holdWidgets = false): mixed
{
    $page = withoutMotion(visit('/shop/customers'))->assertSee('Customers');
    $page->script(SHOP_ORDER_TABS_RECORDER);
    $page->script('window.__otHold = '.($holdBadges ? 'true' : 'false').'; window.__otHoldWidgets = '.($holdWidgets ? 'true' : 'false'));

    return $page->click('[aria-label="Main"] >> text=Orders')->assertPresent('[data-slot="table-tabs"]');
}

it('paints the strip above the table at 1280 and wraps it with no page scroll at 390', function () {
    seedShopOrderTabs();

    $page = resizeAndSettle(withoutMotion(visit('/shop/orders'))->assertSee('Cancelled'), 1280);
    $wide = $page->script(<<<'JS'
        (() => {
            const strip = document.querySelector('[data-slot="table-tabs"]').getBoundingClientRect();
            const toolbar = document.querySelector('[data-slot="table-toolbar"]').getBoundingClientRect();
            const tops = new Set([...document.querySelectorAll('[data-slot="table-tab"]')].map((tab) => Math.round(tab.getBoundingClientRect().top)));
            return { stripBottom: Math.round(strip.bottom), toolbarTop: Math.round(toolbar.top), rows: tops.size };
        })()
    JS);

    expect($wide['stripBottom'])->toBeLessThanOrEqual($wide['toolbarTop'])
        ->and($wide['rows'])->toBe(1);

    $narrow = resizeAndSettle($page, 390)->script(<<<'JS'
        (() => {
            const tabs = [...document.querySelectorAll('[data-slot="table-tab"]')];
            return {
                rows: new Set(tabs.map((tab) => Math.round(tab.getBoundingClientRect().top))).size,
                overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                outside: tabs.filter((tab) => tab.getBoundingClientRect().right > window.innerWidth).length,
            };
        })()
    JS);

    expect($narrow['rows'])->toBeGreaterThan(1)
        ->and($narrow['overflow'])->toBe(0)
        ->and($narrow['outside'])->toBe(0);

    $page->assertNoJavaScriptErrors();
});

it('moves along the strip with Tab, shows where focus is, and follows a tab with Enter', function () {
    seedShopOrderTabs();

    $page = withoutMotion(visit('/shop/orders'))->assertSee('Cancelled');
    $page->keys('[data-slot="table-tab"][data-tab-key=""]', 'Tab');

    $focused = fn (): array => (array) $page->script(<<<'JS'
        (() => {
            const el = document.activeElement;
            const style = getComputedStyle(el);
            return { key: el.dataset.tabKey ?? null, visible: el.matches(':focus-visible'), outline: style.outlineStyle, width: parseFloat(style.outlineWidth) };
        })()
    JS);

    expect($focused())->toBe(['key' => 'new', 'visible' => true, 'outline' => 'solid', 'width' => 2]);

    $page->keys('[data-slot="table-tab"][data-tab-key="new"]', 'Tab');
    expect($focused()['key'])->toBe('processing');

    $page->keys('[data-slot="table-tab"][data-tab-key="processing"]', 'Enter')
        ->assertAttribute('[data-slot="table-tab"][data-tab-key="processing"]', 'aria-current', 'true');

    expect($page->script('new URLSearchParams(location.search).get("tab")'))->toBe('processing')
        ->and($page->script('document.querySelectorAll(\'[data-slot="table-body"] tr\').length'))->toBe(1);

    $page->assertNoJavaScriptErrors();
});

it('asks for the lazy badges once, and sends a tab click as a partial visit without the page', function () {
    seedShopOrderTabs();

    $page = openShopOrdersRecorded()
        ->assertSeeIn('[data-slot="table-tab"][data-tab-key="cancelled"]', '7');

    $page->click('[data-slot="table-tab"][data-tab-key="cancelled"]')
        ->assertAttribute('[data-slot="table-tab"][data-tab-key="cancelled"]', 'aria-current', 'true');

    eventually(fn () => expect($page->script('window.__ot.every((request) => request.done)'))->toBeTrue());

    $requests = shopOrderTabsRequests($page);
    $badges = array_values(array_filter($requests, fn (array $request): bool => str_contains($request['url'], '/_oriel/tab-badges/')));
    $visit = array_values(array_filter($requests, fn (array $request): bool => str_contains($request['url'], 'tab=cancelled')));

    expect($badges)->toHaveCount(1)
        ->and($badges[0]['method'])->toBe('GET')
        ->and($badges[0]['url'])->toEndWith('/shop/orders/_oriel/tab-badges/orders')
        ->and($visit)->toHaveCount(1)
        ->and($visit[0]['method'])->toBe('GET')
        ->and($visit[0]['partial'])->not->toBeNull()
        ->and($visit[0]['url'])->not->toContain('page=');

    $page->assertNoJavaScriptErrors();
});

it('draws a placeholder on every tab while the badges are in flight, scans clean, then the counts', function () {
    seedShopOrderTabs();

    $page = openShopOrdersRecorded(holdBadges: true);

    eventually(fn () => expect($page->script('window.__otHeld.length'))->toBe(1));

    expect($page->script('document.querySelectorAll(\'[data-slot="table-tab-badge-placeholder"]\').length'))->toBe(6);

    $page->assertNoAccessibilityIssues();
    $page->script('window.__otRelease()');

    $page->assertSeeIn('[data-slot="table-tab"][data-tab-key="new"]', '2')
        ->assertMissing('[data-slot="table-tab-badge-placeholder"]')
        ->assertNoJavaScriptErrors();
});

it('holds each lazy header widget\'s place as a stat card while the band\'s one request is in flight, then draws the stats, and a tab visit asks for none again', function () {
    seedShopOrderTabs();

    $page = openShopOrdersRecorded(holdWidgets: true);

    eventually(fn () => expect($page->script('window.__otHeld.length'))->toBe(1));

    expect($page->script('[...document.querySelectorAll(\'[data-slot="region-skeleton"]\')].map((skeleton) => skeleton.dataset.shape)'))->toBe(['stat', 'stat', 'stat'])
        ->and($page->script('document.querySelectorAll(\'[data-slot="stat"]\').length'))->toBe(0);

    $page->script('window.__otRelease()');
    eventually(fn () => expect($page->script('[...document.querySelectorAll(\'[data-slot="stat"]\')].map((stat) => stat.innerText.split("\\n")[0])'))->toBe(['Orders', 'Open orders', 'Average order value']));
    $page->assertMissing('[data-slot="region-skeleton"]');

    $widgets = array_values(array_filter(shopOrderTabsRequests($page), fn (array $request): bool => str_contains((string) $request['partial'], 'widgets-header')));

    // The band's widgets share one GET, each its own region in it (ADR-0163 member 3 and its amendment).
    expect($widgets)->toHaveCount(1)
        ->and($widgets[0]['method'])->toBe('GET')
        ->and(parse_url($widgets[0]['url'], PHP_URL_PATH))->toBe('/shop/orders')
        ->and(explode(',', (string) $widgets[0]['partial']))->toEqualCanonicalizing(['regions.widgets-header-0', 'regions.widgets-header-1', 'regions.widgets-header-2']);

    $page->click('[data-slot="table-tab"][data-tab-key="cancelled"]')
        ->assertAttribute('[data-slot="table-tab"][data-tab-key="cancelled"]', 'aria-current', 'true');
    eventually(fn () => expect($page->script('window.__ot.every((request) => request.done)'))->toBeTrue());

    // The tab visit redraws the stats with the envelope (the amendment), so it asks for no widget region.
    $visit = array_values(array_filter(shopOrderTabsRequests($page), fn (array $request): bool => str_contains($request['url'], 'tab=cancelled')));
    expect($visit)->toHaveCount(1)
        ->and($visit[0]['partial'])->not->toContain('widgets-header')
        ->and(array_filter(shopOrderTabsRequests($page), fn (array $request): bool => str_contains((string) $request['partial'], 'widgets-header')))->toHaveCount(1);
    eventually(fn () => expect($page->script('document.querySelector(\'[data-slot="stat"]\').innerText'))->toContain('7'));

    $page->assertNoJavaScriptErrors();
});

it('keeps the table below in place as the trending stats land in their placeholders', function () {
    seedShopOrderTabs();

    $page = openShopOrdersRecorded(holdWidgets: true);
    $tableTop = 'document.querySelector(\'[data-slot="table-tabs"]\').getBoundingClientRect().top + window.scrollY';

    eventually(fn () => expect($page->script('window.__otHeld.length'))->toBe(1));
    expect($page->script('document.querySelectorAll(\'[data-slot="region-skeleton"] [data-slot="skeleton-chart"]\').length'))->toBe(3);
    $before = $page->script($tableTop);

    $page->script('window.__otRelease()');
    eventually(fn () => expect($page->script('document.querySelectorAll(\'[data-slot="stat"] [data-slot="stat-chart"] canvas\').length'))->toBe(3));

    expect($page->script($tableTop))->toEqualWithDelta($before, 0.5);
    $page->assertNoJavaScriptErrors();
});

it('scans the strip with its counts clean in light and dark, with All and with Cancelled current', function (string $mode) {
    seedShopOrderTabs();

    $page = withoutMotion($mode === 'dark' ? visit('/shop/orders')->inDarkMode() : visit('/shop/orders')->inLightMode())
        ->assertSeeIn('[data-slot="table-tab"][data-tab-key="cancelled"]', '7');

    $page->assertNoAccessibilityIssues()
        ->click('[data-slot="table-tab"][data-tab-key="cancelled"]')
        ->assertAttribute('[data-slot="table-tab"][data-tab-key="cancelled"]', 'aria-current', 'true');

    eventually(fn () => expect($page->script('document.querySelectorAll(\'[data-slot="table-body"] tr\').length'))->toBe(7));

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light', 'dark']);

it('selects every cancelled order across pages and deletes them, sending the tab with the bulk request', function () {
    seedShopOrderTabs();

    $page = withoutMotion(visit('/shop/orders?tab=cancelled&per_page=5'))->assertSee('Cancelled');
    $page->script(SHOP_ORDER_TABS_RECORDER);

    $page->click('[data-slot="table-select-page"]')
        ->click('[data-slot="table-select-all-matching"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '7 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Delete selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertSeeIn('[data-sonner-toast][data-type="success"]', 'Deleted');

    $bulk = array_values(array_filter(shopOrderTabsRequests($page), fn (array $request): bool => str_contains($request['url'], '/shop/orders/_oriel/call/deleteBulk')));

    expect($bulk)->toHaveCount(1)
        ->and($bulk[0]['url'])->toContain('tab=cancelled')
        ->and(Order::query()->pluck('status')->map->value->unique()->sort()->values()->all())->toBe(['new', 'processing'])
        ->and(Order::onlyTrashed()->count())->toBe(7);

    $page->assertNoJavaScriptErrors();
});

it('names every row link, a row without a customer included', function () {
    seedShopOrderTabs();
    Order::query()->first()->update(['customer_id' => null]);
    $page = withoutMotion(visit('/shop/orders'))->assertSee('Cancelled');
    $page->assertPresent('a[data-slot="table-row-link"]');

    $axe = axeRule($page, 'link-name', '[data-slot="table-body"]');

    expect($axe['violations'])->toBe([])
        ->and($axe['passes'])->toBe(10);
});

it('names the record actions by the text they draw', function () {
    seedShopOrderTabs();
    $page = withoutMotion(visit('/shop/orders'))->assertSee('Cancelled');

    $axe = axeRule($page, 'label-content-name-mismatch');

    expect($axe['violations'])->toBe([])
        ->and($axe['passes'])->toBeGreaterThan(0);
});

it('draws the pointer over a tab and a row link', function () {
    seedShopOrderTabs();
    $page = withoutMotion(visit('/shop/orders'))->assertSee('Cancelled');

    expect(cursorsOf($page, ['[data-slot="table-tab"]', 'a[data-slot="table-row-link"]']))->toBe([
        '[data-slot="table-tab"]' => 'pointer',
        'a[data-slot="table-row-link"]' => 'pointer',
    ]);
});
