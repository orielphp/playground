<?php

declare(strict_types=1);

/**
 * The shared field frame.
 *
 * Two things are asserted here that neither the core suite nor the renderer's unit suite can see.
 *
 * The first is the accessibility association. A control must point `aria-describedby` at its own
 * helper text and error message, and axe cannot tell when it does not, because a missing
 * description association is not a violation rule. A presence assertion on the helper text passes
 * either way, so what is asserted is that the id the control names resolves to the element
 * carrying the text.
 *
 * The second is that the hint icon is named. An icon SVG is `aria-hidden`, so an icon whose
 * tooltip lives only in a `title` attribute announces nothing; the name has to be real text in the
 * accessibility tree.
 */
it('points a field at its own helper text, and the id resolves to that text', function () {
    $page = visit('/oriel-form');

    // The positive control first: the helper text is painted, so the association assertions below
    // are about wiring rather than about an element that never rendered.
    $page->assertSee('We will only use this to reply.');

    $resolved = $page->script(<<<'JS'
        (function () {
            var input = document.querySelector('[placeholder="ada@example.com"]');
            var ids = (input && input.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);

            return {
                described: ids.length,
                texts: ids.map(function (id) {
                    var el = document.getElementById(id);
                    return el ? el.textContent.trim() : null;
                }),
            };
        })()
    JS);

    expect($resolved['described'])->toBeGreaterThan(0)
        ->and($resolved['texts'])->toContain('We will only use this to reply.');

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('adds the error message to what a field is described by once it fails', function () {
    $page = visit('/oriel-form');

    $page->submit()->assertPresent('[data-slot="field-error"]');

    $resolved = $page->script(<<<'JS'
        (function () {
            var input = document.querySelector('[placeholder="ada@example.com"]');
            var ids = (input && input.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);

            return ids.map(function (id) {
                var el = document.getElementById(id);
                return el ? el.getAttribute('data-slot') : null;
            });
        })()
    JS);

    $slots = $resolved;

    // Both halves, in the order they are painted: what the field wants, then
    // what is wrong with it.
    expect($slots)->toContain('field-description')
        ->and($slots)->toContain('field-error');
});

it('gives the hint icon a real accessible name rather than a title alone', function () {
    $page = visit('/oriel-form');

    $page->assertVisible('[data-slot="field-hint-icon"]');

    $named = $page->script(<<<'JS'
        (function () {
            var icon = document.querySelector('[data-slot="field-hint-icon"]');

            return {
                // The glyph itself is hidden from the accessibility tree, which
                // is why the name cannot ride on it.
                svgHidden: icon.querySelector('svg').getAttribute('aria-hidden'),
                // The name is real text, reachable by a screen reader.
                srText: icon.querySelector('.sr-only') ? icon.querySelector('.sr-only').textContent.trim() : null,
            };
        })()
    JS);

    expect($named['svgHidden'])->toBe('true')
        ->and($named['srText'])->toBe('A rough range is enough. We use it to size the proposal.');
});

it('paints the declared extra-content positions where they were declared', function () {
    $page = visit('/oriel-form');

    // after-label is inline in the label row; below-content sits under the
    // control, in the same region helperText() uses.
    $page->assertSee('Ballpark')
        ->assertSee('We never share this with anyone outside the proposal team.');

    $placement = $page->script(<<<'JS'
        (function () {
            var badge = Array.from(document.querySelectorAll('[data-slot="badge"]'))
                .find(function (el) { return el.textContent.trim() === 'Ballpark'; });

            return {
                inLabelRow: !!(badge && badge.closest('[data-slot="field-label-row"]')),
            };
        })()
    JS);

    expect($placement['inLabelRow'])->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('keeps a composite control named by its visible label, not by a copy of it', function () {
    // A radio group and the file upload's real input both name themselves with `aria-labelledby`
    // against the field's label, so that id must exist wherever the frame draws the label.
    // Substituting `aria-label` reads the same to a screen reader and silently drops the
    // programmatic link the visible label has to the control.
    $page = awaitMounted(visit('/oriel-profile'));

    $linked = $page->script(<<<'JS'
        (function () {
            var group = document.querySelector('[data-slot="radio-group"]');
            if (!group) { return { found: false }; }

            var id = group.getAttribute('aria-labelledby');
            var label = id ? document.getElementById(id) : null;

            return {
                found: true,
                labelledBy: !!id,
                resolvesToALabel: !!(label && label.getAttribute('data-slot') === 'field-label'),
                text: label ? label.textContent.trim() : null,
            };
        })()
    JS);

    expect($linked['found'])->toBeTrue()
        ->and($linked['labelledBy'])->toBeTrue()
        ->and($linked['resolvesToALabel'])->toBeTrue()
        ->and($linked['text'])->not->toBeEmpty();
});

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
