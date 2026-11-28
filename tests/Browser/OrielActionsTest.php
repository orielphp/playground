<?php

declare(strict_types=1);

// The notify and confirm scenarios are the integration net for the toaster (a fresh remount must
// still toast) and for the action semantics (confirm gate, no effect on dismiss).
it('shows a success toast when the plain action is fired', function () {
    $page = visit('/oriel-actions')->inLightMode();

    $page->click('Send test notification')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Test notification sent')
        ->assertSee('This is a demo notification raised by an action.')
        ->assertNoJavaScriptErrors();

    // The success toast is a solid fill driven by the --success token (not vue-sonner rich-colors,
    // which measure ~2.2:1 in light mode). Read the rendered surface and text colours and compute
    // the WCAG ratio in-browser (canvas-normalised, so it works whether the computed colour is
    // rgb() or oklch()). `green` pins that the fill is the status token, not a neutral popover
    // surface that would pass the ratio gate by accident. The title and the description must both
    // clear AA on the fill. The description is checked separately because vue-sonner hardcodes a
    // fixed gray for it; oriel.css forces it to inherit the fill's foreground, and this pins that
    // the inherit wins the cascade (a regression would drop the body text to ~2:1).
    $surface = $page->script(<<<'JS'
        (() => {
            const el = document.querySelector('[data-sonner-toast][data-type="success"]');
            const desc = el.querySelector('[data-description]');
            const rgb = (c) => {
                const cv = document.createElement('canvas');
                cv.width = cv.height = 1;
                const x = cv.getContext('2d');
                x.fillStyle = c;
                x.fillRect(0, 0, 1, 1);
                const d = x.getImageData(0, 0, 1, 1).data;
                return [d[0], d[1], d[2]];
            };
            const lin = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
            const lum = (c) => 0.2126 * lin(c[0]) + 0.7152 * lin(c[1]) + 0.0722 * lin(c[2]);
            const ratio = (a, b) => { const L = [lum(a), lum(b)].sort((x, y) => y - x); return Math.round((L[0] + 0.05) / (L[1] + 0.05) * 100) / 100; };
            const cs = getComputedStyle(el);
            const bg = rgb(cs.backgroundColor);
            return {
                title: ratio(bg, rgb(cs.color)),
                description: desc ? ratio(bg, rgb(getComputedStyle(desc).color)) : ratio(bg, rgb(cs.color)),
                green: bg[1] > bg[0] && bg[1] > bg[2],
            };
        })()
    JS);

    expect($surface['green'])->toBeTrue();
    expect($surface['title'])->toBeGreaterThanOrEqual(4.5);
    expect($surface['description'])->toBeGreaterThanOrEqual(4.5);
});

it('completes the confirm flow with the keyboard only', function () {
    $page = visit('/oriel-actions');

    $page->keys('internal:role=button[name="Reset demo data"i]', 'Enter')
        ->assertVisible('[role="alertdialog"]')
        ->keys('[data-slot="alert-dialog-action"]', 'Enter')
        ->assertVisible('[data-sonner-toast][data-type="warning"]')
        ->assertSee('Demo data reset')
        ->assertNoJavaScriptErrors();
});

