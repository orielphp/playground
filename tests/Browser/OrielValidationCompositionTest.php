<?php

declare(strict_types=1);

/**
 * Validation composition at the layer a reader actually stands in.
 *
 * Which keys a composed FormRequest refuses, and that each message lands on the row showing its
 * field, are pinned lower (the playground feature test and the renderer's repeater suite). What
 * stays here is the required marker, the settled 422 under axe, and the browser location.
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
 * The page staged for the submit under test: the company branch chosen, two lines, the first
 * charged by the hour with its Hours box left empty, the second at a fixed price, and Company name
 * never filled in.
 *
 * Each choice waits on the revealed field rather than on the select's own displayed text, which is
 * satisfied the instant the option is picked and returns before the reactive round trip has been
 * applied.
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

it('marks the row field required with the asterisk its rule comes from', function () {
    // One declaration does both jobs, so the asterisk and the rule cannot disagree: the marker
    // below and the message above have one source.
    $page = compositionStagedPage();

    $rows = json_decode((string) $page->script(COMPOSITION_ROWS_JS), true);

    expect($rows[0]['labels'])->toContain('Hours *')
        // The control: the row's other fields declare no required(), so the
        // marker is this field's rather than the row's chrome.
        ->and($rows[0]['labels'])->toContain('Description')
        ->and($rows[0]['labels'])->toContain('Rate');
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
    // The reactive visit must not make the POST-only `_oriel/reactive` endpoint the location:
    // every later request would carry it as Referer, and a failed submit would GET-follow a
    // POST-only route and render a 405 where the messages belong. The location is what the client
    // does, so it is what is asserted, after the round trip has applied.
    $page = withoutMotion(visit('/oriel-reactive'));

    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Company"')
        ->assertSee('Company name')
        ->assertScript('window.location.pathname', '/oriel-reactive');
});
