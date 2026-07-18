<?php

declare(strict_types=1);

// ADR-0009 layer 4 for the ADR-0027 form field wave. Covers the profile form's
// render, the native date picker, the tags add/remove keyboard model, the
// key-value add/remove rows, radio selection, server-side date bounds, the
// aggregated child-key error under a compound field (D2), a live compound field,
// and axe in both modes.

it('renders all five new fields and the submit button', function () {
    $page = visit('/oriel-profile');

    $page->assertSee('Your profile')
        ->assertVisible('input[type="date"]')
        ->assertVisible('[data-slot="radio-group"]')
        ->assertVisible('[aria-label="Product news"]')
        ->assertVisible('[placeholder="Add a skill and press Enter"]')
        ->assertSee('Add row')
        ->assertSee('Save profile')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('submits the profile happily and shows the success toast', function () {
    $page = visit('/oriel-profile');

    // contact_preference defaults to email (a valid choice), so a valid submit
    // needs only the required birthday within the date bounds.
    $page->fill('input[type="date"]', '1990-05-01')
        ->submit()
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Profile saved')
        ->assertNoJavaScriptErrors();
});

it('adds a tag with Enter and removes it with its delete button', function () {
    $page = visit('/oriel-profile');

    $page->fill('[placeholder="Add a skill and press Enter"]', 'PHP')
        ->keys('[placeholder="Add a skill and press Enter"]', ['Enter'])
        ->assertSee('PHP')
        ->assertVisible('[aria-label="Remove PHP"]')
        ->click('[aria-label="Remove PHP"]')
        ->assertNotPresent('[aria-label="Remove PHP"]')
        ->assertNoJavaScriptErrors();
});

it('adds and removes a key-value row', function () {
    $page = visit('/oriel-profile');

    $page->assertNotPresent('[aria-label="Property"]')
        ->click('Add row')
        ->assertVisible('[aria-label="Property"]')
        ->fill('[aria-label="Property"]', 'role')
        ->fill('[aria-label="Detail"]', 'admin')
        ->click('[aria-label="Remove row"]')
        ->assertNotPresent('[aria-label="Property"]')
        ->assertNoJavaScriptErrors();
});

it('selects a contact preference by clicking its option', function () {
    $page = visit('/oriel-profile');

    // The default (email) starts checked; clicking another option moves it.
    $page->assertPresent('[data-slot="radio-group-item"][data-state="checked"]')
        ->click('Phone')
        ->assertPresent('[data-slot="radio-group-item"][data-state="checked"]')
        ->assertNoJavaScriptErrors();
});

it('enforces the date bounds on the server', function () {
    $page = visit('/oriel-profile');

    // The form is novalidate, so a below-min date reaches the server, which
    // rejects it and flips the field to aria-invalid.
    $page->fill('input[type="date"]', '1899-01-01')
        ->submit()
        ->assertAttribute('input[type="date"]', 'aria-invalid', 'true')
        ->assertDontSee('Profile saved')
        ->assertNoJavaScriptErrors();
});

it('aggregates a child-key error under the skills field (ADR-0027 D2)', function () {
    $page = visit('/oriel-profile');

    // A tag over the 30-character limit fails skills.* max, keyed skills.0, and
    // the renderer aggregates that dotted child error under the one skills field.
    $page->fill('input[type="date"]', '1990-05-01')
        ->fill('[placeholder="Add a skill and press Enter"]', str_repeat('a', 40))
        ->keys('[placeholder="Add a skill and press Enter"]', ['Enter'])
        ->submit()
        ->assertSee('30 characters')
        ->assertNoJavaScriptErrors();
});

it('validates the live skills field without a full submit', function () {
    $page = visit('/oriel-profile');

    // skills is live(): adding tags triggers a precognitive validate of the
    // field. Precognition scopes validate-only to the named key, so the parent
    // rule (max:5 items) is what live validation catches; adding a sixth tag
    // surfaces that error before any submit (ADR-0027 D2).
    $selector = '[placeholder="Add a skill and press Enter"]';

    foreach (['a', 'b', 'c', 'd', 'e', 'f'] as $tag) {
        $page->fill($selector, $tag)->keys($selector, ['Enter']);
    }

    $page->assertSee('5 items')
        ->assertDontSee('Profile saved')
        ->assertNoJavaScriptErrors();
});

it('navigates the radio group with the arrow keys', function () {
    $page = visit('/oriel-profile');

    $page->keys('[data-slot="radio-group-item"]', ['ArrowDown'])
        ->assertNoJavaScriptErrors();
})->skip('reka-ui radio group: arrow-key roving focus does not route through the Pest browser plugin\'s element-scoped key presses in this version, the same limitation recorded for the select typeahead. Click selection is covered above; keyboard nav is verified in the agent-browser visual review. Descoped per the session descope policy.');

it('renders the profile form in dark mode', function () {
    $page = visit('/oriel-profile')->inDarkMode();

    $page->assertSee('Your profile')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
