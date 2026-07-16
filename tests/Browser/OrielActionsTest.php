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
    $page = visit('/oriel-actions');

    $page->click('Send test notification')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Test notification sent')
        ->assertSee('This is a demo notification raised by an action.')
        ->assertNoJavaScriptErrors();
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

it('renders the actions page in dark mode', function () {
    $page = visit('/oriel-actions')->inDarkMode();

    $page->assertSee('Actions')
        ->assertVisible('button.bg-success')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
