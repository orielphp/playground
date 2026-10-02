<?php

declare(strict_types=1);

/**
 * The inlineLabel() cascade, drawn.
 *
 * A column that exists is not a column that sits beside the control: presence and axe both pass on
 * a label stacked above its field, so the geometry assertions measure painted rectangles. The
 * accessible-name path changes with the DOM (the label leaves the control's row), so it is read
 * the way axe itself reads it, in both layouts.
 */
const IL_GEOMETRY = <<<'JS'
    (function () {
        function box(el) {
            if (!el) { return null; }
            var r = el.getBoundingClientRect();
            return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width, height: r.height,
                     midY: r.top + r.height / 2 };
        }
        function field(id) {
            var wrapper = document.querySelector('[data-testid="' + id + '"]');
            var control = wrapper && (wrapper.querySelector('[data-slot=select-trigger]') || wrapper.querySelector('input:not([type=hidden]), textarea, [role=switch], [role=checkbox]'));
            return {
                wrapper: box(wrapper),
                label: box(wrapper && wrapper.querySelector('[data-slot=field-label]')),
                control: box(control),
                labelCol: box(wrapper && wrapper.querySelector('[data-slot=field-label-col]')),
                contentCol: box(wrapper && wrapper.querySelector('[data-slot=field-content-col]')),
                hint: box(wrapper && wrapper.querySelector('[data-slot=field-hint]')),
                helper: box(wrapper && wrapper.querySelector('[data-slot=field-description]')),
                inline: wrapper ? wrapper.getAttribute('data-inline-label') : null,
                scrollWidth: document.documentElement.scrollWidth,
                clientWidth: document.documentElement.clientWidth,
            };
        }
        return {
            name: field('il-name'), email: field('il-email'), topic: field('il-topic'),
            newsletter: field('il-newsletter'), terms: field('il-terms'), bio: field('il-bio'), long: field('il-long'), interests: field('il-interests'),
        };
    })()
JS;

/** The accessible name a browser computes for each control, the way axe computes it. */
const IL_NAMES = <<<'JS'
    (() => {
        window.axe.setup(document.documentElement);
        const name = (el) => window.axe.commons.text.accessibleTextVirtual(window.axe.utils.getNodeFromTree(el)).trim();
        try {
            const out = {};
            for (const id of ['il-name', 'il-email', 'il-topic', 'il-newsletter', 'il-terms', 'il-bio', 'il-long']) {
                const w = document.querySelector('[data-testid="' + id + '"]');
                const c = w.querySelector('[data-slot=select-trigger]') || w.querySelector('input:not([type=hidden]), textarea, [role=switch], [role=checkbox]');
                const label = w.querySelector('[data-slot=field-label]');
                out[id] = {
                    name: name(c),
                    labelText: label ? label.textContent.replace('*', '').trim() : null,
                    forResolves: !!label && label.htmlFor ? document.getElementById(label.htmlFor) === c : null,
                };
            }
            return out;
        } finally { window.axe.teardown(); }
    })()
JS;

it('draws the label in a column to the left of the control, level with it', function () {
    $page = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900));

    $page->assertSee('Full name');

    $g = $page->script(IL_GEOMETRY);

    foreach (['name', 'topic', 'long'] as $key) {
        // Beside: the label ends before the control starts, and neither sits above the other.
        expect($g[$key]['inline'])->toBe('true', $key)
            ->and($g[$key]['label']['right'])->toBeLessThanOrEqual($g[$key]['control']['left'] + 0.5, $key)
            ->and(abs($g[$key]['label']['midY'] - $g[$key]['control']['midY']))->toBeLessThan(6, $key);
    }

    // The label column is a third of the row: the control starts about a third in, and the wide
    // column takes the rest.
    $row = $g['name']['wrapper'];
    expect($g['name']['labelCol']['width'] / $row['width'])->toBeGreaterThan(0.25)->toBeLessThan(0.4)
        ->and($g['name']['contentCol']['width'] / $row['width'])->toBeGreaterThan(0.58)->toBeLessThan(0.72);

    // Positive control: the field that opted out stacks, label above its control and full width.
    expect($g['email']['inline'])->toBeNull()
        ->and($g['email']['label']['bottom'])->toBeLessThanOrEqual($g['email']['control']['top'] + 0.5)
        ->and($g['email']['control']['width'])->toBeGreaterThan($g['name']['control']['width'] * 1.3);
});

