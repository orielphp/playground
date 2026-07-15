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
