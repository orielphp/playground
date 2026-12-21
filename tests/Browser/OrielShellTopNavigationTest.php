<?php

declare(strict_types=1);

use App\Models\User;
use Oriel\Oriel\Notifications\Notification;

/**
 * OrielShell's top navigation (`?shell=top` on the demo layout) and its right to left layout
 * (`dir="rtl"` on the document), measured in a real browser: what the renderer tests cannot see
 * is where the bar, the menus, the rail and the drawers are painted.
 */
const TOPNAV_BAR = '[data-slot="shell-topbar"]';
const TOPNAV_NAV = '[data-slot="shell-topbar-navigation"]';
const TOPNAV_GROUP = '[data-slot="shell-topbar-group"]';
const TOPNAV_MENU = '[data-slot="shell-topbar-menu"]';
const TOPNAV_SIDEBAR = '[data-slot="sidebar"]:not([data-mobile])';
const TOPNAV_SHEET = '[data-slot="sidebar"][data-mobile="true"]';
const TOPNAV_TRIGGER = '[data-slot="sidebar-trigger"]';

/** @return array{x: float, y: float, width: float, height: float, right: float, bottom: float}|null */
function topNavBox($page, string $selector): ?array
{
    return $page->script('(() => { const e = document.querySelector('.json_encode($selector).'); if (!e) return null; const b = e.getBoundingClientRect(); return { x: b.x, y: b.y, width: b.width, height: b.height, right: b.right, bottom: b.bottom }; })()');
}

/** Marks the first group's button, since the bar has several and a selector must match one. */
function topNavFirstGroup($page): string
{
    $page->script('document.querySelector(\''.TOPNAV_GROUP.'\').setAttribute("data-first", "")');

    return TOPNAV_GROUP.'[data-first]';
}

function topNavRtl($page)
{
    $page->script('document.documentElement.dir = "rtl"');

    return $page;
}

function topNavSeedNotifications(): void
{
    $reader = User::factory()->create(['email' => 'reader@example.com']);

    Notification::make()->title('Nightly backup finished')->success()->sendToDatabase($reader);
}

describe('top navigation on a desktop', function () {
    it('draws the navigation in one full width bar with no sidebar, above the content', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check?shell=top')->{$mode}()), 1440, 900);

        $page->assertMissing(TOPNAV_SIDEBAR)->assertMissing(TOPNAV_TRIGGER)->assertPresent(TOPNAV_NAV);

        $bar = topNavBox($page, TOPNAV_BAR);
        $main = topNavBox($page, 'main');
        $row = $page->script('[...document.querySelectorAll(\''.TOPNAV_NAV.' > ul > li\')].map((item) => { const b = item.getBoundingClientRect(); return [Math.round(b.y), Math.round(b.bottom)]; })');

        expect($bar['x'])->toEqual(0)
            ->and($bar['width'])->toEqual(1440)
            ->and($bar['height'])->toEqual(56)
            ->and($main['y'])->toBeGreaterThanOrEqual($bar['bottom'])
            ->and($main['x'])->toEqual(0)
            ->and($main['width'])->toEqual(1440)
            ->and(count(array_unique(array_column($row, 0))))->toBe(1)
            ->and(max(array_column($row, 1)))->toBeLessThanOrEqual(56)
            ->and($page->script('document.documentElement.scrollWidth'))->toBe(1440);

        // The search, bell, theme button and trail are where v5 draws them: in the bar, and above the page.
        $page->assertPresent(TOPNAV_BAR.' [data-slot="global-search-input"]')
            ->assertPresent(TOPNAV_BAR.' [data-slot="shell-theme-switcher"]')
            ->assertPresent(TOPNAV_BAR.' [data-slot="shell-user-menu-trigger"], '.TOPNAV_BAR.' [data-testid="user-login"]');
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('opens a group as a menu under its button from the keyboard, and gives focus back on Escape', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check?shell=top')->{$mode}()), 1440, 900);
        $group = topNavFirstGroup($page);

        $page->assertAttribute($group, 'aria-haspopup', 'menu')->assertAttribute($group, 'aria-expanded', 'false');
        $page->keys($group, ['Enter']);
        eventually(fn () => expect($page->script('document.querySelector(\''.TOPNAV_MENU.'\')?.contains(document.activeElement) ?? false'))->toBeTrue());

        $trigger = topNavBox($page, $group);
        $menu = topNavBox($page, TOPNAV_MENU);

        expect($menu['y'])->toBeGreaterThanOrEqual($trigger['bottom'])
            ->and(abs($menu['x'] - $trigger['x']))->toBeLessThanOrEqual(1.0)
            ->and($page->script('document.querySelectorAll(\''.TOPNAV_MENU.' [role="menuitem"]\').length'))->toBeGreaterThan(1);
        assertOpenOverlayAccessible($page, TOPNAV_MENU);

        $page->keys(':focus', ['Escape']);
        eventually(fn () => expect($page->script('document.activeElement?.dataset.slot'))->toBe('shell-topbar-group'));
    })->with(['inLightMode', 'inDarkMode']);

    it('marks the current item and the group that holds it', function () {
        $page = resizeAndSettle(withoutMotion(visit('/shop/products?shell=top')->inLightMode()), 1440, 900);

        $page->assertAttribute('[data-slot="shell-topbar-group"][data-active="true"]', 'aria-haspopup', 'menu');
        expect($page->script('document.querySelector(\'[data-slot="shell-topbar-group"][data-active="true"]\').textContent.trim()'))->toBe('Shop');
    });
});

