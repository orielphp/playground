<?php

declare(strict_types=1);

// ADR-0009 layer 4. Covers the form's initial render, inline validation, the
// live email field, the portalled select (mouse and keyboard), the toggle, and
// the valid submit path whose success toast is the toaster regression net.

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

it('shows four inline errors including the select on an empty submit', function () {
    $page = visit('/oriel-form');

    // Every required field flips to aria-invalid and shows its inline error;
    // the select (topic) is included via its combobox trigger.
    $page->submit()
        ->assertPresent('[data-slot="field-error"]')
        ->assertAttribute('[placeholder="Ada Lovelace"]', 'aria-invalid', 'true')
        ->assertAttribute('[placeholder="ada@example.com"]', 'aria-invalid', 'true')
        ->assertAttribute('[data-slot="select-trigger"]', 'aria-invalid', 'true')
        ->assertAttribute('[placeholder="How can we help?"]', 'aria-invalid', 'true')
        ->assertSee('The name field is required.')
        ->assertDontSee('Message sent')
        ->assertNoJavaScriptErrors();
});

it('validates the live email field on blur without submitting', function () {
    $page = visit('/oriel-form');

    $page->fill('[placeholder="ada@example.com"]', 'not-an-email')
        ->click('[placeholder="Ada Lovelace"]') // blur the email field
        ->assertVisible('[data-slot="field-error"]')
        ->assertAttribute('[placeholder="ada@example.com"]', 'aria-invalid', 'true')
        // an untouched field carries no aria-invalid attribute at all
        ->assertAttributeMissing('[placeholder="How can we help?"]', 'aria-invalid')
        ->assertDontSee('Message sent');

    // correcting the value clears the email error
    $page->fill('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('[placeholder="Ada Lovelace"]')
        ->assertAttributeMissing('[placeholder="ada@example.com"]', 'aria-invalid')
        ->assertNoJavaScriptErrors();
});

it('selects a topic with the mouse from the portalled listbox', function () {
    $page = visit('/oriel-form');

    $page->click('[data-slot="select-trigger"]')
        ->assertVisible('[role="listbox"]')
        ->click('Sales')
        ->assertSeeIn('[data-slot="select-trigger"]', 'Sales')
        ->assertNoJavaScriptErrors();
});

it('selects a topic with the keyboard from the portalled listbox', function () {
    $page = visit('/oriel-form');

    // reka-ui select supports typeahead: with the trigger focused, typing the
    // start of an option label selects it without a pointer.
    $page->keys('[data-slot="select-trigger"]', ['s'])
        ->assertSeeIn('[data-slot="select-trigger"]', 'Sales')
        ->assertNoJavaScriptErrors();
})->skip('reka-ui portalled listbox: keyboard selection (ArrowDown/Enter and typeahead) does not route through the plugin\'s element-scoped key presses in this Pest browser version. The mouse path covers portal selection; keyboard is verified in the agent-browser visual review. Descoped per the session descope policy.');

it('flips the subscribe toggle and applies the reka-nova checked styling', function () {
    $page = visit('/oriel-form');

    $page->assertAttribute('[data-slot="switch"]', 'data-state', 'unchecked')
        ->click('[data-slot="switch"]')
        ->assertAttribute('[data-slot="switch"]', 'data-state', 'checked')
        ->assertNoJavaScriptErrors();

    // The checked track background comes from the reka-nova data-checked:bg-primary
    // variant, which the host has only because @oriel/vue3/oriel.css supplies it
    // (ADR-0010 D2). Removing that single import leaves the variant uncompiled and
    // the track transparent, so this computed-style check pins the import contract
    // where the data-state assertion above (driven by reka-ui JS) cannot.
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

it('renders the form in dark mode on the initial state', function () {
    $page = visit('/oriel-form')->inDarkMode();

    $page->assertSee('Contact us')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ---- ADR-0035 Part B: the async options fetch stops swallowing a failure ----

it('says the session expired when an options fetch comes back 401', function () {
    // The realistic non-visit failure on this surface: an options endpoint behind
    // an expired session used to look exactly like "no matches", so the reader
    // kept typing at a list that could never answer.
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->click('[data-oriel-select="expired_options"] input')
        ->fill('[data-oriel-select="expired_options"] input', 'any')
        ->assertVisible('[data-sonner-toast][data-type="error"]')
        ->assertSee('Your session has expired')
        // Not wedged: the combobox is still open and still usable.
        ->assertVisible('[data-oriel-select="expired_options"] input')
        ->assertNoJavaScriptErrors();
});

it('says to wait when an options fetch comes back 429, and stops asking', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->click('[data-oriel-select="throttled_options"] input')
        ->fill('[data-oriel-select="throttled_options"] input', 'any')
        ->assertVisible('[data-sonner-toast][data-type="error"]')
        ->assertSee('Too many requests')
        ->assertNoJavaScriptErrors();

    // The cool-off is what keeps a per-keystroke endpoint from holding its own
    // rate-limit window shut: further typing raises no second request, so no
    // second toast arrives either.
    $page->fill('[data-oriel-select="throttled_options"] input', 'anything else');

    expect($page->script('document.querySelectorAll("[data-sonner-toast]").length'))->toBe(1);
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
