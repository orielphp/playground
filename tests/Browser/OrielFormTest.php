<?php

declare(strict_types=1);

it('renders all five fields and the submit button', function () {
    $page = visit('/oriel-form');

    $page->assertSee('Contact us')
        ->assertVisible('[placeholder="Ada Lovelace"]')
        ->assertVisible('[placeholder="ada@example.com"]')
        ->assertVisible('[data-slot="select-trigger"]')
        ->assertVisible('[placeholder="How can we help?"]')
        ->assertVisible('[data-slot="switch"]')
        ->assertSee('Send message')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('selects a topic with the keyboard from the portalled listbox', function () {
    // The skip's cause holds by both keyboard paths under withoutMotion. The body asserts the
    // selected value, because assertNoJavaScriptErrors() alone passes just as happily on a key
    // press that never lands.
    $page = withoutMotion(visit('/oriel-form'));

    $page->keys('[data-slot="select-trigger"]', ['Enter'])
        ->keys('[data-slot="select-content"]', ['ArrowDown'])
        ->keys('[data-slot="select-content"]', ['Enter'])
        ->assertSeeIn('[data-slot="select-trigger"]', 'Sales')
        ->assertNoJavaScriptErrors();
})->skip('reka-ui portalled listbox: keyboard selection does not route through the Pest browser plugin\'s key presses. RE-VERIFIED 2026-08-17 at pest-plugin-browser 4.3.1 / playwright 1.61.1 / reka-ui 2.10.1, by BOTH paths (typeahead and ArrowDown/Enter) and under withoutMotion, which is what unskipped the portalled-menu sibling. The body now asserts the selected value rather than only the absence of a JS error, so a future re-attempt measures the thing instead of passing vacuously. The mouse path covers portal selection; keyboard is verified in the agent-browser visual review.');

it('flips the subscribe toggle and applies the reka-nova checked styling', function () {
    $page = visit('/oriel-form');

    $page->assertAttribute('[data-slot="switch"]', 'data-state', 'unchecked')
        ->click('[data-slot="switch"]')
        ->assertAttribute('[data-slot="switch"]', 'data-state', 'checked')
        ->assertNoJavaScriptErrors();

    // The checked track background comes from the reka-nova data-checked:bg-primary variant, which
    // the host has only because @orielphp/vue3/oriel.css supplies it. Removing that single import
    // leaves the variant uncompiled and the track transparent, so this computed-style check pins
    // the import contract where the data-state assertion above (driven by reka-ui JS) cannot.
    $trackBackground = $page->script(
        "getComputedStyle(document.querySelector('[data-slot=\"switch\"]')).backgroundColor"
    );

    expect($trackBackground)->not->toBe('rgba(0, 0, 0, 0)');
});

it('renders the vendored date-time panel and its declared display format accessibly', function () {
    // An open vendored calendar-plus-time panel in dark mode is its own axe target: a
    // mid-transition scan and an unnamed dialog can each pass on a real defect.
    $page = withoutMotion(visit('/oriel-form')->inDarkMode());

    $page->click('button:has-text("Choose a follow-up slot")')
        ->assertVisible('[data-slot="calendar"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    // A picked value renders through the declared format rather than the locale default: "Fri 14
    // Aug 2026, 00:00" shape, not "Aug 14, 2026".
    $page->click('[data-slot="calendar-cell-trigger"][data-value="'.date('Y-m-d').'"]');

    $label = $page->script('document.querySelector(\'[data-slot="popover-trigger"][aria-label="Follow-up slot"]\').textContent.trim()');

    expect($label)->toMatch('/^[A-Z][a-z]{2} \d{1,2} [A-Z][a-z]{2} \d{4}, \d{2}:\d{2}$/');
});

it('renders the form in dark mode on the initial state', function () {
    $page = visit('/oriel-form')->inDarkMode();

    $page->assertSee('Contact us')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders an action-bearing toast in dark mode', function () {
    // The toast surface and its in-toast action are their own dark-mode target:
    // the action inherits the toast's foreground, which differs per mode.
    $page = withoutMotion(visit('/oriel-actions')->inDarkMode());

    $page->click('Notify with actions')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertVisible('[data-sonner-toast] [data-description] button >> nth=0')
        ->assertSee('Project archived')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('draws each picker\'s frame at its final size while the picker\'s chunk is held, so nothing moves when it lands', function () {
    $labels = ['Best time to call', 'Follow-up slot', 'Daily reminder', 'Your brand colour'];
    $page = gateChunks(visit('/'), 'Picker2.vue');
    $page->navigate('/oriel-form', ['waitUntil' => 'domcontentloaded']);

    // Positive control: the chunks are held and every picker is still its placeholder.
    $before = eventually(function () use ($page, $labels): array {
        $boxes = fieldBoxes($page, $labels);
        expect(chunkGate($page)['held'])->not->toBeEmpty()
            ->and(array_column($boxes, 'lazy'))->toBe([true, true, true, true]);

        return $boxes;
    });

    chunkGate($page, release: 'Picker2.vue');
    $after = eventually(function () use ($page, $labels): array {
        $boxes = fieldBoxes($page, $labels);
        expect(array_column($boxes, 'lazy'))->toBe([false, false, false, false]);

        return $boxes;
    });

    foreach ($labels as $label) {
        expect($after[$label]['height'])->toBe($before[$label]['height'], $label)
            ->and($after[$label]['top'])->toBe($before[$label]['top'], $label);
    }

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('says a picker could not be drawn when its chunk fails, and the rest of the form still works', function () {
    $page = gateChunks(visit('/'), 'OrielTimePicker2.vue', 'block');
    $page->navigate('/oriel-form', ['waitUntil' => 'domcontentloaded']);

    $page->assertVisible('[role="alert"][data-slot="oriel-unloadable-node"]')
        ->assertSeeIn('[role="alert"][data-slot="oriel-unloadable-node"]', 'Part of this page could not be displayed.');

    // Positive control: the gate failed the chunk the notice stands for, and the other pickers landed.
    expect(chunkGate($page)['seen'])->not->toBeEmpty()
        ->and(array_column(fieldBoxes($page, ['Best time to call', 'Your brand colour']), 'lazy'))->toBe([false, false]);

    $page->fill('[placeholder="Ada Lovelace"]', 'Grace Hopper')
        ->assertValue('[placeholder="Ada Lovelace"]', 'Grace Hopper')
        ->assertNoAccessibilityIssues();
});

it('draws the pointer over a switch and a checkbox', function () {
    $page = withoutMotion(visit('/oriel-form'));

    expect(cursorsOf($page, ['[data-slot="switch"]', '[data-slot="checkbox"]']))->toBe([
        '[data-slot="switch"]' => 'pointer',
        '[data-slot="checkbox"]' => 'pointer',
    ]);
});

it('draws the pointer over an enabled menu item and option, and the default over a disabled one', function () {
    $page = withoutMotion(visit('/oriel-form'));

    // Each role as the vendored menus and selects draw it, cursor-default utility included, so the
    // built stylesheet's cascade is what is measured.
    $page->script(<<<'JS'
        (() => {
            const host = document.createElement('div');
            host.id = 'cursor-probe';
            for (const role of ['menuitem', 'menuitemcheckbox', 'menuitemradio', 'option']) {
                for (const state of ['enabled', 'aria-disabled', 'data-disabled']) {
                    const item = document.createElement('div');
                    item.setAttribute('role', role);
                    item.className = 'cursor-default';
                    item.dataset.probe = `${role}-${state}`;
                    if (state === 'aria-disabled') item.setAttribute('aria-disabled', 'true');
                    if (state === 'data-disabled') item.setAttribute('data-disabled', '');
                    item.textContent = role;
                    host.append(item);
                }
            }
            document.body.append(host);
            return true;
        })()
        JS);

    $expected = [];
    foreach (['menuitem', 'menuitemcheckbox', 'menuitemradio', 'option'] as $role) {
        $expected["[data-probe=\"{$role}-enabled\"]"] = 'pointer';
        $expected["[data-probe=\"{$role}-aria-disabled\"]"] = 'default';
        $expected["[data-probe=\"{$role}-data-disabled\"]"] = 'default';
    }

    expect(cursorsOf($page, array_keys($expected)))->toBe($expected);
});

it('shows the submit busy for as long as the save is in flight, and a second press sends nothing', function () {
    $page = withoutMotion(visit('/oriel-form'));

    $page->fill('[placeholder="Ada Lovelace"]', 'Ada Lovelace')
        ->fill('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('[data-slot="select-trigger"]')
        ->click('[role="option"] >> text="Sales"')
        ->fill('[placeholder="How can we help?"]', 'Hello there.');

    $submit = 'form button[type="submit"]:has-text("Send message")';

    // Positive control: before the press the button is live and draws no spinner.
    $page->assertScript('document.querySelector(\'form button[type="submit"]\').disabled', false)
        ->assertMissing($submit.' svg.animate-spin');

    $page->script(holdWrites('/oriel-form$'));
    $page->click($submit);

    // The one write is held inside the browser: the button is disabled and spinning for exactly that.
    $page->assertPresent($submit.' svg.animate-spin')
        ->assertScript('document.querySelector(\'form button[type="submit"]\').disabled', true);

    // A second press and Enter in a field start no second request.
    $page->script('document.querySelector(\'form button[type="submit"]\').click()');
    $page->keys('[placeholder="Ada Lovelace"]', ['Enter']);

    expect(eventually(function () use ($page): array {
        $writes = (array) $page->script('window.__writes');
        expect($writes)->toHaveCount(1);

        return $writes;
    })[0])->toMatchArray(['method' => 'POST', 'held' => true]);

    $page->script('window.__releaseWrites()');

    $page->assertSee('Message sent')
        ->assertMissing($submit.' svg.animate-spin')
        ->assertScript('document.querySelector(\'form button[type="submit"]\').disabled', false);

    expect((array) $page->script('window.__writes'))->toHaveCount(1);

    $page->assertNoJavaScriptErrors();
});
