<?php

declare(strict_types=1);

/**
 * The docs gallery: the documentation's own examples, which the screenshot pipeline photographs.
 * Each surface is checked for the state its picture shows, and the page passes axe in both modes.
 */
it('draws the action and group trigger chrome the actions pages document', function () {
    $page = withoutMotion(visit('/oriel-docs-gallery')->inLightMode());

    $page->assertSee('Send invoice')
        ->assertPresent('button:has(span.sr-only:text-is("Mark as done")) svg')
        ->assertPresent('button[aria-label="Workspace settings"] svg')
        ->assertPresent('[data-testid="gallery-group-tooltip"]')
        ->assertPresent('[data-testid="gallery-group-size"]');

    $page->hover('text=Publish')->assertSee('Add a title before publishing');

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('lists a disabled plan option, draws the tags input affixes, and confirms a member removal', function () {
    $page = withoutMotion(visit('/oriel-docs-gallery')->inLightMode());

    $page->click('[data-slot="field"]:has-text("Plan") [role="combobox"]')
        ->assertPresent('[role="option"][data-disabled]:has-text("Enterprise")')
        ->assertPresent('[role="option"]:not([data-disabled]):has-text("Pro")')
        ->keys('[role="listbox"]', 'Escape');

    $page->assertSee('max 5');

    $page->click('button[aria-label="Remove item 1"]')
        ->assertSee('Remove this member?');

    $page->assertNoJavaScriptErrors();
});

it('passes axe in dark mode', function () {
    withoutMotion(visit('/oriel-docs-gallery')->inDarkMode())
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
