<?php

declare(strict_types=1);

/**
 * The notice for an error the renderer can place on no field.
 *
 * A DOM cannot detect the absence of such a message: a message drawn nowhere looks, in the DOM,
 * exactly like a 422 onto the visible fields alone, which is why the keys are asserted at the raw
 * response in `tests/Feature/OrielOrphanNoticeTest.php`. What a DOM can detect is the presence of
 * the notice, which is the whole point of building it.
 *
 * Every suppression assertion carries its positive control in the same file, on the other branch
 * of the same form. The rule is identical on both branches; the only difference is whether the
 * field it names is on screen.
 *
 * The submit rides the web group, so CSRF is in its path and both Pest layers sit inside Laravel's
 * testing exemption; the live site is where the notice's role=alert and single appearance on a
 * page holding three forms are observed.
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
        // The server's own words. The notice invents no label, because the field it would name is
        // the one thing this state guarantees is off screen.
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
// Accessibility, on the settled state, in both modes.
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
