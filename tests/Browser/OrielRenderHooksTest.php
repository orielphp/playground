<?php

declare(strict_types=1);

use App\Models\User;

// The hooked action in a table control slot: the request the client really sends (rule 9) goes
// through the call route, scoped to the page, not to the table's own URL.

const RENDER_HOOK_POSTS = <<<'JS'
    (() => {
        window.__hookPosts = [];
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) { this.__call = { method: String(method).toUpperCase(), url: new URL(String(url), location.href) }; return open.apply(this, arguments); };
        XMLHttpRequest.prototype.send = function () {
            if (this.__call && this.__call.method === 'POST') {
                window.__hookPosts.push(this.__call.url.pathname);
            }
            return send.apply(this, arguments);
        };
    })()
JS;

it('runs an action a table control hook draws through the page call route', function (string $mode) {
    $page = withoutMotion(visit('/oriel-render-hooks')->{$mode}())->assertSee('toolbar-after');
    $page->script(RENDER_HOOK_POSTS);

    $page->click('button:has-text("Sync brands")');

    eventually(fn () => expect($page->script('window.__hookPosts'))->toContain('/oriel-render-hooks/_oriel/call/sync-brands'));

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

// A chrome hook is drawn by the persistent shell: its action goes through the page's call route
// under the hook's region, its modal opens and answers there, and a real visit to another page
// drops the hooked nodes with the page's props.
it('runs a footer hook\'s action through its region and drops the hooked nodes on a visit', function (string $mode) {
    $page = withoutMotion(visit('/oriel-render-hooks?hooks')->{$mode}())->assertSee('body.start')->assertSee('content.end')->assertSee('footer');
    $page->script(RENDER_HOOK_POSTS);

    $page->click('button:has-text("Leave a note")')
        ->fill(fieldControl('Note'), 'from the footer')
        ->click('[role="dialog"] button[type="submit"]');

    eventually(fn () => expect($page->script('window.__hookPosts'))->toContain('/oriel-render-hooks/_oriel/call/leave-note'));
    $page->assertSee('Noted: from the footer');

    $page->click('a[data-slot="shell-item"]:has-text("Filters")')->assertPathIs('/oriel-filter-placement');

    eventually(fn () => expect($page->script("document.body.innerText.includes('content.end') || document.body.innerText.includes('body.end')"))->toBeFalse());

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

// Computed geometry (rule 3c) for the shell points: each badge is inside the viewport's width and
// is the topmost element at its centre, so nothing, the fixed sidebar included, covers it, and the
// hooks leave the content column's left edge and width as they were without them.
const CHROME_BADGES = ['body.start', 'layout.start', 'content.before', 'content.start', 'content.end', 'content.after', 'footer', 'layout.end', 'body.end'];

function chromeScenario(string $scenario, string $query)
{
    $url = '/oriel-render-hooks'.$query.($scenario === 'top' ? ($query === '' ? '?' : '&').'shell=top' : '');
    $page = withoutMotion(visit($url)->inLightMode());

    if ($scenario === 'rail') {
        $page->script('document.cookie = "sidebar_state=false; path=/"');
        $page->refresh();
        $page->assertAttribute('[data-slot="sidebar"]', 'data-state', 'collapsed');
    }

    // Twelve badges share the top bar, so it needs the width they do.
    if ($scenario === 'top') {
        resizeAndSettle($page, 1680, 900);
    }

    if ($scenario === 'phone') {
        resizeAndSettle($page, 390, 844);
    }

    if ($scenario === 'rtl') {
        $page->script('document.documentElement.dir = "rtl"');
        $page->assertScript('getComputedStyle(document.body).direction', 'rtl');
    }

    return $page;
}

function chromeProbe($page): array
{
    return $page->script(<<<'JS'
        (() => {
            const labels = ['body.start', 'layout.start', 'content.before', 'content.start', 'content.end', 'content.after', 'footer', 'layout.end', 'body.end'];
            const find = (text) => [...document.querySelectorAll('*')].find((e) => e.children.length === 0 && e.textContent.trim() === text);
            const badges = {};
            for (const label of labels) {
                const el = find(label);
                if (!el) { badges[label] = null; continue; }
                el.scrollIntoView({ block: 'center' });
                const b = el.getBoundingClientRect();
                const top = document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2);
                badges[label] = { left: b.left, right: b.right, inside: b.left >= 0 && b.right <= innerWidth, topmost: !!top && (el.contains(top) || top.contains(el)) };
            }
            window.scrollTo(0, 0);
            const limit = document.querySelector('[data-slot="shell-content-limit"]').getBoundingClientRect();
            return { badges, column: { x: limit.x, width: limit.width } };
        })()
    JS);
}

it('draws every shell point in view, uncovered, and leaves the content column where it was', function (string $scenario) {
    $without = chromeProbe(chromeScenario($scenario, ''))['column'];

    $page = chromeScenario($scenario, '?hooks');
    $with = chromeProbe($page);

    foreach (CHROME_BADGES as $badge) {
        expect($with['badges'][$badge])->not->toBeNull("{$badge} is drawn")
            ->and($with['badges'][$badge]['inside'])->toBeTrue("{$badge} is inside the viewport's width")
            ->and($with['badges'][$badge]['topmost'])->toBeTrue("{$badge} is not covered");
    }

    expect($with['column'])->toEqual($without);

    $page->assertNoAccessibilityIssues();
})->with(['sidebar', 'top', 'rail', 'phone', 'rtl']);

const SIDEBAR_POINTS = ['sidebar.start', 'sidebar.logo.before', 'sidebar.logo.after', 'sidebar.nav.start', 'sidebar.nav.end', 'sidebar.footer'];
const TOPBAR_POINTS = ['topbar.before', 'topbar.after', 'topbar.start', 'topbar.end'];
const SEARCH_POINTS = ['global-search.before', 'global-search.after', 'global-search.start', 'global-search.end'];

/** The geometry of each label's badge: its box, whether a `display: none` ancestor hides it, and whether it is in view and uncovered. */
function shellProbe($page, array $labels): array
{
    $json = json_encode($labels, JSON_THROW_ON_ERROR);

    return $page->script(<<<JS
        (() => {
            const find = (text) => [...document.querySelectorAll('*')].find((e) => e.children.length === 0 && e.textContent.trim() === text);
            const out = {};
            for (const label of {$json}) {
                const el = find(label);
                if (!el) { out[label] = null; continue; }
                let hidden = false;
                for (let node = el; node; node = node.parentElement) { if (getComputedStyle(node).display === 'none') { hidden = true; } }
                if (!hidden) { el.scrollIntoView({ block: 'nearest' }); }
                const b = el.getBoundingClientRect();
                const top = hidden ? null : document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2);
                out[label] = { left: b.left, right: b.right, top: b.top, bottom: b.bottom, hidden, inside: !hidden && b.left >= 0 && b.right <= innerWidth && b.width > 0, topmost: !!top && (el.contains(top) || top.contains(el)) };
            }
            window.scrollTo(0, 0);
            return out;
        })()
    JS);
}

function boxOf($page, string $selector): array
{
    return $page->script("(() => { const b = document.querySelector('{$selector}').getBoundingClientRect(); return { left: b.left, right: b.right, top: b.top, bottom: b.bottom }; })()");
}

it('draws the six sidebar points inside the sidebar, and hides them in the icon rail', function () {
    $page = chromeScenario('sidebar', '?hooks');
    $sidebar = boxOf($page, '[data-slot="sidebar-container"]');
    $points = shellProbe($page, SIDEBAR_POINTS);

    foreach (SIDEBAR_POINTS as $point) {
        expect($points[$point]['inside'])->toBeTrue("{$point} is in view")
            ->and($points[$point]['topmost'])->toBeTrue("{$point} is not covered")
            ->and($points[$point]['left'])->toBeGreaterThanOrEqual($sidebar['left'] - 1)
            ->and($points[$point]['right'])->toBeLessThanOrEqual($sidebar['right'] + 1);
    }

    // The order down the sidebar: start, the logo, the navigation, the footer.
    expect($points['sidebar.start']['bottom'])->toBeLessThanOrEqual($points['sidebar.logo.before']['top'] + 1)
        ->and($points['sidebar.logo.before']['bottom'])->toBeLessThanOrEqual($points['sidebar.logo.after']['top'])
        ->and($points['sidebar.logo.after']['bottom'])->toBeLessThanOrEqual($points['sidebar.nav.start']['top'] + 1)
        ->and($points['sidebar.nav.start']['bottom'])->toBeLessThanOrEqual($points['sidebar.nav.end']['top'])
        ->and($points['sidebar.nav.end']['bottom'])->toBeLessThanOrEqual($points['sidebar.footer']['top'] + 1);

    $page->assertNoAccessibilityIssues();

    $rail = chromeScenario('rail', '?hooks');
    $hidden = shellProbe($rail, SIDEBAR_POINTS);

    foreach (SIDEBAR_POINTS as $point) {
        expect($hidden[$point]['hidden'])->toBeTrue("{$point} is not drawn in the rail");
    }
});

it('draws the sidebar points in the phone sheet', function () {
    $page = chromeScenario('phone', '?hooks');
    $page->click('[data-slot="sidebar-trigger"]');
    $page->assertPresent('[data-slot="sidebar"][data-mobile="true"]');

    eventually(fn () => expect(shellProbe($page, SIDEBAR_POINTS)['sidebar.footer'])->not->toBeNull());

    $points = shellProbe($page, SIDEBAR_POINTS);

    foreach (SIDEBAR_POINTS as $point) {
        expect($points[$point]['hidden'])->toBeFalse("{$point} is drawn in the sheet")
            ->and($points[$point]['inside'])->toBeTrue("{$point} is in view")
            ->and($points[$point]['topmost'])->toBeTrue("{$point} is not covered");
    }

    $page->assertNoAccessibilityIssues();
});

it('draws the top bar and global search points around and inside their bars in both layouts', function (string $scenario) {
    $page = chromeScenario($scenario, '?hooks');
    $bar = boxOf($page, $scenario === 'top' ? '[data-slot="shell-topbar"]' : '[data-slot="shell-header"]');
    $points = shellProbe($page, [...TOPBAR_POINTS, ...SEARCH_POINTS]);

    foreach ([...TOPBAR_POINTS, ...SEARCH_POINTS] as $point) {
        expect($points[$point]['inside'])->toBeTrue("{$point} is in view")
            ->and($points[$point]['topmost'])->toBeTrue("{$point} is not covered");
    }

    expect($points['topbar.before']['bottom'])->toBeLessThanOrEqual($bar['top'] + 1)
        ->and($points['topbar.after']['top'])->toBeGreaterThanOrEqual($bar['bottom'] - 1)
        ->and($points['topbar.start']['left'])->toBeGreaterThanOrEqual($bar['left'] - 1)
        ->and($points['topbar.start']['right'])->toBeLessThanOrEqual($points['topbar.end']['left'])
        ->and($points['topbar.end']['right'])->toBeLessThanOrEqual($bar['right'] + 1)
        // Stacked around the field in the sidebar, in a row around it in the top bar.
        ->and($scenario === 'top' ? $points['global-search.start']['right'] <= $points['global-search.end']['left'] + 1 : $points['global-search.start']['bottom'] <= $points['global-search.end']['top'] + 1)->toBeTrue();

    $page->assertNoAccessibilityIssues();
})->with(['sidebar', 'top']);

it('draws the logo points beside the top bar brand in top navigation mode only', function () {
    $page = chromeScenario('top', '?hooks');
    $points = shellProbe($page, ['topbar.logo.before', 'topbar.logo.after']);
    $brand = boxOf($page, '[data-slot="shell-topbar"] [data-slot="shell-brand"]');

    expect($points['topbar.logo.before']['right'])->toBeLessThanOrEqual($brand['left'] + 1)
        ->and($points['topbar.logo.after']['left'])->toBeGreaterThanOrEqual($brand['right'] - 1)
        ->and($points['topbar.logo.before']['topmost'])->toBeTrue()
        ->and($points['topbar.logo.after']['topmost'])->toBeTrue()
        ->and(shellProbe(chromeScenario('sidebar', '?hooks'), ['topbar.logo.before'])['topbar.logo.before'])->toBeNull();
});

it('draws the user menu points beside the trigger and the profile items in the open menu', function (string $scenario) {
    User::factory()->create(['email' => 'reader@example.com']);
    $page = chromeScenario($scenario, '?hooks&as=reader@example.com');
    $trigger = boxOf($page, '[data-slot="shell-user-menu-trigger"]');
    $points = shellProbe($page, ['user-menu.before', 'user-menu.after']);

    expect($points['user-menu.before']['topmost'])->toBeTrue()
        ->and($points['user-menu.after']['topmost'])->toBeTrue()
        ->and($points['user-menu.before']['right'])->toBeLessThanOrEqual($trigger['left'] + 1)
        ->and($points['user-menu.after']['left'])->toBeGreaterThanOrEqual($trigger['right'] - 1)
        ->and($points['user-menu.after']['inside'])->toBeTrue();

    $page->click('[data-slot="shell-user-menu-trigger"]');
    $page->assertPresent('[data-slot="shell-user-menu"]');

    $menu = boxOf($page, '[data-slot="shell-user-menu"]');
    $items = shellProbe($page, ['Hook: user-menu.profile.before', 'Hook: user-menu.profile.after']);

    foreach ($items as $label => $item) {
        expect($item['topmost'])->toBeTrue("{$label} is uncovered")
            ->and($item['left'])->toBeGreaterThanOrEqual($menu['left'] - 1)
            ->and($item['right'])->toBeLessThanOrEqual($menu['right'] + 1);
    }

    expect($items['Hook: user-menu.profile.before']['bottom'])->toBeLessThanOrEqual($items['Hook: user-menu.profile.after']['top']);

    $page->assertNoAccessibilityIssues();
})->with(['sidebar', 'top']);

it('runs a profile menu item as an action of the user menu hook region and closes the menu', function () {
    User::factory()->create(['email' => 'reader@example.com']);
    $page = chromeScenario('sidebar', '?as=reader@example.com');
    $page->click('[data-slot="shell-user-menu-trigger"]');
    $page->click('[data-slot="shell-user-menu"] > [data-slot="shell-user-menu-hook-item"]:first-child');
    $page->assertSee('user-menu.profile.before');
    $page->assertMissing('[data-slot="shell-user-menu"]');
});
