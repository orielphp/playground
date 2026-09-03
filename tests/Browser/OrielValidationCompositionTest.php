<?php

declare(strict_types=1);

/**
 * ADR-0073 at the layer a reader actually stands in.
 *
 * The feature layer already proves which KEYS a composed FormRequest refuses
 * (tests/Feature/OrielValidationCompositionTest.php). What only a browser can say
 * is where those refusals are DRAWN, and that is the whole reason the rules are
 * scoped: the forms contract is that "a form may never hide a validation
 * failure", so a `required` that fired on a field with nothing on screen would be
 * a message no reader could act on.
 *
 * The two halves are asserted together and neither is enough alone. Row zero
 * charges by the hour and carries the message; row one charges a fixed price and
 * has no Hours field AT ALL, so it can carry neither the field nor a message
 * about it — which is the positive-control pairing the project doctrine asks for,
 * since "no message on row one" would pass just as happily on rules that never
 * ran anywhere.
 */

/** Every row of the `lines` repeater: its labels verbatim, its inputs, its own messages. */
const COMPOSITION_ROWS_JS = <<<'JS'
    JSON.stringify(
        Array.from(document.querySelectorAll('[data-oriel-repeater="lines"] [data-slot="oriel-repeater-item"]')).map(function (row) {
            return {
                labels: Array.from(row.querySelectorAll('label')).map(function (label) {
                    return label.textContent.trim();
                }),
                errors: Array.from(row.querySelectorAll('[data-slot="field-error"]')).map(function (error) {
                    return error.textContent.trim();
                }),
                hoursInputs: row.querySelectorAll('[placeholder="8"]').length,
            };
        })
    )
JS;

/**
 * The page staged for the submit under test: the company branch chosen, two lines,
 * the first charged by the hour with its Hours box left empty, the second at a
 * fixed price, and Company name never filled in.
 *
 * Each choice waits on the REVEALED FIELD rather than on the select's own
 * displayed text, which is satisfied the instant the option is picked and returns
 * before the reactive round trip has been applied (the flake this file's sibling
 * records).
 */
function compositionStagedPage(bool $light = true): object
{
    $visit = visit('/oriel-reactive');
    $page = withoutMotion($light ? $visit->inLightMode() : $visit->inDarkMode());

    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Company"')
        ->assertSee('Company name');

    $page->click('Add a line')
        ->assertScript("document.querySelectorAll('[data-oriel-repeater=\"lines\"] [data-slot=\"oriel-repeater-item\"]').length", 2);

    $page->click('[data-oriel-select="lines.0.kind"]')
        ->click('[role="option"] >> text="Hours"')
        ->assertVisible('[data-oriel-repeater="lines"] [placeholder="8"]');

    $page->click('[data-oriel-select="lines.1.kind"]')
        ->click('[role="option"] >> text="Fixed price"');

    return $page;
}

it('draws the row message under the row that shows the field, and leaves its sibling bare', function () {
    $page = compositionStagedPage();

    // Before the submit: row zero has the field, row one does not. The positive
    // control for the reveal, and the state the messages below are placed onto.
    $before = json_decode((string) $page->script(COMPOSITION_ROWS_JS), true);

    expect($before[0]['hoursInputs'])->toBe(1)
        ->and($before[1]['hoursInputs'])->toBe(0);

    $page->click('form >> text="Save account"')
        ->assertSee('The hours field is required.');

    $rows = json_decode((string) $page->script(COMPOSITION_ROWS_JS), true);

    // THE OBSERVED PROPERTY. Row zero carries the message; row one carries no
    // message and no Hours field to draw one on, so the rule was never even
    // registered for it.
    expect($rows[0]['errors'])->toContain('The hours field is required.')
        ->and($rows[1]['errors'])->toBe([])
        ->and($rows[1]['hoursInputs'])->toBe(0)
        ->and($rows[1]['labels'])->not->toContain('Hours *');

    $page->assertNoJavaScriptErrors();
});

it('marks the row field required with the asterisk its rule comes from', function () {
    // ADR-0073 makes one declaration do both jobs, so the asterisk and the rule
    // cannot disagree: the marker below and the message above have one source.
    $page = compositionStagedPage();

    $rows = json_decode((string) $page->script(COMPOSITION_ROWS_JS), true);

    expect($rows[0]['labels'])->toContain('Hours *')
        // The control: the row's other fields declare no required(), so the
        // marker is this field's rather than the row's chrome.
        ->and($rows[0]['labels'])->toContain('Description')
        ->and($rows[0]['labels'])->toContain('Rate');
});

it('draws the branch message on the branch field the reader can see', function () {
    $page = compositionStagedPage();

    $page->click('form >> text="Save account"')
        ->assertSee('The company name field is required.')
        // The other branch is not on the page, so no verdict about it can be
        // drawn: the same submit that blames the visible branch says nothing
        // about the hidden one.
        ->assertDontSee('The full name field is required.')
        ->assertNoJavaScriptErrors();

    // And the field the message belongs to carries the invalid marker, which is
    // the part a message alone does not prove.
    expect($page->script(<<<'JS'
        (function () {
            var label = [...document.querySelectorAll('label')].find((el) => el.textContent.trim().startsWith('Company name'));
            var input = label && document.getElementById(label.getAttribute('for'));

            return input ? String(input.getAttribute('aria-invalid')) : 'no-input';
        })()
    JS))->toBe('true');
});

it('is accessible on the settled 422 in light mode', function () {
    $page = compositionStagedPage();

    $page->click('form >> text="Save account"')
        ->assertSee('The hours field is required.')
        ->assertNoAccessibilityIssues();
});

it('is accessible on the settled 422 in dark mode', function () {
    // The failed state is its own axe target in both modes: the error text is the
    // one place the destructive token is painted on the form's own ground, and a
    // light-only scan never sees it.
    $page = compositionStagedPage(light: false);

    $page->click('form >> text="Save account"')
        ->assertSee('The hours field is required.')
        ->assertNoAccessibilityIssues();
});

it('keeps the page as the browser location across a live round trip, so a refused submit has somewhere to return to', function () {
    // ADR-0048 amendment (2026-09-03): the reactive visit used to make the
    // POST-only `_oriel/reactive` endpoint the location, and every later request
    // carried it as Referer, so a FAILED submit GET-followed a POST-only route and
    // rendered a 405 where the messages belonged. Rule 9: the LOCATION is what the
    // client does, so it is what is asserted, after the round trip has applied.
    $page = withoutMotion(visit('/oriel-reactive'));

    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Company"')
        ->assertSee('Company name')
        ->assertScript('window.location.pathname', '/oriel-reactive');
});
