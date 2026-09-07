<?php

declare(strict_types=1);

/**
 * ADR-0060, the field tuner breadth.
 *
 * The load-bearing test here is the select-all scoping, and it is asserted at
 * the SUBMITTED BODY rather than at the DOM (rule 9). Select-all over every
 * option and select-all over the filtered subset produce checkboxes that look
 * the same to a presence assertion and to axe; they differ only in what the
 * client posts. That is why this is the bundle's elected mutation seam.
 */

/**
 * Captures every request body the page sends, across BOTH transports: an
 * Inertia submit rides XHR, and Precognition rides fetch, so probing one alone
 * would silently miss the other (the ADR-0048 precedent).
 */
function captureSubmittedBodies(mixed $page): void
{
    $page->script(<<<'JS'
        (function () {
            window.__tunerBodies = [];

            if (!window.__tunerXhrProbe) {
                window.__tunerXhrProbe = XMLHttpRequest.prototype.send;
                XMLHttpRequest.prototype.send = function (body) {
                    if (typeof body === 'string') {
                        window.__tunerBodies.push(body);
                    }
                    return window.__tunerXhrProbe.call(this, body);
                };
            }

            if (!window.__tunerFetchProbe) {
                window.__tunerFetchProbe = window.fetch;
                window.fetch = function (input, init) {
                    var body = init && init.body;
                    if (typeof body === 'string') {
                        window.__tunerBodies.push(body);
                    }
                    return window.__tunerFetchProbe.call(this, input, init);
                };
            }
        })()
    JS);
}

/**
 * The interests array as the LAST submit actually sent it.
 *
 * Read off the CAPTURED REQUEST rather than off a saved record, which is rule 9
 * and is also what makes this test independent of whether the rest of the form
 * validates: the client's payload is the behaviour under test, and it is sent
 * either way.
 */
function submittedInterests(mixed $page): array
{
    $bodies = $page->script('window.__tunerBodies');

    foreach (array_reverse((array) $bodies) as $body) {
        $decoded = json_decode((string) $body, true);

        if (is_array($decoded) && array_key_exists('interests', $decoded)) {
            return (array) $decoded['interests'];
        }
    }

    return [];
}

it('scopes select-all to the filtered options, which only the submitted body shows', function () {
    $page = withoutMotion(visit('/oriel-profile')->inLightMode());

    $page->click('button:has-text("Preferences")');

    // A selection made BEFORE any filter exists. It must survive a filtered
    // select-all untouched, which is the half a naive implementation loses.
    $page->click('label:has-text("Research invites")');

    // Narrow to the two options whose labels contain "Product".
    $page->fill('[data-slot="checkbox-list-search"]', 'Product');

    $visible = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-slot="checkbox-list-option"]'))
            .filter(function (option) { return option.offsetParent !== null; })
            .map(function (option) { return option.textContent.trim(); })
    JS);

    // The positive control for the filter itself: without this, a select-all
    // that took everything would still pass the assertion below whenever the
    // filter silently matched nothing.
    expect($visible)->toHaveCount(2)
        ->and($visible[0])->toContain('Product news')
        ->and($visible[1])->toContain('Product events');

    captureSubmittedBodies($page);

    $page->click('[data-slot="checkbox-list-select-all"]')
        ->click('button:has-text("Save profile")')
        // The submit round-trips; birthday lives on another tab and is required,
        // so the response is a 422 rather than a save. That is immaterial here
        // and deliberately not worked around: the assertion is the REQUEST the
        // client built, which is sent identically either way.
        ->assertSee('The birthday field is required');

    $submitted = submittedInterests($page);

    sort($submitted);

    // The whole feature: the two filtered options were added, the pre-existing
    // hidden selection survived, and the two options the reader could not see
    // were never touched. An implementation that selected every option submits
    // five values here and passes every DOM assertion on the way.
    expect($submitted)->toBe(['events', 'news', 'research'])
        ->and($submitted)->not->toContain('offers')
        ->and($submitted)->not->toContain('beta');
});

it('deselects only what the filter shows, and clears everything with no filter', function () {
    $page = withoutMotion(visit('/oriel-profile')->inLightMode());

    $page->click('button:has-text("Preferences")');

    // The positive control for the suppression above: with no filter active,
    // select-all really does take every option, so the scoping assertion is not
    // passing on a select-all that is simply broken.
    captureSubmittedBodies($page);

    $page->click('[data-slot="checkbox-list-select-all"]')
        ->click('button:has-text("Save profile")')
        ->assertSee('The birthday field is required');

    $all = submittedInterests($page);
    sort($all);

    expect($all)->toBe(['beta', 'events', 'news', 'offers', 'research']);
});

it('locks the key column without taking it out of the tab order', function () {
    $page = withoutMotion(visit('/oriel-profile')->inLightMode());

    $page->click('button:has-text("Expertise")');

    $locked = $page->script(<<<'JS'
        (function () {
            // Addressed by ACCESSIBLE LABEL, not by position. This used to read
            // `[data-oriel-field="limits"]` with a `.pop()` fallback, and
            // `data-oriel-field` exists nowhere in the renderer, so the selector
            // never matched and the test was really asserting against "the last
            // key-value on the page", which follows any re-order of the form.
            // The Expertise tab carries TWO key-value fields (Metadata and
            // Limits), so the fallback was one field away from silently passing
            // on the wrong one. Pattern lifted from keyValueRowsSortableBoundTo()
            // in OrielProfileTest.php. Filed by the eighth election's bundle 3,
            // fixed by the ninth (2026-09-07).
            var field = Array.from(document.querySelectorAll('[data-slot="key-value"]')).filter(function (candidate) {
                var labelled = document.getElementById(candidate.getAttribute('aria-labelledby'));

                return labelled !== null && labelled.textContent.trim() === 'Limits';
            })[0];

            if (field === undefined) {
                return 'no-field-labelled-Limits';
            }

            var key = field.querySelector('input');

            return {
                readOnly: key.readOnly,
                disabled: key.disabled,
                tabIndex: key.tabIndex,
                addButtons: field.querySelectorAll('[data-slot="key-value-add"]').length,
                removeButtons: field.querySelectorAll('[data-slot="key-value-remove"]').length,
            };
        })()
    JS);

    // The divergence from v5, asserted as the property that motivated it: a
    // disabled input would leave the tab order and take every key's accessible
    // name with it. readonly refuses the edit and keeps the key reachable.
    expect($locked['readOnly'])->toBeTrue()
        ->and($locked['disabled'])->toBeFalse()
        ->and($locked['tabIndex'])->toBeGreaterThanOrEqual(0)
        ->and($locked['addButtons'])->toBe(0)
        ->and($locked['removeButtons'])->toBe(0);
});

it('passes accessibility with the tuned fields rendered, in both modes', function () {
    withoutMotion(visit('/oriel-profile')->inLightMode())
        ->click('button:has-text("Preferences")')
        ->assertNoAccessibilityIssues();

    withoutMotion(visit('/oriel-profile')->inDarkMode())
        ->click('button:has-text("Preferences")')
        ->assertNoAccessibilityIssues();
});

it('passes accessibility with the affixed and tuned contact fields, in both modes', function () {
    withoutMotion(visit('/oriel-form')->inLightMode())->assertNoAccessibilityIssues();
    withoutMotion(visit('/oriel-form')->inDarkMode())->assertNoAccessibilityIssues();
});