it('draws a toggle and a checkbox in the wide column, level with their label', function () {
    $g = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900))->script(IL_GEOMETRY);

    foreach (['newsletter', 'terms'] as $key) {
        expect($g[$key]['control']['left'])->toBeGreaterThanOrEqual($g[$key]['label']['right'] - 0.5, $key)
            ->and(abs($g[$key]['control']['midY'] - $g[$key]['label']['midY']))->toBeLessThan(4, $key)
            ->and($g[$key]['control']['left'])->toBeGreaterThanOrEqual($g[$key]['contentCol']['left'] - 0.5, $key);
    }
});

it('keeps the hint beside the label in the label column and the helper text with the control', function () {
    $g = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900))->script(IL_GEOMETRY);

    expect($g['name']['hint']['right'])->toBeLessThanOrEqual($g['name']['labelCol']['right'] + 0.5)
        ->and($g['name']['hint']['left'])->toBeGreaterThanOrEqual($g['name']['labelCol']['left'] - 0.5)
        ->and($g['name']['helper']['left'])->toBeGreaterThanOrEqual($g['name']['contentCol']['left'] - 0.5)
        ->and($g['name']['helper']['top'])->toBeGreaterThanOrEqual($g['name']['control']['bottom'] - 0.5);
});

it('keeps a hidden label out of sight and the control in the wide column', function () {
    $g = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900))->script(IL_GEOMETRY);

    // The control lines up with the siblings' controls, because the label column stays.
    expect(abs($g['bio']['control']['left'] - $g['name']['control']['left']))->toBeLessThan(1)
        // Visually hidden: sr-only clips the label to a 1px tall box.
        ->and($g['bio']['label']['height'])->toBeLessThanOrEqual(1.5);
});

it('wraps a long label inside its column rather than overflowing into the control', function () {
    $g = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900))->script(IL_GEOMETRY);

    expect($g['long']['label']['right'])->toBeLessThanOrEqual($g['long']['labelCol']['right'] + 0.5)
        ->and($g['long']['label']['right'])->toBeLessThanOrEqual($g['long']['control']['left'] + 0.5)
        // More than one line: the long label is taller than a single 20px line.
        ->and($g['long']['label']['height'])->toBeGreaterThan(30);
});

it('stacks every label above its control on a phone, with nothing overflowing the page', function () {
    $g = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(390, 844))->script(IL_GEOMETRY);

    foreach (['name', 'topic', 'newsletter', 'long'] as $key) {
        expect($g[$key]['label']['bottom'])->toBeLessThanOrEqual($g[$key]['control']['top'] + 0.5, $key)
            ->and($g[$key]['label']['right'])->toBeLessThanOrEqual($g[$key]['wrapper']['right'] + 0.5, $key);
    }

    expect($g['name']['scrollWidth'])->toBeLessThanOrEqual($g['name']['clientWidth']);

    // Positive control: at desktop width the same field is beside, so the stacking above is the
    // breakpoint at work and not a layout that never went inline.
    $wide = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900))->script(IL_GEOMETRY);
    expect($wide['name']['label']['bottom'])->toBeGreaterThan($wide['name']['control']['top']);
});

it('lays an entry out with its value in the wide column, and only the cascaded one', function () {
    $page = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900));

    $page->assertSee('Ada Lovelace');

    $entries = $page->script(<<<'JS'
        [...document.querySelectorAll('[data-slot=entry]')].filter(function (dl) { return !dl.closest('[data-slot=repeatable-entry]'); }).map(function (dl) {
            var dt = dl.querySelector('[data-slot=entry-label]').getBoundingClientRect();
            var dd = dl.querySelector('[data-slot=entry-value]').getBoundingClientRect();
            return { inline: dl.getAttribute('data-inline-label'), dtRight: dt.right, ddLeft: dd.left, dtBottom: dt.bottom, ddTop: dd.top };
        })
    JS);

    expect($entries)->toHaveCount(2)
        ->and($entries[0]['inline'])->toBe('true')
        ->and($entries[0]['ddLeft'])->toBeGreaterThanOrEqual($entries[0]['dtRight'] - 0.5)
        ->and($entries[1]['inline'])->toBeNull()
        ->and($entries[1]['ddTop'])->toBeGreaterThanOrEqual($entries[1]['dtBottom'] - 0.5);
});

