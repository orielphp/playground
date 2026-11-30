<?php

declare(strict_types=1);

/**
 * The field tuners' axe scans. The filtered select-all's submitted array is the renderer's
 * tests/checkboxListBulkToggle.test.ts, the readonly key tests/form-field-wave.test.ts, and the
 * profile's tuned fields on the wire tests/Feature/OrielFieldTunersTest.php.
 */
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

// v5 draws the affixes inside the input's wrapper, so an affixed field is exactly as tall as a plain one. The select's and the tags input's affixes still sit beside their own bordered anchor (a renderer gap), so only the text inputs are held to it.
it('draws an affixed text input exactly as tall as a plain one, in both modes', function (string $mode) {
    $page = withoutMotion(visit('/oriel-form')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());

    // The page's first three inputs: Name plain, Email address with an icon, Budget with $ and USD.
    $heights = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('main input[data-slot=input]')).slice(0, 3).map(function (input) {
            return [input.closest('[data-slot=affixes]') !== null, (input.closest('[data-slot=affixes]') || input).getBoundingClientRect().height];
        })
        JS);

    expect(array_column($heights, 0))->toBe([false, true, true])
        ->and($heights[0][1])->toBeGreaterThan(0)
        ->and($heights[1][1])->toBe($heights[0][1])
        ->and($heights[2][1])->toBe($heights[0][1]);
})->with(['light', 'dark']);
