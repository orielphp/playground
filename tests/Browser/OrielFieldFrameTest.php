<?php

declare(strict_types=1);

/**
 * The shared field frame's painted geometry: a stacked label, and a textarea's height from rows().
 * The description and naming associations are the renderer's tests/field-frame.test.ts and
 * tests/retired-oriel-field-frame.test.ts.
 */

/** Painted boxes of a field's label and control, keyed by the wrapper's test id. */
const STACKED_GEOMETRY = <<<'JS'
    (function () {
        function box(el) {
            if (!el) { return null; }
            var r = el.getBoundingClientRect();
            return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width, height: r.height };
        }
        function field(id) {
            var wrapper = document.querySelector('[data-testid="' + id + '"]');
            return {
                label: box(wrapper && wrapper.querySelector('[data-slot=field-label]')),
                control: box(wrapper && wrapper.querySelector('[role=switch], [role=checkbox], textarea')),
            };
        }
        return { toggle: field('st-toggle'), checkbox: field('st-checkbox'), one: field('st-rows-1'), two: field('st-rows-2'), four: field('st-rows-4') };
    })()
JS;

it('stacks an inline(false) label above its control, the control keeping its own size', function (string $field) {
    $g = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900))->script(STACKED_GEOMETRY);

    // Both painted, so the comparison below is between two real boxes.
    expect($g[$field]['label']['height'])->toBeGreaterThan(0)
        ->and($g[$field]['control']['height'])->toBeGreaterThan(0)
        // The label row ends above the control's top edge.
        ->and($g[$field]['label']['bottom'])->toBeLessThanOrEqual($g[$field]['control']['top'] + 1)
        // Left aligned under the label, not stretched across the field.
        ->and(abs($g[$field]['label']['left'] - $g[$field]['control']['left']))->toBeLessThan(2)
        ->and($g[$field]['control']['width'])->toBeLessThan(64);
})->with(['toggle', 'checkbox']);

it('sizes a textarea from rows() at one and two lines, below the four line box', function () {
    $g = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900))->script(STACKED_GEOMETRY);

    // Positive control: rows(4) is taller than the vendored 64px floor, so the floor is not what
    // every box is measuring.
    expect($g['four']['control']['height'])->toBeGreaterThan(80)
        // One line of md:text-sm plus padding and border sits well under the old 64px floor.
        ->and($g['one']['control']['height'])->toBeLessThan(48)
        ->and($g['two']['control']['height'])->toBeGreaterThan($g['one']['control']['height'])
        ->and($g['two']['control']['height'])->toBeLessThan($g['four']['control']['height']);
});

it('holds an empty autosize textarea at its rows() height, the minimum it grows from', function () {
    $height = withoutMotion(visit('/oriel-form')->inLightMode()->resize(1280, 900))->script(<<<'JS'
        document.querySelector('[placeholder="How can we help?"]').getBoundingClientRect().height
    JS);

    // rows(3) at md:text-sm is three 20px lines plus padding and border, about 78px; one line is 38.
    expect($height)->toBeGreaterThan(70);
});