it('lands the error message under the control, in the wide column', function () {
    $page = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900));

    $page->submit()->assertPresent('[data-slot="field-error"]');

    $g = $page->script(<<<'JS'
        (function () {
            var w = document.querySelector('[data-testid="il-name"]');
            var err = w.querySelector('[data-slot=field-error]').getBoundingClientRect();
            var col = w.querySelector('[data-slot=field-content-col]').getBoundingClientRect();
            var input = w.querySelector('input').getBoundingClientRect();
            return { errLeft: err.left, errTop: err.top, colLeft: col.left, inputBottom: input.bottom,
                     invalid: w.getAttribute('data-invalid'),
                     describedBy: w.querySelector('input').getAttribute('aria-describedby') };
        })()
    JS);

    expect($g['errLeft'])->toBeGreaterThanOrEqual($g['colLeft'] - 0.5)
        ->and($g['errTop'])->toBeGreaterThanOrEqual($g['inputBottom'] - 0.5)
        ->and($g['invalid'])->toBe('true')
        ->and($g['describedBy'])->toContain('-error');
});

it('names every control by its own label in both layouts', function (string $width) {
    $page = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize((int) $width, 900));

    $page->assertSee('Full name');

    $names = $page->script(IL_NAMES);

    expect($names['il-name']['name'])->toContain('Full name')
        ->and($names['il-email']['name'])->toContain('Email address')
        ->and($names['il-newsletter']['name'])->toContain('Newsletter')
        ->and($names['il-terms']['name'])->toContain('I accept the terms')
        // The label is visually hidden and is still the accessible name.
        ->and($names['il-bio']['name'])->toContain('Short biography')
        ->and($names['il-long']['name'])->toContain('registered name of the company');

    // `for` resolves to the control itself, not merely to some element. The select's trigger is a
    // button, whose label axe's text computation does not read (the browser's does), so its name
    // is proven through the association rather than through axe's string.
    foreach (['il-name', 'il-email', 'il-topic', 'il-newsletter', 'il-terms', 'il-bio', 'il-long'] as $id) {
        expect($names[$id]['forResolves'])->toBeTrue($id);
    }
})->with(['desktop, inline' => '1280', 'phone, stacked' => '390']);

it('passes axe in light mode, inline and stacked', function (string $width) {
    $page = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize((int) $width, 900));

    $page->assertSee('Full name')->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['desktop' => '1280', 'phone' => '390']);

it('passes axe in dark mode, inline and stacked', function (string $width) {
    $page = withoutMotion(visit('/oriel-inline-label')->inDarkMode()->resize((int) $width, 900));

    $page->assertSee('Full name')->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['desktop' => '1280', 'phone' => '390']);

it('passes axe with an error showing, inline, in both modes', function () {
    $light = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900));
    $light->submit()->assertPresent('[data-slot="field-error"]')->assertNoAccessibilityIssues();

    $dark = withoutMotion(visit('/oriel-inline-label')->inDarkMode()->resize(1280, 900));
    $dark->submit()->assertPresent('[data-slot="field-error"]')->assertNoAccessibilityIssues();
});

/** The group (or fieldset-like wrapper) a checkbox list and a repeatable entry name, measured with the label and content. */
const IL_BLOCKS = <<<'JS'
    (function () {
        function box(el) {
            if (!el) { return null; }
            var r = el.getBoundingClientRect();
            return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width, midY: r.top + r.height / 2 };
        }
        var list = document.querySelector('[data-testid="il-interests"]');
        var listGroup = list.querySelector('[data-slot=field-content-col] [role=group]');
        var steps = document.querySelector('[data-testid="il-steps"]');
        var stacked = document.querySelector('[data-testid="il-steps-stacked"]');
        var repeater = document.querySelector('[data-slot=oriel-repeater]');
        return {
            list: { wrapper: box(list), label: box(list.querySelector('[data-slot=field-label]')), group: box(listGroup),
                    firstBox: box(list.querySelector('[role=checkbox]')) },
            steps: { wrapper: box(steps), label: box(steps.querySelector('[data-slot=repeatable-entry-label]')),
                     items: box(steps.querySelector('[data-slot=repeatable-entry-items]')), inline: steps.getAttribute('data-inline-label') },
            stacked: { label: box(stacked.querySelector('[data-slot=repeatable-entry-label]')),
                       items: box(stacked.querySelector('[data-slot=repeatable-entry-items]')), inline: stacked.getAttribute('data-inline-label') },
            repeater: { inline: repeater.querySelector('[data-inline-label]') === repeater ? 'x' : repeater.getAttribute('data-inline-label'),
                        label: box(repeater.querySelector('[data-slot=field-label]')),
                        items: box(repeater.querySelector('[data-slot=oriel-repeater-items]')) },
            scrollWidth: document.documentElement.scrollWidth, clientWidth: document.documentElement.clientWidth,
        };
    })()
JS;