describe('top navigation on a phone', function () {
    it('keeps the sidebar sheet and puts no navigation in the bar', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check?shell=top')->{$mode}()), 390, 844);

        $page->assertMissing(TOPNAV_NAV)->assertPresent(TOPNAV_TRIGGER);
        $page->click(TOPNAV_TRIGGER);
        awaitDialogOpen($page);

        $page->assertPresent(TOPNAV_SHEET.' nav[aria-label="Main"] a[data-slot="shell-item"]');
        $sheet = topNavBox($page, TOPNAV_SHEET);
        expect($sheet['x'])->toEqual(0);
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);
});

describe('right to left', function () {
    it('puts the sidebar on the right with the page beside it, and back on the left for a left to right document', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->{$mode}()), 1440, 900);
        // The attribute names the logical start side, which the geometry below puts on the right.
        topNavRtl($page)->assertAttribute(TOPNAV_SIDEBAR, 'data-side', 'left');

        $sidebar = topNavBox($page, '[data-slot="sidebar-container"]');
        $main = topNavBox($page, 'main');
        $margin = $page->script('(() => { const s = getComputedStyle(document.querySelector("main")); return [s.marginLeft, s.marginRight]; })()');

        expect($sidebar['right'])->toEqual(1440)
            ->and($sidebar['width'])->toEqual(256)
            ->and($main['x'])->toEqual(8)
            ->and($main['right'])->toBeLessThanOrEqual($sidebar['x'])
            ->and($margin)->toBe(['8px', '0px'])
            ->and($page->script('document.documentElement.scrollWidth'))->toBe(1440);

        // The badge sits at the item's inline end, which is its left edge here.
        $badge = $page->script('(() => { const i = document.querySelector(\'[data-slot="shell-item-badge"]\'); if (!i) return null; const item = i.previousElementSibling.getBoundingClientRect(); const b = i.getBoundingClientRect(); return [b.x - item.x, item.right - b.right]; })()');
        if ($badge !== null) {
            expect($badge[0])->toBeLessThan($badge[1]);
        }

        $page->assertNoAccessibilityIssues();

        $page->script('document.documentElement.dir = "ltr"');
        $page->assertAttribute(TOPNAV_SIDEBAR, 'data-side', 'left');
        expect(topNavBox($page, '[data-slot="sidebar-container"]')['x'])->toEqual(0);
    })->with(['inLightMode', 'inDarkMode']);

    it('draws the rail on the right, with its tooltip beside it, away from the page', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->{$mode}()), 1440, 900);
        topNavRtl($page);
        $page->click(TOPNAV_TRIGGER)->assertAttribute(TOPNAV_SIDEBAR, 'data-state', 'collapsed');

        $rail = topNavBox($page, '[data-slot="sidebar-container"]');
        $main = topNavBox($page, 'main');

        expect($rail['right'])->toEqual(1440)
            ->and($rail['width'])->toEqual(66)
            ->and($main['x'])->toEqual(8)
            ->and($main['right'])->toBeLessThanOrEqual($rail['x'] + 1);

        $page->assertNoAccessibilityIssues();

        $page->hover('a[data-slot="shell-item"][href="/oriel-tasks"]')->assertSeeIn('[data-slot="tooltip-content"]', 'Tasks');
        $item = topNavBox($page, 'a[data-slot="shell-item"][href="/oriel-tasks"]');
        $tip = topNavBox($page, '[data-slot="tooltip-content"]');

        expect($tip['right'])->toBeLessThanOrEqual($item['x'] + 1);
    })->with(['inLightMode', 'inDarkMode']);

    it('opens the phone sheet from the right and the notifications panel from the left, and mirrors the bar', function (string $mode) {
        topNavSeedNotifications();
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check?as=reader@example.com')->{$mode}()), 390, 844);
        topNavRtl($page);

        $trigger = topNavBox($page, TOPNAV_TRIGGER);
        $bell = topNavBox($page, '[data-slot="shell-notifications-trigger"]');
        expect($trigger['x'])->toBeGreaterThan($bell['x']);

        $page->click(TOPNAV_TRIGGER);
        awaitDialogOpen($page);
        $sheet = topNavBox($page, TOPNAV_SHEET);
        expect($sheet['right'])->toEqual(390);
        $page->assertNoAccessibilityIssues();
        $page->click('[data-slot="shell-close"]');
        awaitDialogClosed($page);

        $page->click('[data-slot="shell-notifications-trigger"]');
        awaitDialogOpen($page);
        $panel = topNavBox($page, '[data-slot="shell-notifications"]');
        expect($panel['x'])->toEqual(0);
        assertOpenOverlayAccessible($page, '[data-slot="shell-notifications"]');
        $page->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('mirrors the top bar and opens its menus from the inline start', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check?shell=top')->{$mode}()), 1440, 900);
        topNavRtl($page);

        $brand = topNavBox($page, TOPNAV_BAR.' [data-slot="shell-brand"]');
        $nav = topNavBox($page, TOPNAV_NAV);
        $theme = topNavBox($page, '[data-slot="shell-theme-switcher"]');

        expect($brand['right'])->toBeGreaterThan($nav['right'])
            ->and($brand['right'])->toBeGreaterThan(1416)
            ->and($theme['x'])->toBeLessThan($nav['x']);

        $group = topNavFirstGroup($page);
        $page->keys($group, ['Enter']);
        eventually(fn () => expect($page->script('document.querySelector(\''.TOPNAV_MENU.'\')?.contains(document.activeElement) ?? false'))->toBeTrue());
        $trigger = topNavBox($page, $group);
        $menu = topNavBox($page, TOPNAV_MENU);

        expect(abs($menu['right'] - $trigger['right']))->toBeLessThanOrEqual(1.0);
        assertOpenOverlayAccessible($page, TOPNAV_MENU);
    })->with(['inLightMode', 'inDarkMode']);
});
