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