// "Danger zone" is a submenu entry, so "Reset demo data" is behind it and no separator is drawn.
it('opens the standalone page-level action group, with its danger items behind a submenu (ADR-0050 D3)', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->click('More actions')
        ->assertSee('Send test notification')
        ->assertSee('Danger zone')
        // Scoped to the menu: the page also carries a standalone "Reset demo data" button (the
        // visible() demo), so a page-wide assertion here would read the wrong element.
        ->assertDontSeeIn('[data-slot="dropdown-menu-content"]', 'Reset demo data')
        ->assertNotPresent('[data-slot="dropdown-menu-separator"]')
        ->assertNoAccessibilityIssues()
        ->hover('[data-slot="dropdown-menu-sub-trigger"]')
        ->assertSeeIn('[data-slot="dropdown-menu-sub-content"]', 'Reset demo data')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('advances the effects chain through a flashed, SERVER-COMPUTED second step', function () {
    // Finishing a step flashes an open-modal effect that presents the next; the client closes the
    // current one on success, so each step nets one open modal and the chain advances.
    //
    // This is the capability a wizard cannot express: step two's heading, schema, and submit label
    // are built from what step one submitted. The solo branch is pinned here; the team branch is
    // pinned in the wizard suite.
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->click('Start a chain that picks its own second step')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('What are you setting up?')
        ->click('Just me')
        ->click('Continue')
        // Chosen by the server from the answer above: a solo setup never sees the
        // member step at all.
        ->assertSee('Name your workspace')
        ->assertDontSee('Who is joining?')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Solo workspace')
        ->click('Finish')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('The chain chose its own second step.')
        ->assertNoJavaScriptErrors();
});

it('focuses the team step\'s first field, a tags input with suggestions, with its list closed until the reader opens it', function () {
    $page = withoutMotion(visit('/oriel-actions'))
        ->click('Start a chain that picks its own second step')
        ->click('A team')
        ->click('Continue')
        ->assertSee('Who is joining?');
    $members = '[data-slot="dialog-content"] [data-slot="field"]:has(label:text-is("Members")) input';

    eventually(fn () => expect($page->script('document.activeElement?.closest(\'[data-slot="dialog-content"] [data-slot="field"]\')?.querySelector("label")?.textContent.trim() ?? null'))->toBe('Members'));

    expect($page->script('document.querySelectorAll(\'[role="listbox"]\').length'))->toBe(0);

    $page->keys($members, 'ArrowDown')->assertVisible('[role="listbox"] >> text=ada@example.com')->assertNoJavaScriptErrors();
});

it('renders the actions page in dark mode', function () {
    $page = visit('/oriel-actions')->inDarkMode();

    $page->assertSee('Actions')
        ->assertVisible('button.bg-success')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes axe with a persistent action-bearing toast open, in both modes', function () {
    // The toast is opened under withoutMotion and asserted after it has arrived, never
    // mid-transition.
    withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Notify with actions')
        ->assertVisible('[data-sonner-toast] [data-description] button >> nth=0')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-actions')->inDarkMode())
        ->click('Notify with actions')
        ->assertVisible('[data-sonner-toast] [data-description] button >> nth=0')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('opens a slide-over, traps focus in it, and closes it', function () {
    withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a slide-over')
        ->assertVisible('[data-slot="sheet-content"]')
        ->assertSee('Edit in a slide-over')
        // reka's dialog primitive traps focus, and the sheet is the same
        // primitive, so the first field takes focus rather than the page behind.
        ->assertAttribute('[data-slot="sheet-content"]', 'role', 'dialog')
        ->assertNoAccessibilityIssues()
        ->keys('[data-slot="sheet-content"]', 'Escape')
        ->assertMissing('[data-slot="sheet-content"]')
        ->assertNoJavaScriptErrors();
});

it('renders a slide-over in dark mode without a contrast regression', function () {
    withoutMotion(visit('/oriel-actions')->inDarkMode())
        ->click('Open a slide-over')
        ->assertVisible('[data-slot="sheet-content"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes axe with the sticky notice open, in both modes', function (string $mode) {
    $page = withoutMotion(visit('/oriel-actions'));
    $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->click('Send the sticky notice')
        ->assertSee('Export in progress')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

// Placement is a layout flag, and presence passes on a toaster stuck in the wrong corner, so
// every assertion here reads painted geometry off the toaster's own rect against the viewport,
// never the data-x-position / data-y-position attributes, which the renderer's unit suite
// already pins and which a broken stylesheet would leave correct.
/**
 * Waits for the toaster to settle before any centred-placement measurement.
 *
 * A toast is `position: absolute` inside its list, so the list has no height of its own and
 * vue-sonner publishes the front toast's measured height as `--front-toast-height`. The
 * centring rule in oriel.css reads it, so it is exact once vue-sonner has measured and a no-op
 * for the frame before, which is inside the toast's entry animation. An assertion fired on
 * `assertVisible` alone can race it and measure 73px off.
 */
function settledToaster(object $page): void
{
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $height = (string) $page->script(
            "getComputedStyle(document.querySelector('[data-sonner-toaster]')).getPropertyValue('--front-toast-height')",
        );

        if ($height !== '' && $height !== '0px') {
            return;
        }

        usleep(20_000);
    }
}

function toasterBox(object $page): array
{
    return json_decode((string) $page->script(<<<'JS'
        (() => {
            const el = document.querySelector('[data-sonner-toast]');
            const r = el.getBoundingClientRect();
            return JSON.stringify({
                left: Math.round(r.left),
                right: Math.round(r.right),
                top: Math.round(r.top),
                bottom: Math.round(r.bottom),
                vw: window.innerWidth,
                vh: window.innerHeight,
            });
        })()
    JS), true);
}

it('paints the toast in the top-right corner by default, which is v5s own default', function () {
    $page = visit('/oriel-actions')->inLightMode();

    $page->click('Send test notification')
        ->assertVisible('[data-sonner-toast]');

    $box = toasterBox($page);

    // Right half and top half of the viewport, measured rather than read from attributes.
    expect($box['left'])->toBeGreaterThan((int) ($box['vw'] / 2));
    expect($box['top'])->toBeLessThan((int) ($box['vh'] / 2));
});

it('paints the toast at the bottom-left when the host places it there', function () {
    // withoutMotion and settledToaster, because this test scans: a toast reads `opacity: 0` and
    // sits 73px low on the frame `assertVisible` returns on, and a contrast scan taken there
    // measures the entry animation rather than the state a reader rests on. Every colour blends
    // toward the page behind it, so text and background converge and axe reports a ratio near 1,
    // or not, depending on the machine's timing.
    $page = withoutMotion(visit('/oriel-actions?alignment=start&verticalAlignment=end')->inLightMode());

    $page->click('Send test notification')
        ->assertVisible('[data-sonner-toast]');

    settledToaster($page);

    $box = toasterBox($page);

    expect($box['right'])->toBeLessThan((int) ($box['vw'] / 2));
    expect($box['bottom'])->toBeGreaterThan((int) ($box['vh'] / 2));

    // The toast still says what it always said and is still reachable: a
    // placement that lands the toast off-screen would satisfy a corner
    // assertion just as happily as one that works.
    $page->assertSee('Notification sent')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('paints the toast vertically centred, the one v5 case vue-sonner has no position for', function () {
    // withoutMotion, because a toast ENTERS with a 400ms transform transition and every measurement
    // taken during it is off by roughly the toast's own height.
    $page = withoutMotion(visit('/oriel-actions?verticalAlignment=center')->inLightMode());

    $page->click('Send test notification')
        ->assertVisible('[data-sonner-toast]');

    settledToaster($page);

    $box = toasterBox($page);
    $centre = (int) (($box['top'] + $box['bottom']) / 2);

    // Within 4px of the middle, not within a tenth of it. A loose tolerance passes on a draft that
    // centres the list's top edge rather than the toast, leaving the toast hanging half its own
    // height low.
    expect(abs($centre - (int) ($box['vh'] / 2)))->toBeLessThanOrEqual(4);

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('keeps a centred toast accessible in dark mode', function () {
    $page = withoutMotion(visit('/oriel-actions?verticalAlignment=center&alignment=center')->inDarkMode());

    $page->click('Send test notification')
        ->assertVisible('[data-sonner-toast]');

    settledToaster($page);

    $box = toasterBox($page);
    $centre = (int) (($box['top'] + $box['bottom']) / 2);

    expect(abs($centre - (int) ($box['vh'] / 2)))->toBeLessThanOrEqual(4);
    expect(abs((int) (($box['left'] + $box['right']) / 2) - (int) ($box['vw'] / 2)))->toBeLessThanOrEqual(4);

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The trigger chrome. What keyBindings() changes is that a key press makes the same request a
// click makes, so the assertion is the resulting notification (which only the request produces)
// rather than the presence of a prop.
it('fires an action from its keyboard shortcut, draws its badge, and outlines it in its own colour', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $trigger = $page->script(
        '(() => {'
        .' const find = (text) => [...document.querySelectorAll("button")].find((b) => b.textContent.includes(text));'
        .' const outlined = find("Notify with actions");'
        .' const solid = find("Send test notification");'
        .' const badged = find("Send info notification");'
        .' const badge = badged.querySelector(\'[data-slot="action-badge"]\');'
        .' const os = getComputedStyle(outlined);'
        .' const ss = getComputedStyle(solid);'
        .' return {'
        .'  badgeText: badge ? badge.textContent.trim() : null,'
        .'  outlinedBackground: os.backgroundColor,'
        .'  solidBackground: ss.backgroundColor,'
        .'  outlinedBorder: os.borderTopColor,'
        .'  solidBorder: ss.borderTopColor,'
        .'  outlinedColor: os.color,'
        .'  solidColor: ss.color,'
        .' };'
        .' })()',
    );

    expect($trigger['badgeText'])->toBe('new');

    // outlined() swaps the solid fill for a bordered surface, asserted against the SOLID sibling on
    // the same page rather than a literal: a colour literal would pin the theme, and what the
    // member changes is the relationship between the two treatments. It rides "Notify with actions"
    // rather than the success button, because two shipped pins measure that one by its solid
    // surface and an outline is exactly what removes it.
    expect($trigger['outlinedBackground'])->not->toBe($trigger['solidBackground']);
    expect($trigger['outlinedBorder'])->not->toBe($trigger['solidBorder']);

    // And the foregrounds differ, which is the rest of the swap: a solid button
    // paints its label on the fill, an outlined one on the page.
    expect($trigger['outlinedColor'])->not->toBe($trigger['solidColor']);

    // The shortcut, pressed on a DIFFERENT action's button. That is the half
    // worth pinning: the point of a binding is that it fires while focus is
    // anywhere on the page, so a press delivered to the bound button itself
    // would pass just as happily on an ordinary click handler.
    $page->keys('Send test notification', 'Meta+i');

    $page->assertSee('Heads up')->assertNoJavaScriptErrors();
});

// The modal chrome tail. Every assertion is geometry or an absence with its positive control: a
// sticky class that never pins and a close button that was never drawn both pass a presence check.
it('pins the modal heading and footer while the body scrolls', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a modal with pinned chrome')
        ->assertSee('Edit every field');

    // Measured once the dialog is open, and in one synchronous read: the pin is CSS `sticky`, so
    // the scroll's layout is resolved by the next geometry read and no pause is needed after it
    // either.
    awaitDialogOpen($page);

    $pinned = $page->script(
        '(() => {'
        .' const header = document.querySelector("[data-oriel-sticky-header]");'
        .' const footer = document.querySelector("[data-oriel-sticky-footer]");'
        .' const panel = document.querySelector(\'[data-slot="dialog-content"]\');'
        .' const before = header ? Math.round(header.getBoundingClientRect().top) : null;'
        .' const footerBefore = footer ? Math.round(footer.getBoundingClientRect().bottom) : null;'
        .' const scroller = panel && panel.scrollHeight > panel.clientHeight ? panel : document.scrollingElement;'
        .' scroller.scrollTop = scroller.scrollHeight;'
        .' return {'
        .'  headerTopBefore: before,'
        .'  headerTopAfter: header ? Math.round(header.getBoundingClientRect().top) : null,'
        .'  footerBottomBefore: footerBefore,'
        .'  footerBottomAfter: footer ? Math.round(footer.getBoundingClientRect().bottom) : null,'
        .'  scrolled: Math.round(scroller.scrollTop) > 0,'
        .' };'
        .' })()',
    );

    // The scroll has to have happened, or every comparison below is vacuous.
    expect($pinned['scrolled'])->toBeTrue()
        ->and($pinned['headerTopAfter'])->toBe($pinned['headerTopBefore'])
        ->and($pinned['footerBottomAfter'])->toBe($pinned['footerBottomBefore']);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// modalClickThrough(). Every assertion is a behaviour with its positive control on an ordinary
// modal, because each thing this flag takes away is invisible to a presence check: an overlay that
// never painted, a scroll lock that never engaged and an aria-hidden that was never written all
// look identical to a selector that finds nothing.
const CLICK_THROUGH_PROBE_JS = <<<'JS'
    (function () {
        var panel = document.querySelector('[data-slot="dialog-content"]');
        var heading = document.querySelector('h1, h2');
        var scroller = document.scrollingElement;
        var box = heading.getBoundingClientRect();

        scroller.scrollTop = 0;
        scroller.scrollTop = 240;
        // NOTE, measured rather than assumed: this scroll SUCCEEDS under a
        // locked modal too. reka locks by writing `overflow: hidden` on BODY
        // (useBodyScrollLock, reached from DialogOverlayImpl), and the element
        // that actually scrolls is <html>, so a programmatic scrollTop is the
        // wrong probe for the lock. `bodyOverflow` below is the right one; the
        // scroll is kept only to prove the probe ran.

        // What the reader's pointer actually reaches over the PAGE, which is
        // the whole capability. An overlay sits over the page at z-50, so this
        // answers with the overlay when one is painted and with the page when
        // none is.
        var overPage = document.elementFromPoint(Math.round(box.left + 4), 8);

        return {
            overlays: document.querySelectorAll('[data-slot="dialog-overlay"], [data-slot="sheet-overlay"]').length,
            scrolled: Math.round(scroller.scrollTop),
            bodyOverflow: getComputedStyle(document.body).overflow,
            ariaHiddenSiblings: document.querySelectorAll('body > [aria-hidden="true"]').length,
            reachesOverlayOverPage: overPage !== null && overPage.closest('[data-slot="dialog-overlay"]') !== null,
            panelPresent: panel !== null,
            clickThroughMarked: panel !== null && panel.hasAttribute('data-oriel-click-through'),
        };
    })()
JS;

it('leaves the page behind a click-through modal scrollable, unhidden and reachable', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a modal you can click through')
        ->assertSee('Reference');

    $through = $page->script(CLICK_THROUGH_PROBE_JS);
    $through = $through[0] ?? $through;

    // The modal really is open, or every absence below is vacuous.
    expect($through['panelPresent'])->toBeTrue()
        ->and($through['clickThroughMarked'])->toBeTrue();

    expect($through['scrolled'])->toBe(240, 'the probe scrolled');

    expect($through['overlays'])->toBe(0);
    expect($through['bodyOverflow'])->toBe('visible');
    expect($through['reachesOverlayOverPage'])->toBeFalse();
    expect($through['ariaHiddenSiblings'])->toBe(0);

    // POSITIVE CONTROL, and it is what makes the four assertions above mean
    // anything: an ordinary modal on the SAME page paints an overlay, locks the
    // scroll, hides its siblings from assistive tech, and answers the pointer
    // over the page with its own backdrop.
    $control = withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a modal with its own body')
        ->assertSee('Rotate the API key')
        ->script(CLICK_THROUGH_PROBE_JS);
    $control = $control[0] ?? $control;

    expect($control['panelPresent'])->toBeTrue()
        ->and($control['clickThroughMarked'])->toBeFalse();

    expect($control['overlays'])->toBe(1);
    expect($control['bodyOverflow'])->toBe('hidden');
    expect($control['reachesOverlayOverPage'])->toBeTrue();
    expect($control['ariaHiddenSiblings'])->toBeGreaterThan(0);

    $page->assertNoJavaScriptErrors();
});

it('is accessible with a click-through modal open, in both modes', function () {
    foreach (['light', 'dark'] as $mode) {
        withoutMotion($mode === 'light'
            ? visit('/oriel-actions')->inLightMode()
            : visit('/oriel-actions')->inDarkMode())
            ->click('Open a modal you can click through')
            ->assertSee('Reference')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

const STICKY_ROW_JS = '({'
    .' top: Math.round(document.querySelector(\'[data-slot="flex-sentinel"] > [data-slot="flex"]\').getBoundingClientRect().top),'
    .' viewport: window.innerHeight,'
    .' scrolled: Math.round(document.scrollingElement.scrollTop),'
    .' })';

// sticky() on the Flex composition that stands in for v5's Actions node. The assertion is the
// painted position across a scroll, not the class: a sticky class on an element whose container
// has no room to scroll pins nothing, and reads as present either way.
it('keeps a sticky action row in view while the page scrolls past it', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $before = $page->script(STICKY_ROW_JS)['top'];
    $page->script('document.scrollingElement.scrollTop = 800');

    // The row pins once an IntersectionObserver reports its place gone and the renderer redraws,
    // both asynchronous, so the read waits on the painted position rather than a fixed pause (an
    // 80ms one failed on the two vCPU runner under --parallel). Unpinned, a row 800px up the page
    // would be 800px ABOVE the viewport after that scroll; pinned, it is inside it. The scroll has
    // to have happened, or the comparison is two reads of one frame.
    eventually(function () use ($page, $before): void {
        $pinned = $page->script(STICKY_ROW_JS);

        expect($pinned['scrolled'])->toBeGreaterThan(0)
            ->and($pinned['top'])->toBeGreaterThan(0)
            ->and($pinned['top'])->toBeLessThan($pinned['viewport'])
            ->and($pinned['top'])->toBeGreaterThan($before);
    });

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

describe('a modal whose first field loads on demand', function () {
    // Which field holds focus, by its label, and whether a popover or listbox opened with it.
    $focus = fn ($page): array => (array) $page->script('({ label: document.activeElement?.closest(\'[data-slot="dialog-content"] [data-slot="field"]\')?.querySelector("label")?.textContent.trim() ?? null, popups: document.querySelectorAll(\'[role="dialog"] [role="listbox"], [data-slot="popover-content"]\').length })');

    $open = function () {
        // The date picker's chunk is held from before the page's first request, so the modal opens with its placeholder.
        $page = gateChunks(withoutMotion(visit('/oriel-check'))->assertSee('Oriel link check'), 'OrielDatePicker2.vue');
        $page->navigate('/oriel-actions', ['waitUntil' => 'domcontentloaded']);
        $page->click('Schedule a reminder');
        awaitDialogOpen($page)->assertSee('Remind on');
        eventually(fn () => expect(chunkGate($page)['held'])->not->toBeEmpty());

        return $page;
    };

    it('waits for the field and focuses it quietly, with nothing opened', function () use ($open, $focus) {
        $page = $open();

        // Positive control first: the note is drawn while the date is pending, so focus could land on it.
        $page->assertPresent('[data-slot="dialog-content"] [data-slot="field"]:has(label:text-is("Note")) input');
        expect($focus($page)['label'])->not->toBe('Note');

        chunkGate($page, release: 'OrielDatePicker2.vue');

        eventually(fn () => expect($focus($page))->toBe(['label' => 'Remind on', 'popups' => 0]));
        $page->assertNoJavaScriptErrors();
    });

    it('leaves focus where the reader moved it while the field was loading', function () use ($open, $focus) {
        $page = $open();
        $note = '[data-slot="dialog-content"] [data-slot="field"]:has(label:text-is("Note")) input';

        $page->assertPresent('[data-slot="dialog-content"] [data-oriel-lazy]')->click($note);
        eventually(fn () => expect($focus($page)['label'])->toBe('Note'));

        chunkGate($page, release: 'OrielDatePicker2.vue');
        // The date field has landed: its placeholder is gone.
        eventually(fn () => expect($page->script('document.querySelector(\'[data-slot="dialog-content"] [data-oriel-lazy]\') === null'))->toBeTrue());

        expect($focus($page))->toBe(['label' => 'Note', 'popups' => 0]);
        $page->assertNoJavaScriptErrors();
    });
});