/** The group's accessible name as axe computes it, and whether aria-labelledby resolves to the visible label. */
const IL_GROUP_NAMES = <<<'JS'
    (() => {
        window.axe.setup(document.documentElement);
        const name = (el) => window.axe.commons.text.accessibleTextVirtual(window.axe.utils.getNodeFromTree(el)).trim();
        try {
            const read = (group, labelSelector) => {
                const label = document.getElementById(group.getAttribute('aria-labelledby'));
                return { name: name(group), resolvesToLabel: label !== null && label === group.closest('[data-testid]').querySelector(labelSelector) };
            };
            const list = document.querySelector('[data-testid="il-interests"] [data-slot=field-content-col] [role=group]');
            const steps = document.querySelector('[data-testid="il-steps"]');
            return { list: read(list, '[data-slot=field-label]'), steps: read(steps, '[data-slot=repeatable-entry-label]') };
        } finally { window.axe.teardown(); }
    })()
JS;

it('draws a checkbox list with its label in the label column and the group in the wide one, level with the first box', function () {
    $page = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900));

    $page->assertSee('Interests');

    $b = $page->script(IL_BLOCKS)['list'];
    $row = $b['wrapper'];

    expect($b['label']['right'])->toBeLessThanOrEqual($b['group']['left'] + 0.5)
        ->and($b['label']['width'] / $row['width'])->toBeLessThan(0.36)
        ->and($b['group']['left'] - $row['left'])->toBeGreaterThan($row['width'] * 0.3)
        ->and($b['group']['width'] / $row['width'])->toBeGreaterThan(0.58)->toBeLessThan(0.72)
        ->and(abs($b['label']['midY'] - $b['firstBox']['midY']))->toBeLessThan(6);
});

it('stacks the checkbox list label above its group on a phone', function () {
    $b = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(390, 844))->script(IL_BLOCKS);

    expect($b['list']['label']['bottom'])->toBeLessThanOrEqual($b['list']['group']['top'] + 0.5)
        ->and($b['list']['group']['width'])->toBeGreaterThan($b['list']['wrapper']['width'] * 0.9)
        ->and($b['scrollWidth'])->toBeLessThanOrEqual($b['clientWidth']);
});

it('draws a repeatable entry with its label in the label column and the items in the wide one', function () {
    $page = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900));

    $page->assertSee('Review');

    $b = $page->script(IL_BLOCKS);
    $steps = $b['steps'];
    $row = $steps['wrapper'];

    expect($steps['inline'])->toBe('true')
        ->and($steps['label']['right'])->toBeLessThanOrEqual($steps['items']['left'] + 0.5)
        ->and($steps['items']['left'] - $row['left'])->toBeGreaterThan($row['width'] * 0.3)
        ->and($steps['items']['width'] / $row['width'])->toBeGreaterThan(0.58)->toBeLessThan(0.72)
        ->and($steps['items']['top'])->toBeLessThan($steps['label']['bottom'] + 8);

    // Positive control: the entry that opted out stacks, items below the label and full width.
    expect($b['stacked']['inline'])->toBeNull()
        ->and($b['stacked']['items']['top'])->toBeGreaterThanOrEqual($b['stacked']['label']['bottom'] - 0.5)
        ->and($b['stacked']['items']['width'])->toBeGreaterThan($steps['items']['width'] * 1.3);
});

it('stacks the repeatable entry label above its items on a phone', function () {
    $b = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(390, 844))->script(IL_BLOCKS);

    expect($b['steps']['items']['top'])->toBeGreaterThanOrEqual($b['steps']['label']['bottom'] - 0.5)
        ->and($b['steps']['items']['width'])->toBeGreaterThan($b['steps']['wrapper']['width'] * 0.9);
});

it('keeps the repeater label above its items, which no column holds', function () {
    $b = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900))->script(IL_BLOCKS)['repeater'];

    expect($b['inline'])->toBeNull()
        ->and($b['items']['top'])->toBeGreaterThanOrEqual($b['label']['bottom'] - 0.5)
        ->and($b['items']['left'])->toBeLessThanOrEqual($b['label']['left'] + 0.5);
});

it('names the checkbox list group and the repeatable entry group by their visible labels in both layouts', function (string $width) {
    $page = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize((int) $width, 900));

    $page->assertSee('Interests');

    $names = $page->script(IL_GROUP_NAMES);

    expect($names['list']['name'])->toContain('Interests')
        ->and($names['list']['resolvesToLabel'])->toBeTrue()
        ->and($names['steps']['name'])->toContain('Steps')
        ->and($names['steps']['resolvesToLabel'])->toBeTrue();
})->with(['desktop, inline' => '1280', 'phone, stacked' => '390']);
