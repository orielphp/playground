<?php

declare(strict_types=1);

// The notify and confirm scenarios are the integration net for the toaster (a fresh remount must
// still toast) and for the action semantics (confirm gate, no effect on dismiss).
it('renders the three actions with the correct color surfaces', function () {
    $page = visit('/oriel-actions')->inLightMode();

    $page->assertAttribute('internal:role=button[name="Send test notification"i]', 'data-variant', 'default')
        ->assertAttribute('internal:role=button[name="Reset demo data"i]', 'data-variant', 'destructive')
        ->assertVisible('button.bg-success')
        ->assertSeeIn('button.bg-success', 'Send info notification')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('shows an info toast when the success-colored action is fired', function () {
    $page = visit('/oriel-actions');

    // The action carries a badge, a badge rides inside the trigger, and a count is information a
    // screen reader wants, so it joins the button's accessible name. The selector says the whole
    // name rather than reaching past it.
    $page->click('Send info notification new')
        ->assertVisible('[data-sonner-toast][data-type="info"]')
        ->assertSee('Heads up')
        ->assertSee('This is an informational notification raised by a success-colored action.')
        ->assertNoJavaScriptErrors();
});

it('shows a success toast when the plain action is fired', function () {
    $page = visit('/oriel-actions')->inLightMode();

    $page->click('Send test notification')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Test notification sent')
        ->assertSee('This is a demo notification raised by an action.')
        ->assertNoJavaScriptErrors();

    // The success toast is a solid fill driven by the --success token (not vue-sonner rich-colors,
    // which measure ~2.2:1 in light mode). Read the actually rendered surface and text colours and
    // compute the real WCAG ratio in-browser (canvas-normalised so it works whether the browser
    // reports the computed colour as rgb() or oklch()). `green` pins that the fill is the status
    // token, not a neutral popover surface that would pass the ratio gate by accident.
    // Both the title (toast root colour) and the description must clear AA on the fill. The
    // description is checked separately because vue-sonner hardcodes a fixed gray for it;
    // oriel.css forces it to inherit the fill's foreground, and this assertion pins that the
    // inherit actually wins the cascade (a regression there would drop the body text to ~2:1).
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

it('opens the confirm dialog and raises no toast when dismissed with Escape', function () {
    $page = visit('/oriel-actions');

    $page->click('Reset demo data')
        ->assertVisible('[role="alertdialog"]')
        ->assertSee('Reset demo data?')
        ->keys('[data-slot="alert-dialog-content"]', 'Escape')
        ->assertMissing('[role="alertdialog"]')
        ->assertNotPresent('[data-sonner-toast]')
        ->assertNoJavaScriptErrors();
});

it('closes the confirm dialog on Cancel without raising a toast', function () {
    $page = visit('/oriel-actions');

    $page->click('Reset demo data')
        ->assertVisible('[role="alertdialog"]')
        ->click('[data-slot="alert-dialog-cancel"]')
        ->assertMissing('[role="alertdialog"]')
        ->assertNotPresent('[data-sonner-toast]')
        ->assertNoJavaScriptErrors();
});

it('raises a warning toast when the reset action is confirmed', function () {
    $page = visit('/oriel-actions');

    $page->click('Reset demo data')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="warning"]')
        ->assertSee('Demo data reset')
        ->assertSee('The demo records have been restored to their defaults.')
        ->assertNoJavaScriptErrors();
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

it('renders the actions page in dark mode', function () {
    $page = visit('/oriel-actions')->inDarkMode();

    $page->assertSee('Actions')
        ->assertVisible('button.bg-success')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ---- the notification breadth, in a real browser ----

it('keeps a persistent toast up while a timed one leaves', function () {
    // The one property a persistent toast has that no presence assertion covers:
    // it is still there after the default duration has passed, while a plain one
    // beside it is not.
    $page = visit('/oriel-actions')->inLightMode();

    $page->click('Notify persistently with an icon')
        ->assertVisible('[data-sonner-toast]')
        ->assertSee('Import still running');

    $page->click('Send test notification')
        ->assertSee('Test notification sent');

    // vue-sonner's default is 4s, so the wait on the timed toast leaving reaches past it; once it
    // has gone, the persistent one has outlived the same timer.
    eventually(fn () => $page->assertDontSee('Test notification sent'), 10_000);

    $page->assertSee('Import still running')
        ->assertNoJavaScriptErrors();
});

it('renders a registered icon on a notification that names one', function () {
    $page = visit('/oriel-actions')->inLightMode();

    $page->click('Notify persistently with an icon')
        ->assertVisible('[data-sonner-toast] [data-icon] .lucide-circle-alert')
        ->assertNoJavaScriptErrors();
});

it('replaces the toast in place when a predictable id repeats', function () {
    // Two sends under one id in one request: one toast, showing the second payload.
    $page = visit('/oriel-actions')->inLightMode();

    $page->click('Notify twice under one id')
        ->assertSee('Import: 2 of 2 files done')
        ->assertDontSee('Import: 1 of 2 files')
        ->assertNoJavaScriptErrors();

    expect($page->script('document.querySelectorAll("[data-sonner-toast]").length'))->toBe(1);
});

it('navigates from a url action inside a toast', function () {
    $page = visit('/oriel-actions')->inLightMode();

    $page->click('Notify with actions')
        ->assertVisible('[data-sonner-toast] [data-description] button >> nth=0')
        ->assertSee('Project archived')
        // The action is a real Action node rendered by OrielAction, so its click
        // is the same Inertia visit a page action makes.
        ->click('[data-sonner-toast] [data-description] button >> nth=0')
        ->assertPathIs('/oriel-projects')
        ->assertNoJavaScriptErrors();
});

it('confirms then dispatches from an action inside a toast, and dismisses it', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->click('Notify with actions')
        ->assertSee('Project archived')
        ->click('[data-sonner-toast] [data-description] button >> nth=1')
        // The hoisted confirmation, inherited for free because an in-toast action is a full Action
        // node.
        ->assertSee('Undo the archive?')
        ->click('[data-slot="alert-dialog-action"]')
        // The handler flashes its own notification, and the action's toast closed on dispatch, so
        // exactly one toast is on screen.
        ->assertSee('Test notification sent')
        ->assertDontSee('Project archived')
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

it('keeps the toast action out of the tab order, inside the polite live region', function () {
    // The ARIA reality decides. vue-sonner keeps its container at tabIndex -1 and reachable by its
    // hotkey, so an in-toast action is announced but never tabbed to, which is why it must not be
    // the only route to an operation. Asserted rather than assumed, because it is a documented
    // limitation of the affordance.
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->click('Notify with actions')
        ->assertVisible('[data-sonner-toast] [data-description] button >> nth=0');

    $aria = $page->script(<<<'JS'
        (() => {
            const region = document.querySelector('section[aria-live="polite"]');
            const button = document.querySelector('[data-sonner-toast] [data-description] button');

            return [region.getAttribute('tabindex'), region.contains(button), region.getAttribute('aria-label')];
        })()
    JS);

    expect($aria[0])->toBe('-1')
        ->and($aria[1])->toBeTrue()
        ->and($aria[2])->toContain('Notifications');
});

// ---- the non-visit failure treatments ----

it('says the session expired when a modal prefill comes back 401', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->click('Open a modal whose prefill expires')
        // Both surfaces speak: the modal shows its fetch-error state, because the form genuinely
        // has no values, and the toast says which failure it was, so this does not look like a
        // broken endpoint.
        ->assertSee('This form could not be loaded.')
        ->assertVisible('[data-sonner-toast][data-type="error"]')
        ->assertSee('Your session has expired')
        ->assertNoJavaScriptErrors();
});

it('says to wait when a modal prefill comes back 429', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->click('Open a modal whose prefill is throttled')
        ->assertSee('This form could not be loaded.')
        ->assertVisible('[data-sonner-toast][data-type="error"]')
        ->assertSee('Too many requests')
        ->assertNoJavaScriptErrors();
});

// The modal breadth.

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

it('draws an arbitrary body above the form and a content footer below it', function () {
    withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a modal with its own body')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSeeIn('[data-slot="modal-content"]', 'Rotating the key invalidates')
        ->assertSeeIn('[data-slot="modal-content-footer"]', 'audit log for thirty days')
        // The form is still there between them, which is v5's own order.
        ->assertPresent('[data-slot="dialog-content"] form')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('draws a read-only modal from content alone, with no form', function () {
    withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a read-only modal')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSeeIn('[data-slot="modal-content"]', 'declares no schema')
        // The suppression and its positive control: no form, but the content
        // that stands in for it IS drawn.
        ->assertNotPresent('[data-slot="dialog-content"] form')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('refuses Escape when the action turned that dismissal off, and shows its extra footer action', function () {
    withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open an undismissable modal')
        ->assertVisible('[data-slot="dialog-content"]')
        // An extra footer action sits beside the submit button.
        ->assertSee('Save as draft')
        ->keys('[data-slot="dialog-content"]', 'Escape')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertNoJavaScriptErrors();
});

// The click-away half is pinned at the renderer unit layer (guardClickAway) rather than here. A
// centred dialog covers the centre of its own overlay, so Playwright's actionability model cannot
// aim an outside click at it, and forcing one past the interception would test the harness rather
// than the flag.

it('still dismisses a modal that did not turn its dismissals off', function () {
    // The positive control for the refusal above: the same gestures on an
    // ordinary modal do close it, so the pin is the flags rather than a
    // keypress that never reached the dialog.
    withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a slide-over')
        ->assertVisible('[data-slot="sheet-content"]')
        ->keys('[data-slot="sheet-content"]', 'Escape')
        ->assertMissing('[data-slot="sheet-content"]')
        ->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------------------
// The two effect members that are not about modals, and the prefill mode that is not about
// fetching.
// ---------------------------------------------------------------------------

it('closes a notification the server sent, by the id the server named', function () {
    // The observed property: the toast the reader can see goes away. Asserting the effect arrived
    // would pass on a client that received it and dismissed nothing.
    $page = visit('/oriel-actions')->inLightMode();

    $page->click('Send the sticky notice')
        ->assertVisible('[data-sonner-toast]')
        ->assertSee('Export in progress');

    $page->click('Dismiss it from the server')
        ->assertDontSee('Export in progress')
        ->assertNoJavaScriptErrors();
});

it('leaves the sticky notice up when nothing closes it', function () {
    // The positive control for the suppression above. "It is gone" passes just as
    // happily on a toast that was never shown, or one that timed out by itself,
    // and this one is persistent precisely so neither can be the explanation.
    $page = visit('/oriel-actions')->inLightMode();

    // A bounded wait, kept on purpose: a toast that does NOT time out has no event to wait on, so
    // outliving vue-sonner's 4s default is the behaviour itself.
    $page->click('Send the sticky notice')
        ->assertSee('Export in progress')
        ->wait(6)
        ->assertSee('Export in progress')
        ->assertNoJavaScriptErrors();
});

it('can show the same notice again after the server closed it', function () {
    // The interplay pin, at the layer a reader would meet it. Closing dismisses and forgets: the
    // toast map skips an identical repeat, so a close that only dismissed would make this notice
    // unshowable for the life of the page.
    $page = visit('/oriel-actions')->inLightMode();

    $page->click('Send the sticky notice')->assertSee('Export in progress');
    $page->click('Dismiss it from the server')->assertDontSee('Export in progress');
    $page->click('Send the sticky notice')
        ->assertSee('Export in progress')
        ->assertNoJavaScriptErrors();
});

it('dispatches a window event the page can listen for, exactly once', function () {
    // The effect whose whole job is to leave Oriel, so the assertion is the DOM event a host
    // listener actually receives. Counting rather than checking presence is the idempotence pin:
    // an effect consumed twice fires this listener twice, which nothing about the DOM would
    // otherwise reveal.
    $page = awaitMounted(visit('/oriel-actions')->inLightMode());

    $page->script(<<<'JS'
        window.__heard = [];
        window.addEventListener('oriel-playground:announced', function (event) {
            window.__heard.push(event.detail);
        });
    JS);

    // assertScript rather than a bare read, because it WAITS. This effect renders
    // nothing by design, so there is no visible settle point to assert first, and
    // a plain read would race the round trip and pass vacuously on zero.
    $page->click('Announce to the page')
        ->assertScript('window.__heard.length', 1)
        ->assertNoJavaScriptErrors();

    $heard = $page->script('JSON.stringify(window.__heard)');

    expect(json_decode((string) $heard, true))->toBe([['source' => 'the actions demo']]);
});

it('opens a literally prefilled modal with NO prefill request', function () {
    // A form showing the right values proves nothing on its own: a fetching prefill produces the
    // identical DOM a beat later. What separates the two is whether anything was asked of the
    // server, so that is what is asserted.
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->script(<<<'JS'
        (function () {
            if (window.__prefillProbeInstalled) { return; }
            window.__prefillProbeInstalled = true;
            window.__prefillCalls = [];

            var fetchImpl = window.fetch;
            window.fetch = function (input, init) {
                window.__prefillCalls.push(typeof input === 'string' ? input : (input && input.url) || '');
                return fetchImpl.apply(this, arguments);
            };

            var open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) {
                window.__prefillCalls.push(url);
                return open.apply(this, arguments);
            };
        })();
    JS);

    $page->click('Edit the saved draft')
        ->assertVisible('[role="dialog"]')
        ->assertSee('Saved draft');

    // The values are there...
    $page->assertValue('[data-slot="dialog-content"] >> input >> nth=0', 'Quarterly report')
        ->assertValue('[data-slot="dialog-content"] >> input >> nth=1', 'Numbers are up.');

    // ...and nothing was fetched to put them there.
    $calls = json_decode((string) $page->script('JSON.stringify(window.__prefillCalls)'), true) ?? [];

    expect(collect($calls)->filter(fn (string $url): bool => str_contains($url, '/oriel-actions/notify')))->toBeEmpty();

    $page->assertNoJavaScriptErrors();
});

it('passes axe with the sticky notice open, in both modes', function (string $mode) {
    $page = withoutMotion(visit('/oriel-actions'));
    $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->click('Send the sticky notice')
        ->assertSee('Export in progress')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

// ---- toaster placement ----
//
// Placement is a layout flag, and presence passes on a toaster stuck in the wrong corner, so every
// assertion here reads painted geometry off the toaster's own rect against the viewport, never the
// data-x-position / data-y-position attributes, which the renderer's unit suite already pins and
// which a broken stylesheet would leave perfectly correct.
/**
 * Waits for the toaster to settle before any centred-placement measurement.
 *
 * A toast is `position: absolute` inside its list, so the list has no height of its own and
 * vue-sonner publishes the front toast's measured height as `--front-toast-height`. The centring
 * rule in oriel.css reads that property, which means it is exact from the moment vue-sonner has
 * measured and a no-op for the frame before. That frame is inside the toast's own entry animation,
 * so it is not a state a reader rests on, but an assertion fired on `assertVisible` alone can race
 * it and measure 73px off.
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

    // Right half and top half of the viewport, measured rather than asserted by
    // attribute. The gap to each edge is what the reader actually sees.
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
    // withoutMotion, because a toast ENTERS with a 400ms transform transition
    // and every measurement taken during it is off by roughly the toast's own
    // height. This is the same transient discipline the axe scans use.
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

it('ignores a placement a reader invents, falling back to the host default', function () {
    $page = visit('/oriel-actions?alignment=nowhere&verticalAlignment=sideways')->inLightMode();

    $page->click('Send test notification')
        ->assertVisible('[data-sonner-toast]');

    $box = toasterBox($page);

    // Same corner as the default test above: an unknown claim is dropped
    // server side rather than reaching the renderer's closed union.
    expect($box['left'])->toBeGreaterThan((int) ($box['vw'] / 2));
    expect($box['top'])->toBeLessThan((int) ($box['vh'] / 2));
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

    // The badge rides inside the trigger rather than beside it.
    expect($trigger['badgeText'])->toBe('new');

    // outlined() swaps the solid fill for a bordered surface, which is asserted
    // against the SOLID sibling on the same page rather than against a literal:
    // a colour literal would pin the theme, and what the member changes is the
    // relationship between the two treatments. It rides "Notify with actions"
    // rather than the success button, because two shipped pins measure that one
    // by its solid surface and an outline is exactly what removes it.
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

// v5's mousetrap directive answers a binding only when no modal is open or the trigger sits inside
// it, so a shortcut pressed behind a modal neither posts nor opens a second copy of its own. The
// half after Escape is the positive control: the same press on the same page fires once the modal
// is gone.
it('does not fire a keyboard shortcut behind an open modal, and fires it again once the modal closes', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a modal with pinned chrome')
        ->assertSee('Edit every field');

    // Pressed where focus is (inside the modal): the page beneath takes no pointer, so a press
    // aimed at it would wait on a click that can never land.
    $posts = "performance.getEntriesByType('resource').filter((e) => e.name.endsWith('/oriel-actions/info')).length";

    $page->keys(':focus', 'Meta+i');
    $page->assertSee('Edit every field')->assertNoJavaScriptErrors();

    $page->keys(':focus', 'Escape');
    awaitDialogClosed($page)->assertDontSee('Edit every field');

    // The settled signal for the press behind the modal: this later post is answered, and the
    // first press, had it posted, would have been answered before it, so exactly one is on the
    // timeline.
    $page->keys(':focus', 'Meta+i');
    $page->assertSee('Heads up')->assertNoJavaScriptErrors();
    expect($page->script($posts))->toBe(1);
});

// The modal chrome tail. Every assertion is geometry or an absence with its positive control: a
// sticky class that never pins and a close button that was never drawn both pass a presence check.
it('pins the modal heading and footer while the body scrolls', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a modal with pinned chrome')
        ->assertSee('Edit every field');

    // Measured once the dialog is open, and in one synchronous read: the pin is CSS `sticky`, so the
    // scroll's layout is resolved by the next geometry read and no pause is needed after it either.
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
        // Pinned means the painted position does not move with the content.
        ->and($pinned['headerTopAfter'])->toBe($pinned['headerTopBefore'])
        ->and($pinned['footerBottomAfter'])->toBe($pinned['footerBottomBefore']);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('draws a modal with neither a submit nor a close button, and Escape still leaves it', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a modal with no submit and no close button')
        ->assertSee('Audit trail');

    $controls = $page->script(
        '(() => {'
        .' const panel = document.querySelector(\'[data-slot="dialog-content"]\');'
        .' return {'
        .'  submits: panel.querySelectorAll(\'button[type="submit"]\').length,'
        .'  closes: panel.querySelectorAll(\'[data-slot="dialog-close"]\').length,'
        .'  buttons: panel.querySelectorAll("button").length,'
        .' };'
        .' })()',
    );

    expect($controls['submits'])->toBe(0)
        ->and($controls['closes'])->toBe(0);

    // POSITIVE CONTROL, and it is the assertion that matters: a modal that
    // declared neither suppression DOES draw both, so the absences above are
    // the flags rather than a modal that never had the controls.
    $control = withoutMotion(visit('/oriel-actions')->inLightMode())
        ->click('Open a modal with its own body')
        ->assertSee('Rotate the API key')
        ->script(
            '(() => {'
            .' const panel = document.querySelector(\'[data-slot="dialog-content"]\');'
            .' return {'
            .'  submits: panel.querySelectorAll(\'button[type="submit"]\').length,'
            .'  closes: panel.querySelectorAll(\'[data-slot="dialog-close"]\').length,'
            .' };'
            .' })()',
        );

    expect($control['submits'])->toBe(1)
        ->and($control['closes'])->toBe(1);

    $page->assertNoJavaScriptErrors();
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

// A badge rides inside the trigger, so it joins the button's accessible name, which is correct (a
// count is information a screen reader wants) and is also why the label and the badge must not run
// together: Vue strips whitespace containing a newline between elements, so the name would compute
// as one word.
it('separates a trigger badge from its label in the accessible name', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $name = $page->script(
        '(() => { const b = [...document.querySelectorAll("button")].find((x) => x.textContent.includes("Send info notification"));'
        .' return { text: b.textContent, hasBadge: !!b.querySelector(\'[data-slot="action-badge"]\') }; })()',
    );

    expect($name['hasBadge'])->toBeTrue()
        // The space is the assertion. Without it the name is
        // "Send info notificationnew", which announces as one word and which no
        // visual check can see.
        ->and($name['text'])->toBe('Send info notification new');

    $page->assertNoJavaScriptErrors();
});

// The actions residue, member 6: a group item's key binding answers as selecting it would, with
// the menu closed, as v5's grouped action binds its own list item. The toast only the request
// produces is the assertion; the press lands on another button, as the binding is page-wide.
it('fires a group item from its key binding with the menu closed', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->assertDontSee('Test notification sent')
        ->assertMissing('[data-slot="dropdown-menu-content"]');

    $page->keys('Notify with actions', 'Meta+Shift+E');

    $page->assertSee('Test notification sent')
        ->assertMissing('[data-slot="dropdown-menu-content"]')
        ->assertNoJavaScriptErrors();
});

// Member 5: a confirmation draws its content and footer actions, here a group item's, and
// confirming it is left alone, since it would reset the demo data. Not scanned by axe here: every
// confirmation opened alone, a row's Delete included, raises aria-hidden-focus that the gate's
// focus-trap exception covers only while axe sees a modal open, and it does not count a lone
// alertdialog (pre-existing, filed with the actions residue). The same content is scanned in both
// modes over the task Edit modal, in OrielRowRecordModalTest.
it('draws a group item\'s confirmation content and footer action beside its question', function (string $mode) {
    $page = withoutMotion(visit('/oriel-actions')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());

    $page->click('More actions')
        ->hover('[data-slot="dropdown-menu-sub-trigger"]')
        ->click('[data-slot="dropdown-menu-sub-content"] >> text="Reset demo data"')
        ->assertSeeIn('[role="alertdialog"]', 'Reset demo data?')
        ->assertSeeIn('[role="alertdialog"] [data-slot="modal-content"]', 'Projects, tasks and users go back to the seeded set.')
        ->assertVisible('[role="alertdialog"] button:has-text("Back to the check page")')
        ->assertVisible('[role="alertdialog"] button:has-text("Keep data")')
        ->click('[role="alertdialog"] button:has-text("Keep data")')
        ->assertMissing('[role="alertdialog"]')
        ->assertDontSee('Demo data reset')
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);
