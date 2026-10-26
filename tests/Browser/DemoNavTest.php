<?php

// The shared demo nav: navigation between pages, the active-link state, the consolidated
// appearance toggle, and accessibility with the nav present in both modes.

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

// A page with a route and no link from any other page is unreachable, so the nav is the only way
// in. The regression asserts reachability from the nav specifically, not merely that the route
// responds (routes/web.php already proves that).
it('reaches the Reactive page from the top-bar nav', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->click(NAV.' >> text=Reactive')
        ->assertPathIs('/oriel-reactive')
        ->assertAttribute(NAV.' >> text=Reactive', 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
});

it('reaches the Wizard page from the top-bar nav', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->click(NAV.' >> text=Wizard')
        ->assertPathIs('/oriel-wizard')
        ->assertAttribute(NAV.' >> text=Wizard', 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
});

// The same property for the Filters and Query builder pages.
it('reaches the Filters page from the top-bar nav', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->click(NAV.' >> text=Filters')
        ->assertPathIs('/oriel-filter-placement')
        ->assertAttribute(NAV.' >> text=Filters', 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
});

it('reaches the Query builder page from the top-bar nav', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->click(NAV.' >> text=Query builder')
        ->assertPathIs('/oriel-query-builder')
        ->assertAttribute(NAV.' >> text=Query builder', 'aria-current', 'page')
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

// Seven demo links plus the appearance toggle measure 696px in one non-wrapping row, so at 390px
// the nav would overflow the viewport and hand every demo page a horizontal scrollbar. This is a
// layout flag, so the assertion is computed geometry (the document's own scroll extent), never the
// presence of a wrap class, which passes just as happily on a nav that still overflows. The 1280
// case is the positive control: it proves the probe can observe an overflow-free document rather
// than always reporting one.
function documentScrollExtent(): string
{
    return '(() => { const d = document.documentElement;'
        .' return { scrollWidth: d.scrollWidth, clientWidth: d.clientWidth }; })()';
}

it('keeps the demo nav inside the viewport at a narrow width', function () {
    $extent = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 390, 844)
        ->script(documentScrollExtent());

    expect($extent['scrollWidth'])->toBe($extent['clientWidth']);
});

it('keeps the demo nav inside the viewport at desktop width', function () {
    $extent = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 1280, 900)
        ->script(documentScrollExtent());

    expect($extent['scrollWidth'])->toBe($extent['clientWidth']);
});
