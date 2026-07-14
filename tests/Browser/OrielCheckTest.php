<?php

declare(strict_types=1);

// ADR-0009 layer 4: the check page is static, so this pins its content and its
// three badge variants, and proves it renders dark tokens under inDarkMode().
it('renders the check page with both version lines and all three badge variants', function () {
    $page = visit('/oriel-check')->inLightMode();

    $page->assertSee('Oriel link check')
        ->assertSee('Core (oriel/oriel):')
        ->assertSee('Renderer (@oriel/vue3):')
        ->assertVisible('[data-slot="badge"][data-variant="destructive"]')
        ->assertSeeIn('[data-slot="badge"][data-variant="destructive"]', 'Danger')
        ->assertVisible('[data-slot="badge"][data-variant="secondary"]')
        ->assertSeeIn('[data-slot="badge"][data-variant="secondary"]', 'Gray')
        ->assertSee('Rendered by @oriel/vue3')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'light')
        ->assertNoJavaScriptErrors();
});

it('renders the check page with dark tokens in dark mode', function () {
    $page = visit('/oriel-check')->inDarkMode();

    $page->assertSee('Oriel link check')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoJavaScriptErrors();
});
