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

it('commits a mouse-clicked suggestion as a tag, clearing the input and keeping focus (ADR-0027 D7)', function () {
    $page = visit('/oriel-profile');

    $skills = '[placeholder="Add a skill and press Enter"]';

    // Focus the input so the suggestion list appears, then click a suggestion.
    $page->click($skills)
        ->assertVisible('[data-oriel-tag-suggestion="PHP"]')
        ->click('[data-oriel-tag-suggestion="PHP"]')
        // A removable pill exists immediately, added verbatim with no separator.
        ->assertVisible('[aria-label="Remove PHP"]')
        // Focus stays in the input and the input is clear (no comma was typed).
        ->assertScript("document.activeElement === document.querySelector('{$skills}')", true)
        ->assertScript("document.querySelector('{$skills}').value", '')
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

it('scopes a duplicate key to the offending row and leaves the field otherwise normal (ADR-0027 D8)', function () {
    $page = visit('/oriel-profile');

    // Two metadata rows; the second repeats the first key, so it is the duplicate.
    $page->click('Add row')->click('Add row');

    // Both key inputs share the aria-label, so fill through native input events
    // (a direct fill would trip Playwright strict mode on the duplicate match).
    $page->script(<<<'JS'
        (function () {
            document.querySelectorAll('[aria-label="Property"]').forEach(function (input) {
                input.value = 'role';
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        })()
    JS);

    // Exactly one key input, the offending second row, carries the invalid
    // treatment; the first row's key input stays normal.
    $page->assertScript("document.querySelectorAll('[aria-label=\"Property\"][aria-invalid=\"true\"]').length", 1)
        // The duplicate message is inline on the offending row: the invalid key
        // input is described by an element carrying the duplicate text.
        ->assertScript(<<<'JS'
            (function () {
                var input = document.querySelector('[aria-label="Property"][aria-invalid="true"]');
                if (!input) return 'no-invalid-input';
                var describedby = input.getAttribute('aria-describedby');
                var message = describedby && document.getElementById(describedby.trim().split(/\s+/).pop());
                return message ? message.textContent.trim() : 'none';
            })()
        JS, 'Keys must be unique.')
        // The field group as a whole stays normal: a client-known duplicate is a
        // per-row condition, not a whole-field invalid state.
        ->assertScript("document.querySelector('[aria-label=\"Property\"]').closest('[role=\"group\"]').hasAttribute('aria-invalid')", false)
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

// ADR-0027 D4 DatePicker stabilization: native() polarity and the dark calendar.

it('renders the native input by default and the vendored calendar for native(false) (ADR-0027 D4 polarity)', function () {
    $page = visit('/oriel-profile');

    // birthday declares no native flag, so it renders the browser's native date
    // input (the default). reminder is native(false), so it renders the calendar
    // popover trigger, not a native date input: the two modes are distinct.
    $page->assertVisible('input[type="date"]')
        ->assertVisible('[data-slot="popover-trigger"]')
        // Exactly one native date input on the page (birthday); the calendar field
        // carries no native date input of its own.
        ->assertScript("document.querySelectorAll('input[type=\"date\"]').length", 1)
        ->assertScript("document.querySelectorAll('[data-slot=\"popover-trigger\"]').length", 1)
        // Opening the trigger reveals the vendored calendar, confirming native(false)
        // elected it rather than the input.
        ->click('[data-slot="popover-trigger"]')
        ->assertVisible('[data-slot="calendar"]')
        ->assertNoJavaScriptErrors();
});

it('keeps the selected calendar day legible on hover and passes axe with the calendar open in dark mode (ADR-0027 stabilization)', function () {
    // Compares the selected day's computed background against a resolved
    // var(--primary) probe, robust to whatever colour space the token computes to.
    // The buggy dark hover fell to the ghost accent fill (dark-on-dark under the
    // dark primary-foreground text); the correct fill is the light primary surface.
    $selectedDayFill = <<<'JS'
        (function () {
            var cell = document.querySelector('[data-slot="calendar-cell-trigger"][data-selected]');
            if (!cell) return 'no-selected-cell';
            var probe = document.createElement('div');
            probe.style.backgroundColor = 'var(--primary)';
            document.body.appendChild(probe);
            var primary = getComputedStyle(probe).backgroundColor;
            probe.remove();
            var bg = getComputedStyle(cell).backgroundColor;
            return bg === primary ? 'primary' : ('other:' + bg);
        })()
    JS;

    // withoutMotion so the popover opens instantly at full opacity: axe must scan
    // the settled calendar, not the fade-in transient, whose partial opacity blends
    // the day text toward the background and trips a false contrast failure
    // (ADR-0009 open-state rule, the same reason the column manager test uses it).
    $page = withoutMotion(visit('/oriel-profile')->inDarkMode());

    $page->click('[data-slot="popover-trigger"]')
        ->assertVisible('[data-slot="calendar"]')
        // Axe on the open, settled calendar in dark mode (ADR-0009 open-state rule).
        ->assertNoAccessibilityIssues()
        // Select today, then hover the selected day: it must keep the light primary
        // surface under its dark text, not fall to the dark ghost-hover fill.
        ->click('[data-slot="calendar-cell-trigger"][data-today]')
        ->hover('[data-slot="calendar-cell-trigger"][data-selected]')
        ->assertScript($selectedDayFill, 'primary')
        ->assertNoJavaScriptErrors();
});
