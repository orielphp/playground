<?php

use App\Models\Project;

/*
 * App-defined color names, where only a browser proves them: the computed paint of a name whose
 * tokens resources/css/app.css defines, in both modes, against the same token painted on a probe
 * element, so the assertion survives the browser's color serialisation. `ghost` has no token and
 * must draw the default color. The renderer's tests/customColor.test.ts owns the class strings and
 * the hostile name matrix.
 */

const CUSTOM_COLOR_PROBE_JS = <<<'JS'
(function () {
    const paint = (property, value) => {
        const probe = document.createElement('div');
        probe.style.setProperty(property, value);
        document.body.appendChild(probe);
        const computed = getComputedStyle(probe).getPropertyValue(property);
        probe.remove();
        return computed;
    };
    const within = (selector, text) => [...document.querySelectorAll(selector)].find((el) => el.textContent.trim() === text);
    const own = (element) => (element ? getComputedStyle(element) : {});
    const badge = within('[data-slot="badge"]', 'Brand badge');
    const ghost = within('[data-slot="badge"]', 'Ghost badge');
    const action = within('[data-slot="button"]', 'Brand action');
    const brandText = within('.oriel-color-brand', 'Brand text');
    const emberText = within('.oriel-color-ember', 'Ember text');
    const cell = document.querySelector('[data-slot="table-body"] [data-slot="table-row"] .oriel-color-brand');

    return {
        found: [badge, ghost, action, brandText, emberText, cell].map((el) => el !== undefined && el !== null),
        badge: [own(badge).backgroundColor, paint('background-color', 'var(--color-brand)'), own(badge).color, paint('color', 'var(--color-brand-foreground)')],
        action: [own(action).backgroundColor, paint('background-color', 'var(--color-brand)'), own(action).color, paint('color', 'var(--color-brand-foreground)')],
        brandText: [own(brandText).color, paint('color', 'var(--color-brand)')],
        emberText: [own(emberText).color, paint('color', 'var(--color-ember-text)'), paint('color', 'var(--color-ember)')],
        cell: [own(cell).color, paint('color', 'var(--color-brand)')],
        ghost: [own(ghost).backgroundColor, paint('background-color', 'var(--primary)'), (ghost?.className ?? '').includes('oriel-color-')],
    };
})()
JS;

it('draws an app defined color on a badge, a button, text and a table cell', function (string $mode) {
    Project::factory()->create(['name' => 'Alpha']);

    $page = withoutMotion($mode === 'dark' ? visit('/oriel-custom-color')->inDarkMode() : visit('/oriel-custom-color')->inLightMode())
        ->assertSee('Brand badge')
        ->assertSee('Alpha');

    $drawn = (array) $page->script(CUSTOM_COLOR_PROBE_JS);

    expect($drawn['found'])->toBe([true, true, true, true, true, true]);

    foreach (['badge', 'action'] as $surface) {
        [$background, $expectedBackground, $color, $expectedColor] = $drawn[$surface];
        expect($background)->toBe($expectedBackground)->and($color)->toBe($expectedColor);
    }

    expect($drawn['brandText'][0])->toBe($drawn['brandText'][1]);
    expect($drawn['cell'][0])->toBe($drawn['cell'][1]);
    // The optional text token wins over the surface token where both exist.
    expect($drawn['emberText'][0])->toBe($drawn['emberText'][1])->not->toBe($drawn['emberText'][2]);
    // Positive control for the suppression below: the same badge has a different fill than the ghost's.
    expect($drawn['badge'][0])->not->toBe($drawn['ghost'][1]);
    // A name with no token draws the default color and binds nothing.
    expect($drawn['ghost'][0])->toBe($drawn['ghost'][1])->and($drawn['ghost'][2])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light', 'dark']);
