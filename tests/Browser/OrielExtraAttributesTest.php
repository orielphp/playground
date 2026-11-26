<?php

declare(strict_types=1);

/**
 * The author attribute bags' axe scan. Where each bag lands, and that it lands on nothing else, is
 * the renderer's suite (field-extra-attributes, entry-extra-wrapper-attributes, modal at the
 * window and overlay split, table-column-bags, image-bags, action-group, date-trigger-bags,
 * record-link-bags, field-input-bags, tableEditableCell); that the key leaves PHP is core's
 * `ExtraAttributesTest`.
 */
it('passes axe with the bagged modal open, in both modes', function (string $mode) {
    $page = withoutMotion($mode === 'dark'
        ? visit('/oriel-actions')->inDarkMode()
        : visit('/oriel-actions')->inLightMode());

    $page->click('Open a modal wearing author attributes')
        ->assertVisible('[data-testid="bagged-window"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);
