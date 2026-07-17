<?php

declare(strict_types=1);

// ADR-0009 layer 4. The notify and confirm scenarios are the integration
// regression net for the toaster fix (a fresh remount must still toast) and
// for the ADR-0008 action semantics (confirm gate, no effect on dismiss).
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

    $page->click('Send info notification')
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

    // ADR-0010 amendment: the success toast is a solid fill driven by the
    // --success token (not vue-sonner rich-colors, which measured ~2.2:1 in
    // light mode). Read the actually rendered surface and text colours and
    // compute the real WCAG ratio in-browser (canvas-normalised so it works
    // whether the browser reports the computed colour as rgb() or oklch()).
    // `green` pins that the fill is the status token, not a neutral popover
    // surface that would pass the ratio gate by accident.
    // Both the title (toast root colour) and the description must clear AA on
    // the fill. The description is checked separately because vue-sonner
    // hardcodes a fixed gray for it; oriel.css forces it to inherit the fill's
    // foreground, and this assertion pins that the inherit actually wins the
    // cascade (a regression there would drop the body text to ~2:1).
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

it('opens the standalone page-level action group and lists its items', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->click('More actions')
        ->assertSee('Send test notification')
        ->assertSee('Danger zone')
        ->assertSee('Reset demo data')
        ->assertVisible('[data-slot="dropdown-menu-separator"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('advances a three-step modal chain through flashed open-modal effects', function () {
    // ADR-0018 D6 + amendment A1: finishing each step flashes an open-modal effect
    // that presents the next; the client closes the current step on success (no
    // closeModal effect), so each step nets one open modal and the chain advances.
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->click('Start the three-step setup')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('Step 1 of 3')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Demo project')
        ->click('Continue')
        ->assertSee('Step 2 of 3')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'confirmed')
        ->click('Continue')
        ->assertSee('Step 3 of 3')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'acknowledged')
        ->click('Finish')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Setup complete')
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
