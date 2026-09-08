<?php

declare(strict_types=1);

// ADR-0009 layer 4: the check page is static, so this pins its content and the
// full badge palette, proves it renders dark tokens under inDarkMode(), and
// gates the palette on axe-serious in both modes (ADR-0009 amendment / ADR-0010).
it('renders the check page with both version lines and the full badge palette', function () {
    $page = visit('/oriel-check')->inLightMode();

    $page->assertSee('Oriel link check')
        ->assertSee('Core (oriel/oriel):')
        ->assertSee('Renderer (@oriel/vue3):')
        ->assertSee('Rendered by @oriel/vue3')
        ->assertVisible('[data-slot="badge"][data-variant="secondary"]')
        ->assertSeeIn('[data-slot="badge"][data-variant="secondary"]', 'Gray')
        ->assertVisible('[data-slot="badge"][data-variant="destructive"]')
        ->assertSeeIn('[data-slot="badge"][data-variant="destructive"]', 'Danger')
        ->assertVisible('[data-slot="badge"].bg-success')
        ->assertSeeIn('[data-slot="badge"].bg-success', 'Success')
        ->assertVisible('[data-slot="badge"].bg-warning')
        ->assertSeeIn('[data-slot="badge"].bg-warning', 'Warning')
        ->assertVisible('[data-slot="badge"].bg-info')
        ->assertSeeIn('[data-slot="badge"].bg-info', 'Info')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'light')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the check page with dark tokens in dark mode', function () {
    $page = visit('/oriel-check')->inDarkMode();

    $page->assertSee('Oriel link check')
        ->assertVisible('[data-slot="badge"].bg-success')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

/**
 * ADR-0077 D4, and the browser layer is not a nicety here: the playground
 * serves a BUILT bundle, so `process.env.NODE_ENV` is "production" and this is
 * the only layer that exercises the production branch end to end. The renderer's
 * unit tests reach it by stubbing the environment, which proves the branch and
 * not the build.
 */
it('tells a reader that a node could not be displayed, without naming its type', function () {
    $page = visit('/oriel-check')->inLightMode();

    $page->assertVisible('[data-slot="oriel-unrenderable-node"]')
        ->assertSee('could not be displayed')
        // The elected half of D4. The type is a developer's identifier, so it
        // stays out of the page a reader is looking at; the console still
        // carries it in both modes.
        ->assertDontSee('playground:deliberately-unregistered')
        // The dev-only fallback must NOT be what shipped here. Without this the
        // assertions above would pass just as happily on a development build,
        // which is the one thing this test exists to tell apart.
        ->assertMissing('[data-oriel-unknown-type]')
        ->assertNoAccessibilityIssues();

    // role=alert, as the ADR-0074 family uses, because a node can sit anywhere
    // in the tree and the notice has to announce wherever it lands.
    expect($page->script('document.querySelector(\'[data-slot="oriel-unrenderable-node"]\').getAttribute("role")'))
        ->toBe('alert');
});

it('draws the unrenderable notice legibly in dark mode too', function () {
    // Its palette is the destructive one the host tunes in BOTH modes, and a
    // contrast regression on it would be invisible to the light-mode test
    // above, which is the reason this scan exists separately.
    visit('/oriel-check')->inDarkMode()
        ->assertVisible('[data-slot="oriel-unrenderable-node"]')
        ->assertSee('could not be displayed')
        ->assertNoAccessibilityIssues();
});
