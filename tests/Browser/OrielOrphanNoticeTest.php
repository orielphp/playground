<?php

declare(strict_types=1);

/**
 * ADR-0074: the notice for an error the renderer can place on no field.
 *
 * WHY THIS FILE EXISTS AT THE BROWSER LAYER AT ALL, given that ADR-0073 D8 is
 * the record that a DOM cannot detect this class of defect. That finding was
 * about the ABSENCE: a message drawn nowhere looks, in the DOM, exactly like a
 * 422 onto the visible fields alone, which is why the keys are asserted at the
 * raw response in `tests/Feature/OrielOrphanNoticeTest.php`. What a DOM can now
 * detect is the PRESENCE of the notice, which is the whole point of building it:
 * the state that was invisible has been given something visible.
 *
 * Every suppression assertion carries its positive control in the same file, on
 * the other branch of the same form. The rule is identical on both branches; the
 * only difference is whether the field it names is on screen.
 *
 * Rule 6 note: the submit rides the web group, so CSRF is in its path and both
 * Pest layers sit inside Laravel's testing exemption. What is proven live rather
 * than here is recorded in the session report: the notice was observed on
 * http://oriel-playground.test/oriel-reactive with role=alert and the server's
 * own message, and exactly one notice appeared on a page holding three forms.
 */
const NOTICE_SELECTOR = '[data-slot="oriel-form-orphan-errors"]';

function chooseFiler(string $label, bool $light = true)
{
    $visit = visit('/oriel-reactive');
    $page = withoutMotion($light ? $visit->inLightMode() : $visit->inDarkMode());

    $page->click('[data-oriel-select="filer"]')
        ->click('[role="option"] >> text="'.$label.'"');

    return $page;
}

// ---------------------------------------------------------------------------
// The notice, and the branch that must NOT produce one.
// ---------------------------------------------------------------------------

it('draws the notice when the refused key has no field on the page', function () {
    $page = chooseFiler('Individual');

    // Nothing before a submit says so.
    $page->assertMissing(NOTICE_SELECTOR);

    $page->click('button >> text="Save filing"');

    $page->assertPresent(NOTICE_SELECTOR)
        ->assertSee('not shown beside any field on this page')
        // The SERVER'S own words. The notice invents no label, because the field
        // it would name is the one thing this state guarantees is off screen.
        ->assertSee('The tax reference field is required.');
});

it('leaves the same rule to its own field on the branch that shows it', function () {
    // THE POSITIVE CONTROL. `tax_reference` is required on both branches by the
    // same request; here the schema renders it, so the message belongs beside the
    // field and the notice must stay away.
    $page = chooseFiler('Company');

    $page->assertSee('Tax reference');

    $page->click('button >> text="Save filing"');

    $page->assertSee('The tax reference field is required.')
        ->assertMissing(NOTICE_SELECTOR);
});

it('does not draw a notice on a form the reader never submitted', function () {
    // Inertia's error bag is the PAGE's, so every form on this page reads the
    // key the filing form's failure put there, and every one of them lacks a
    // field for it. Only the form that submitted may speak.
    $page = chooseFiler('Individual');

    $page->click('button >> text="Save filing"');

    $page->assertPresent(NOTICE_SELECTOR);

    // Three forms on the page (billing account, saved order, filing), one notice.
    expect($page->script('document.querySelectorAll('.json_encode(NOTICE_SELECTOR).').length'))
        ->toBe(1)
        ->and($page->script('document.querySelectorAll("form").length'))
        ->toBeGreaterThan(1);
});

it('announces the notice, so a reader who cannot see it is still told', function () {
    $page = chooseFiler('Individual');

    $page->click('button >> text="Save filing"');

    expect($page->script('document.querySelector('.json_encode(NOTICE_SELECTOR).').getAttribute("role")'))
        ->toBe('alert');
});

// ---------------------------------------------------------------------------
// Accessibility, on the settled state, in both modes (ADR-0009 amendment).
// ---------------------------------------------------------------------------

it('is accessible with the notice showing in light mode', function () {
    $page = chooseFiler('Individual');

    $page->click('button >> text="Save filing"');
    $page->assertPresent(NOTICE_SELECTOR);

    $page->assertNoAccessibilityIssues();
});

it('is accessible with the notice showing in dark mode', function () {
    $page = chooseFiler('Individual', light: false);

    $page->click('button >> text="Save filing"');
    $page->assertPresent(NOTICE_SELECTOR);

    $page->assertNoAccessibilityIssues();
});
