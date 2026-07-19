<?php

// The shared demo nav (N1, ADR-0020): navigation between pages, the active-link
// state, the consolidated appearance toggle, and accessibility with the nav
// present in both modes. These pages are DB free, so no RefreshDatabase.

const NAV = '[aria-label="Demo pages"]';

it('navigates between demo pages from the top-bar nav', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->assertSee('Oriel link check')
        ->click(NAV.' >> text=Form')
        ->assertPathIs('/oriel-form')
        ->assertSee('Contact us')
        ->assertNoJavaScriptErrors();
});

it('marks the current page in the nav with an active state', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->assertAttribute(NAV.' >> text=Check', 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
});

it('navigates to the Profile page and marks it active', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->click(NAV.' >> text=Profile')
        ->assertPathIs('/oriel-profile')
        ->assertAttribute(NAV.' >> text=Profile', 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
});

it('toggles the appearance for the whole layout from the nav', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'light')
        ->click('[data-testid="appearance-toggle"]')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the nav present in light mode', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the nav present in dark mode', function () {
    withoutMotion(visit('/oriel-check')->inDarkMode())
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
