<?php

declare(strict_types=1);

use App\Models\Project;

/**
 * Page content on a right to left document (`dir="rtl"` on the html element), measured in a real
 * browser: what the renderer's tests cannot see is where a pager arrow points, which side a menu
 * opens toward and where a drawer slides from. The direction is set after the page has loaded, as
 * the shell's own tests do, so the renderer has to follow it live.
 */
const RTLC_FLIPPED = '180deg';

function rtlcPage($page)
{
    $page->script('document.documentElement.dir = "rtl"');

    return $page;
}

/** @return array{x: float, y: float, width: float, height: float, right: float}|null */
function rtlcBox($page, string $selector): ?array
{
    return $page->script('(() => { const e = document.querySelector('.json_encode($selector).'); if (!e) return null; const b = e.getBoundingClientRect(); return { x: b.x, y: b.y, width: b.width, height: b.height, right: b.right }; })()');
}

function rtlcRotate($page, string $selector): ?string
{
    return $page->script('(() => { const e = document.querySelector('.json_encode($selector).'); return e ? getComputedStyle(e).rotate : null; })()');
}

/** One computed style of an element, or of its pseudo element when $pseudo is given. */
function rtlcStyle($page, string $selector, string $property, string $pseudo = ''): ?string
{
    return $page->script('(() => { const e = document.querySelector('.json_encode($selector).'); return e ? getComputedStyle(e, '.json_encode($pseudo ?: null).').getPropertyValue('.json_encode($property).') : null; })()');
}

