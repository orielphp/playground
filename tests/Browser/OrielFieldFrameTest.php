<?php

declare(strict_types=1);

/**
 * ADR-0081, the shared field frame.
 *
 * Two things are asserted here that neither the core suite nor the renderer's
 * unit suite can see.
 *
 * The first is the ACCESSIBILITY ASSOCIATION, and it is the bundle's real
 * product. Before the frame no field adapter pointed `aria-describedby` at its
 * own helper text or error message, and axe never said so, because a missing
 * description association is not a violation rule — it survived a suite that
 * gates accessibility at serious level on every page in both modes. A presence
 * assertion on the helper text passes either way, so what is asserted is that
 * the id the control names RESOLVES to the element carrying the text.
 *
 * The second is that the hint icon is NAMED. An icon SVG is `aria-hidden`, so
 * an icon whose tooltip lives only in a `title` attribute announces nothing;
 * the name has to be real text in the accessibility tree.
 */
it('points a field at its own helper text, and the id resolves to that text', function () {
    $page = visit('/oriel-form');

    // The positive control first, per the doctrine: the helper text IS painted,
    // so the association assertions below are about wiring rather than about an
    // element that never rendered.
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
    // The regression this pins is one the migration actually produced and the
    // renderer's own suite caught: a radio group and the file upload's real
    // input both name themselves with `aria-labelledby` against the field's
    // label, and when the frame took the label over, that id briefly had
    // nowhere to come from. Substituting `aria-label` reads the same to a
    // screen reader and silently drops the programmatic link the visible label
    // has to the control.
    $page = visit('/oriel-profile');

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
