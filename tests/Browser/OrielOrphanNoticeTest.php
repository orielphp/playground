<?php

declare(strict_types=1);

/**
 * The notice for an error the renderer can place on no field, scanned once drawn after a real
 * reactive round trip and a refused submit. Where the notice draws, that it is announced, that a
 * sibling form stays silent and the positive control on the other branch are the renderer's
 * tests/form.test.ts; the keys the server refuses are tests/Feature/OrielOrphanNoticeTest.php.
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
