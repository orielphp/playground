<?php

declare(strict_types=1);

use App\Models\Project;

/**
 * Page content on a right to left document (`dir="rtl"` on the html element), measured in a real
 * browser: what the renderer's tests cannot see is where a pager arrow points, which side a menu
 * opens toward and where a drawer slides from. The direction is set after the page has loaded, as
 * the shell's own tests do, so the renderer has to follow it live.
 */
const RTLC_FLIPPED = 'matrix(-1, 0, 0, 1, 0, 0)';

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

function rtlcTransform($page, string $selector): ?string
{
    return $page->script('(() => { const e = document.querySelector('.json_encode($selector).'); return e ? getComputedStyle(e).transform : null; })()');
}

describe('a table', function () {
    it('mirrors the pager arrows and keeps the pager on the inline end', function (string $mode) {
        seedPaginationModesDemo();
        $page = resizeAndSettle(withoutMotion(visit('/oriel-pagination?activity%5Bpage%5D=2')->{$mode}()), 1280, 900);

        $previous = '[data-slot="table-pagination-previous"]';
        $next = '[data-slot="table-pagination-next"]';
        $edge = fn (string $selector) => $page->script('(() => { const b = document.querySelector('.json_encode($selector).').getBoundingClientRect(); const row = document.querySelector('.json_encode($selector).').closest("[data-slot=card]").getBoundingClientRect(); return { start: b.x - row.x, end: row.right - b.right }; })()');

        $page->assertPresent($previous)->assertPresent($next);
        expect(rtlcTransform($page, $previous.' svg'))->toBe('none');
        $ltr = $edge($previous);
        rtlcPage($page);

        eventually(fn () => expect(rtlcTransform($page, $previous.' svg'))->toBe(RTLC_FLIPPED));
        expect(rtlcTransform($page, $next.' svg'))->toBe(RTLC_FLIPPED)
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
        expect(rtlcTransform($page, $first.' svg'))->toBe(RTLC_FLIPPED);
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

    it('opens a select popover aligned to the trigger from the inline start', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-form')->{$mode}()), 1280, 900);
        rtlcPage($page);
        $trigger = '[data-oriel-select="topic"]';

        $page->click($trigger)->assertVisible('[role="listbox"]');
        $trigger_box = rtlcBox($page, $trigger);
        $list = rtlcBox($page, '[role="listbox"]');

        // Popper aligns the list's inline start edge with the trigger's: the right edges in RTL.
        expect(abs($list['right'] - $trigger_box['right']))->toBeLessThanOrEqual(4);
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
            ->and(rtlcTransform($page, '[data-slot="calendar-prev-button"] svg'))->toBe(RTLC_FLIPPED);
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

        $page->click('[role="dialog"] [data-oriel-select="method"]')->assertVisible('[role="listbox"]');
        expect(abs(rtlcBox($page, '[role="listbox"]')['right'] - rtlcBox($page, '[role="dialog"] [data-oriel-select="method"]')['right']))->toBeLessThanOrEqual(4);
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
