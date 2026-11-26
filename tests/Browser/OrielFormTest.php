<?php

declare(strict_types=1);

it('renders all five fields and the submit button', function () {
    $page = visit('/oriel-form');

    $page->assertSee('Contact us')
        ->assertVisible('[placeholder="Ada Lovelace"]')
        ->assertVisible('[placeholder="ada@example.com"]')
        ->assertVisible('[data-slot="select-trigger"]')
        ->assertVisible('[placeholder="How can we help?"]')
        ->assertVisible('[data-slot="switch"]')
        ->assertSee('Send message')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('selects a topic with the keyboard from the portalled listbox', function () {
    // The skip's cause holds by both keyboard paths under withoutMotion. The body asserts the
    // selected value, because assertNoJavaScriptErrors() alone passes just as happily on a key
    // press that never lands.
    $page = withoutMotion(visit('/oriel-form'));

    $page->keys('[data-slot="select-trigger"]', ['Enter'])
        ->keys('[data-slot="select-content"]', ['ArrowDown'])
        ->keys('[data-slot="select-content"]', ['Enter'])
        ->assertSeeIn('[data-slot="select-trigger"]', 'Sales')
        ->assertNoJavaScriptErrors();
})->skip('reka-ui portalled listbox: keyboard selection does not route through the Pest browser plugin\'s key presses. RE-VERIFIED 2026-08-17 at pest-plugin-browser 4.3.1 / playwright 1.61.1 / reka-ui 2.10.1, by BOTH paths (typeahead and ArrowDown/Enter) and under withoutMotion, which is what unskipped the portalled-menu sibling. The body now asserts the selected value rather than only the absence of a JS error, so a future re-attempt measures the thing instead of passing vacuously. The mouse path covers portal selection; keyboard is verified in the agent-browser visual review.');

it('flips the subscribe toggle and applies the reka-nova checked styling', function () {
    $page = visit('/oriel-form');

    $page->assertAttribute('[data-slot="switch"]', 'data-state', 'unchecked')
        ->click('[data-slot="switch"]')
        ->assertAttribute('[data-slot="switch"]', 'data-state', 'checked')
        ->assertNoJavaScriptErrors();

    // The checked track background comes from the reka-nova data-checked:bg-primary variant, which
    // the host has only because @orielphp/vue3/oriel.css supplies it. Removing that single import
    // leaves the variant uncompiled and the track transparent, so this computed-style check pins
    // the import contract where the data-state assertion above (driven by reka-ui JS) cannot.
    $trackBackground = $page->script(
        "getComputedStyle(document.querySelector('[data-slot=\"switch\"]')).backgroundColor"
    );

    expect($trackBackground)->not->toBe('rgba(0, 0, 0, 0)');
});

it('shows a success toast, resets the fields, and clears errors on a valid submit', function () {
    $page = visit('/oriel-form');

    $page->fill('[placeholder="Ada Lovelace"]', 'Ada Lovelace')
        ->fill('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('[data-slot="select-trigger"]')
        ->click('Sales')
        ->fill('[placeholder="How can we help?"]', 'Hello there, this is a test message.')
        ->submit()
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Message sent')
        ->assertSee('Thanks! We will reply within a day.')
        ->assertValue('[placeholder="Ada Lovelace"]', '')
        ->assertNotPresent('[data-slot="field-error"]')
        ->assertNoJavaScriptErrors();
});

it('renders the vendored date-time panel and its declared display format accessibly', function () {
    // An open vendored calendar-plus-time panel in dark mode is its own axe target: a
    // mid-transition scan and an unnamed dialog can each pass on a real defect.
    $page = withoutMotion(visit('/oriel-form')->inDarkMode());

    $page->click('button:has-text("Choose a follow-up slot")')
        ->assertVisible('[data-slot="calendar"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    // A picked value renders through the declared format rather than the locale default: "Fri 14
    // Aug 2026, 00:00" shape, not "Aug 14, 2026".
    $page->click('[data-slot="calendar-cell-trigger"][data-value="'.date('Y-m-d').'"]');

    $label = $page->script('document.querySelector(\'[data-slot="popover-trigger"][aria-label="Follow-up slot"]\').textContent.trim()');

    expect($label)->toMatch('/^[A-Z][a-z]{2} \d{1,2} [A-Z][a-z]{2} \d{4}, \d{2}:\d{2}$/');
});

it('renders the form in dark mode on the initial state', function () {
    $page = visit('/oriel-form')->inDarkMode();

    $page->assertSee('Contact us')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders an action-bearing toast in dark mode', function () {
    // The toast surface and its in-toast action are their own dark-mode target:
    // the action inherits the toast's foreground, which differs per mode.
    $page = withoutMotion(visit('/oriel-actions')->inDarkMode());

    $page->click('Notify with actions')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertVisible('[data-sonner-toast] [data-description] button >> nth=0')
        ->assertSee('Project archived')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