describe('a table', function () {
    it('mirrors the pager arrows and keeps the pager on the inline end', function (string $mode) {
        seedPaginationModesDemo();
        $page = resizeAndSettle(withoutMotion(visit('/oriel-pagination?activity%5Bpage%5D=2')->{$mode}()), 1280, 900);

        $previous = '[data-slot="table-pagination-previous"]';
        $next = '[data-slot="table-pagination-next"]';
        $edge = fn (string $selector) => $page->script('(() => { const b = document.querySelector('.json_encode($selector).').getBoundingClientRect(); const row = document.querySelector('.json_encode($selector).').closest("[data-slot=card]").getBoundingClientRect(); return { start: b.x - row.x, end: row.right - b.right }; })()');

        $page->assertPresent($previous)->assertPresent($next);
        expect(rtlcRotate($page, $previous.' svg'))->toBe('none');
        $ltr = $edge($previous);
        rtlcPage($page);

        eventually(fn () => expect(rtlcRotate($page, $previous.' svg'))->toBe(RTLC_FLIPPED));
        expect(rtlcRotate($page, $next.' svg'))->toBe(RTLC_FLIPPED)
            ->and($ltr['end'] < $ltr['start'])->toBeTrue()
            ->and($edge($previous)['start'] < $edge($previous)['end'])->toBeTrue()
            ->and($page->script('document.documentElement.scrollWidth'))->toBe(1280);
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('lists the numbered pager from the inline start with mirrored arrows', function () {
        Project::factory()->count(25)->create();
        $page = resizeAndSettle(withoutMotion(visit('/oriel-projects')->inLightMode()), 1280, 900);
        $first = '[data-slot="pagination-previous"]';

        $order = fn () => $page->script('(() => { const x = (s) => document.querySelector(s).getBoundingClientRect().x; return { previous: x("[data-slot=pagination-previous]"), next: x("[data-slot=pagination-next]") }; })()');

        $page->assertPresent($first);
        expect($order()['previous'])->toBeLessThan($order()['next']);
        rtlcPage($page);

        eventually(fn () => expect($order()['previous'])->toBeGreaterThan($order()['next']));
        expect(rtlcRotate($page, $first.' svg'))->toBe(RTLC_FLIPPED);
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    });

    it('draws row actions and the toolbar on the inline end', function (string $mode) {
        Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active']);
        Project::factory()->create(['name' => 'Renderer audit', 'status' => 'planned']);
        $page = resizeAndSettle(withoutMotion(visit('/oriel-projects')->{$mode}()), 1280, 900);
        $page->assertSee('Wire protocol v2');

        $side = fn () => $page->script('(() => { const x = (s) => document.querySelector(s).getBoundingClientRect(); const toolbar = x("[data-slot=table-toolbar]"); const actions = x("[data-slot=table-toolbar-actions]"); return { rowActions: x("tbody tr [data-slot=table-row-actions]").x, firstCell: x("tbody tr td").x, toolbarStart: actions.x - toolbar.x, toolbarEnd: toolbar.right - actions.right }; })()');

        $ltr = $side();
        rtlcPage($page);
        eventually(fn () => expect($side()['firstCell'])->not->toEqual($ltr['firstCell']));
        $rtl = $side();

        // Row actions end the row, which is the left edge in right to left. The toolbar's action
        // group sits on its inline end too.
        expect($ltr['rowActions'] > $ltr['firstCell'])->toBeTrue()
            ->and($rtl['rowActions'] < $rtl['firstCell'])->toBeTrue()
            ->and($ltr['toolbarEnd'] < $ltr['toolbarStart'])->toBeTrue()
            ->and($rtl['toolbarStart'] < $rtl['toolbarEnd'])->toBeTrue();
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);
});

describe('a form', function () {
    it('draws the prefix before the input and the suffix after it, in reading order', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-form')->{$mode}()), 1280, 900);
        $page->assertPresent('[data-slot="affix-prefix"]');

        $order = fn () => $page->script('(() => { const x = (s) => document.querySelector(s).getBoundingClientRect().x; return { prefix: x("[data-slot=affix-prefix]"), suffix: x("[data-slot=affix-suffix]") }; })()');

        $ltr = $order();
        expect($ltr['prefix'])->toBeLessThan($ltr['suffix']);
        rtlcPage($page);
        eventually(fn () => expect($order()['prefix'])->toBeGreaterThan($order()['suffix']));
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('opens a select popover aligned to the trigger from the inline start, as far off as in left to right', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-form')->{$mode}()), 1280, 900);
        $trigger = '[data-oriel-select="topic"]';

        $page->click($trigger)->assertVisible('[role="listbox"]');
        $ltr = abs(rtlcBox($page, '[role="listbox"]')['x'] - rtlcBox($page, $trigger)['x']);
        $page->keys($trigger, 'Escape')->assertMissing('[role="listbox"]');
        rtlcPage($page);

        $page->click($trigger)->assertVisible('[role="listbox"]');
        // Popper aligns the list's inline start edge with the trigger's: the right edges in RTL.
        $rtl = abs(rtlcBox($page, '[role="listbox"]')['right'] - rtlcBox($page, $trigger)['right']);

        expect(abs($rtl - $ltr))->toBeLessThanOrEqual(1);
        assertOpenOverlayAccessible($page);
        $page->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('opens a date picker under its field with the previous month on the inline start and mirrored arrows', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-projects/create')->{$mode}()), 1280, 900);
        rtlcPage($page);

        $page->click('[data-slot="popover-trigger"]')->assertVisible('[data-slot="calendar"]');
        $trigger = rtlcBox($page, '[data-slot="popover-trigger"]');
        $content = rtlcBox($page, '[data-slot="popover-content"]');

        expect($content['x'])->toBeGreaterThanOrEqual($trigger['x'])
            ->and($content['right'])->toBeLessThanOrEqual($trigger['right'])
            ->and(rtlcBox($page, '[data-slot="calendar-prev-button"]')['x'])->toBeGreaterThan(rtlcBox($page, '[data-slot="calendar-next-button"]')['x'])
            ->and(rtlcRotate($page, '[data-slot="calendar-prev-button"] svg'))->toBe(RTLC_FLIPPED);
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);
});

describe('a modal and a slide-over', function () {
    it('puts the modal close control and a select popover on the inline sides', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-reactive')->{$mode}()), 1280, 900);
        rtlcPage($page);

        $page->click('button:has-text("Estimate delivery")')->assertVisible('[role="dialog"] [data-oriel-select="method"]');
        $close = rtlcBox($page, '[role="dialog"] [data-slot="dialog-close"], [role="dialog"] button[aria-label="Close"]');
        $dialog = rtlcBox($page, '[role="dialog"]');

        if ($close !== null) {
            expect($close['x'] - $dialog['x'])->toBeLessThan($dialog['right'] - $close['right']);
        }

        $method = '[role="dialog"] [data-oriel-select="method"]';
        $page->click($method)->assertVisible('[role="listbox"]');
        $rtl = abs(rtlcBox($page, '[role="listbox"]')['right'] - rtlcBox($page, $method)['right']);
        $page->script('document.documentElement.dir = "ltr"');
        $page->keys($method, 'Escape');
        $page->click($method)->assertVisible('[role="listbox"]');
        $ltr = abs(rtlcBox($page, '[role="listbox"]')['x'] - rtlcBox($page, $method)['x']);

        expect(abs($rtl - $ltr))->toBeLessThanOrEqual(1);
        assertOpenOverlayAccessible($page);
        $page->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('slides a slide-over in from the inline end, so from the left in right to left', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-actions')->{$mode}()), 1280, 900);
        rtlcPage($page);

        $page->click('Open a slide-over')->assertVisible('[data-slot="sheet-content"]')->assertAttribute('[data-slot="sheet-content"]', 'data-side', 'left');
        awaitDialogOpen($page);
        $sheet = rtlcBox($page, '[data-slot="sheet-content"]');
        $close = rtlcBox($page, '[data-slot="sheet-content"] button[aria-label="Close"]');

        expect($sheet['x'])->toEqual(0)
            ->and($sheet['right'])->toBeLessThan(1280)
            ->and($sheet['width'])->toBeLessThanOrEqual(1280 * 0.75 + 1);
        assertOpenOverlayAccessible($page, '[data-slot="sheet-content"]');
        $page->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);
});

describe('a wizard', function () {
    it('lists the steps from the inline start and keeps Back before Next', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-wizard')->{$mode}()), 1280, 900);
        $page->type('[placeholder="Apollo"]', 'Apollo')->type('[placeholder="ada@example.com"]', 'ada@example.com')->click('form [data-slot="wizard-next"]')
            ->assertVisible('form [data-slot="wizard-previous"]');

        $x = fn () => $page->script('(() => { const steps = [...document.querySelectorAll("form [data-slot=wizard-steps] li")].map((li) => li.getBoundingClientRect().x); const x = (s) => document.querySelector(s).getBoundingClientRect().x; return { first: steps[0], last: steps[steps.length - 1], back: x("form [data-slot=wizard-previous]"), next: x("form [data-slot=wizard-next]") }; })()');

        $ltr = $x();
        expect($ltr['first'])->toBeLessThan($ltr['last'])->and($ltr['back'])->toBeLessThan($ltr['next']);
        rtlcPage($page);
        eventually(fn () => expect($x()['first'])->toBeGreaterThan($x()['last']));
        expect($x()['back'])->toBeGreaterThan($x()['next']);
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);
});

describe('a toast', function () {
    it('appears at the inline end, so at the left in right to left', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-actions')->{$mode}()), 1280, 900);
        rtlcPage($page);

        $page->click('Send test notification')->assertVisible('[data-sonner-toast][data-type="success"]');
        eventually(fn () => expect(rtlcBox($page, '[data-sonner-toast]')['x'])->toBeLessThan(640));
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);
});

describe('the vendored parts the right to left migration mirrors', function () {
    it('pads a pager button around its icon on the inline sides', function (string $mode) {
        Project::factory()->count(25)->create();
        $page = resizeAndSettle(withoutMotion(visit('/oriel-projects')->{$mode}()), 1280, 900);
        $previous = '[data-slot="pagination-previous"]';
        $page->assertPresent($previous);

        expect([rtlcStyle($page, $previous, 'padding-left'), rtlcStyle($page, $previous, 'padding-right')])->toBe(['6px', '10px']);
        rtlcPage($page);

        // ps-1.5! is the start padding, so the right edge in right to left.
        eventually(fn () => expect([rtlcStyle($page, $previous, 'padding-left'), rtlcStyle($page, $previous, 'padding-right')])->toBe(['10px', '6px']));
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('rounds a button group on its outer ends', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-rtl-parts')->{$mode}()), 1280, 900);
        $page->assertSee('Right to left parts');
        $corners = fn () => $page->script('(() => { const buttons = [...document.querySelectorAll("[data-slot=button-group] > *")]; const radius = (b) => { const s = getComputedStyle(b); return { left: parseFloat(s.borderTopLeftRadius), right: parseFloat(s.borderTopRightRadius) }; }; return { first: radius(buttons[0]), last: radius(buttons[buttons.length - 1]), middle: radius(buttons[1]), count: buttons.length }; })()');
        $ltr = $corners();
        expect($ltr['count'])->toBe(3)
            ->and($ltr['first']['left'])->toBeGreaterThan(0)->and($ltr['first']['right'])->toEqual(0)
            ->and($ltr['last']['right'])->toBeGreaterThan(0)->and($ltr['last']['left'])->toEqual(0);
        rtlcPage($page);

        // The first button is the rightmost in right to left, so its right corners are the rounded ones.
        eventually(fn () => expect($corners()['first']['right'])->toBeGreaterThan(0));
        $rtl = $corners();
        expect($rtl['first']['left'])->toEqual(0)
            ->and($rtl['last']['left'])->toBeGreaterThan(0)->and($rtl['last']['right'])->toEqual(0)
            ->and($rtl['middle']['left'])->toEqual(0)->and($rtl['middle']['right'])->toEqual(0);

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('puts the select item check and the calendar caption on the inline sides', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-form')->{$mode}()), 1280, 900);
        rtlcPage($page);

        $page->click('[data-oriel-select="topic"]')->assertVisible('[role="listbox"]');
        $item = '[role="listbox"] [data-slot="select-item"]';

        // pe-8 ps-1.5 and an end-2 check: padding is wider on the left, and the check sits in that gutter.
        expect([rtlcStyle($page, $item, 'padding-left'), rtlcStyle($page, $item, 'padding-right')])->toBe(['32px', '6px']);
        expect(rtlcBox($page, $item.' > span:first-child')['x'])->toBeLessThan(rtlcBox($page, $item)['x'] + 16);
        $page->assertNoJavaScriptErrors();

        $calendar = resizeAndSettle(withoutMotion(visit('/oriel-projects/create')->{$mode}()), 1280, 900);
        rtlcPage($calendar);
        $calendar->click('[data-slot="popover-trigger"]')->assertVisible('[data-slot="calendar"]');
        $caption = '[data-slot="calendar"] div.absolute.inset-0.items-center';

        expect([rtlcStyle($calendar, $caption, 'padding-left'), rtlcStyle($calendar, $caption, 'padding-right')])->toBe(['0px', '8px']);
        $calendar->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('aligns a confirmation dialog header to the inline start', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-actions')->{$mode}()), 1280, 900);
        rtlcPage($page);

        $page->click('internal:role=button[name="Reset demo data"i]')->assertVisible('[role="alertdialog"]');
        $header = '[role="alertdialog"] [data-slot="alert-dialog-header"]';

        expect(rtlcStyle($page, $header, 'text-align'))->toBe('start');
        $page->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('travels a switch thumb toward the inline end when it is checked', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-form')->{$mode}()), 1280, 900);
        rtlcPage($page);
        $thumb = rtlcBox($page, '[data-slot="switch"] [data-slot="switch-thumb"]');
        $track = rtlcBox($page, '[data-slot="switch"]');

        // Unchecked sits at the inline start: the right in right to left.
        expect($track['right'] - ($thumb['x'] + $thumb['width']))->toBeLessThan($thumb['x'] - $track['x']);
        $page->click('[data-slot="switch"]');
        eventually(fn () => expect(rtlcBox($page, '[data-slot="switch"] [data-slot="switch-thumb"]')['x'] - $track['x'])->toBeLessThan($track['right'] - (rtlcBox($page, '[data-slot="switch"] [data-slot="switch-thumb"]')['x'] + $thumb['width'])));
        $page->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);
});
