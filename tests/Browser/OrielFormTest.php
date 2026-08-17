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
    // RE-JUSTIFIED 2026-08-17 by the depth-coverage sweep's skips half, with the
    // body rewritten and the attempt recorded because it nearly went the other way.
    // Wrapped in withoutMotion (the fix that DID unskip the portalled-MENU sibling)
    // and switched from typeahead to ArrowDown/Enter, this test passed — on
    // `assertNoJavaScriptErrors()` alone, which passes just as happily on a key
    // press that never lands. Adding the assertion that names the RESULT turned it
    // red again: the selection genuinely does not route for a reka listbox, by
    // either keyboard path. The skip's cause holds; the previous body could not
    // have told us either way, which is the part worth keeping.
    $page = withoutMotion(visit('/oriel-form'));

    $page->keys('[data-slot="select-trigger"]', ['Enter'])
        ->keys('[data-slot="select-content"]', ['ArrowDown'])
        ->keys('[data-slot="select-content"]', ['Enter'])
        // The RESULT, not merely the absence of a thrown error: the previous body
        // asserted only assertNoJavaScriptErrors(), which passes just as happily on
        // a key press that never lands.
        ->assertSeeIn('[data-slot="select-trigger"]', 'Sales')
        ->assertNoJavaScriptErrors();
})->skip('reka-ui portalled listbox: keyboard selection does not route through the Pest browser plugin\'s key presses. RE-VERIFIED 2026-08-17 at pest-plugin-browser 4.3.1 / playwright 1.61.1 / reka-ui 2.10.1, by BOTH paths (typeahead and ArrowDown/Enter) and under withoutMotion, which is what unskipped the portalled-menu sibling. The body now asserts the selected value rather than only the absence of a JS error, so a future re-attempt measures the thing instead of passing vacuously. The mouse path covers portal selection; keyboard is verified in the agent-browser visual review.');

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

/*
 * ADR-0066, rule 9. The storage format is something the CLIENT produces: the
 * server hands over a schema and never sees the submit, so the only place the
 * contract is observable is the request body the browser sends. Asserting the DOM
 * would prove nothing — a native control displays the same picked instant whatever
 * string the field then stores.
 *
 * It matters that this reads the RAW body rather than a saved record. The contact
 * route validates and persists nothing, but the general trap is real and is why
 * D4 put the mutation here: a tolerant rule or an Eloquent cast downstream will
 * happily absorb a wrongly-separated string, so an assertion taken after either
 * one passes on the defect. This runs before any of that.
 */
/*
 * Prefixed, like every other probe in this suite. Test files share ONE global
 * constant namespace across a Pest run, so a generic `RECORD_BODIES_JS` collides
 * with OrielCreateOptionTest's own — and the first definition wins, which means
 * this test silently installs the OTHER file's probe, writing a window variable
 * this file never reads. It passes in isolation and reads null in the suite,
 * which is the vacuous-pass shape rather than a visible failure.
 */
const STORAGE_RECORD_BODIES_JS = <<<'JS'
    window.__storageBodies = [];

    // Both transports. Inertia's submit rides XHR while Precognition rides fetch,
    // and a probe on one alone would silently observe nothing on the other.
    if (!window.__storageSendProbe) {
        window.__storageSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__storageBodies.push(body);
            }
            return window.__storageSendProbe.call(this, body);
        };
    }

    if (!window.__storageFetchProbe) {
        window.__storageFetchProbe = window.fetch;
        window.fetch = function (input, init) {
            if (init && typeof init.body === 'string') {
                window.__storageBodies.push(init.body);
            }
            return window.__storageFetchProbe.call(this, input, init);
        };
    }
JS;

/** The last submitted value for a key, read off the captured request bodies. */
function submittedStorageValue(mixed $page, string $key): mixed
{
    $bodies = $page->script('window.__storageBodies');

    foreach (array_reverse((array) $bodies) as $body) {
        $decoded = json_decode((string) $body, true);

        if (is_array($decoded) && array_key_exists($key, $decoded)) {
            return $decoded[$key];
        }
    }

    return null;
}

it('submits each picker in the format its own field declares', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->script(STORAGE_RECORD_BODIES_JS);

    // The three temporal fields, each filled through the control a reader uses.
    // call_at is a native datetime-local with its seconds spinner hidden, so the
    // browser hands back a T-separated value one component short; reminder_at is a
    // native time input doing the same on its own axis.
    $page->fill('[placeholder="Ada Lovelace"]', 'Ada Lovelace')
        ->fill('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('[data-slot="select-trigger"]')
        ->click('Sales')
        ->fill('[placeholder="How can we help?"]', 'Hello there, this is a test message.')
        ->fill('input[type="datetime-local"]', '2026-08-14T09:30')
        ->fill('input[type="time"]', '09:30');

    // The vendored date-time panel: a calendar day plus the hour/minute inputs,
    // which is the path that composes the string rather than normalising one.
    // Today's cell is the one day guaranteed present in the month the calendar
    // opens on, so targeting it keeps the test stable as the date moves.
    $today = date('Y-m-d');

    $page->click('button:has-text("Choose a follow-up slot")')
        ->click('[data-slot="calendar-cell-trigger"][data-value="'.$today.'"]');

    $page->submit()->assertSee('Message sent');

    // seconds(false): no seconds invented, and the separator rewritten from the
    // T the control reported back to the space the field declares.
    expect(submittedStorageValue($page, 'call_at'))->toBe('2026-08-14 09:30');

    // seconds(false) on the time-only field, the same rule on its own axis.
    expect(submittedStorageValue($page, 'reminder_at'))->toBe('09:30');

    // format('Y-m-d\TH:i:s'): the T separator and full precision, from the
    // vendored control, on the same page as the space-separated field above.
    // Two contracts, two strings, one submit.
    expect(submittedStorageValue($page, 'follow_up_at'))->toBe($today.'T00:00:00');

    $page->assertNoJavaScriptErrors();
});

it('renders the vendored date-time panel and its declared display format accessibly', function () {
    // The trigger's displayFormat was read by nothing before ADR-0066 D2, so this
    // surface never existed to scan: an OPEN vendored calendar-plus-time panel in
    // dark mode is its own axe target (the ADR-0027 datepicker-axe history, where a
    // mid-transition scan and an unnamed dialog each passed on a real defect).
    $page = withoutMotion(visit('/oriel-form')->inDarkMode());

    $page->click('button:has-text("Choose a follow-up slot")')
        ->assertVisible('[data-slot="calendar"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    // A picked value now renders through the declared format rather than the
    // locale default: "Fri 14 Aug 2026, 00:00" shape, not "Aug 14, 2026".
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
