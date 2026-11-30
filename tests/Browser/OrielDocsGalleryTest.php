<?php

declare(strict_types=1);

/**
 * The docs gallery: the documentation's own examples, which the screenshot pipeline photographs.
 * Each surface is checked for the state its picture shows, and the page passes axe in both modes.
 */
it('draws the action and group trigger chrome the actions pages document', function () {
    $page = withoutMotion(visit('/oriel-docs-gallery')->inLightMode());

    $page->assertSee('Send invoice')
        ->assertPresent('button:has(span.sr-only:text-is("Mark as done")) svg')
        ->assertPresent('button[aria-label="Workspace settings"] svg')
        ->assertPresent('[data-testid="gallery-group-tooltip"]')
        ->assertPresent('[data-testid="gallery-group-size"]');

    $page->hover('text=Publish')->assertSee('Add a title before publishing');

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('lists a disabled plan option, draws the tags input affixes, and confirms a member removal', function () {
    $page = withoutMotion(visit('/oriel-docs-gallery')->inLightMode());

    $page->click('[data-slot="field"]:has-text("Plan") [role="combobox"]')
        ->assertPresent('[role="option"][data-disabled]:has-text("Enterprise")')
        ->assertPresent('[role="option"]:not([data-disabled]):has-text("Pro")')
        ->keys('[role="listbox"]', 'Escape');

    $page->assertSee('max 5');

    $page->click('button[aria-label="Remove item 1"]')
        ->assertSee('Remove this member?');

    $page->assertNoJavaScriptErrors();
});

it('passes axe in dark mode', function () {
    withoutMotion(visit('/oriel-docs-gallery')->inDarkMode())
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// Menu items and options keep the vendored cursor-default: a pointer there needs a vendored edit or an
// unlayered override, the maintainer's call.
it('draws the pointer over an enabled button and the default cursor over a disabled one', function () {
    $page = withoutMotion(visit('/oriel-docs-gallery')->inLightMode());
    $buttonCursor = fn (string $text): ?string => $page->script('(() => { const button = [...document.querySelectorAll("button")].find((candidate) => candidate.textContent.trim() === '.json_encode($text).'); return button ? [button.disabled || button.getAttribute("aria-disabled") === "true", getComputedStyle(button).cursor].join(" ") : null; })()');

    expect($buttonCursor('Send invoice'))->toBe('false pointer')
        ->and($buttonCursor('Publish'))->toBe('true default');
});

it('draws an affixed select, searchable select and tags input in one box as tall as its plain twin, the affixes inside its border', function (string $mode) {
    $page = withoutMotion(visit('/oriel-docs-gallery')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
    // Narrow, so the tags input wraps its chips onto a second line below.
    resizeAndSettle($page, 560);

    $measure = <<<'JS'
        (() => {
            const frame = (label) => [...document.querySelectorAll('[data-slot="field"]')].find((element) => element.querySelector('[data-slot="field-label"]')?.textContent.trim().startsWith(label));
            const height = (element) => Math.round(element.getBoundingClientRect().height * 10) / 10;
            const plain = (label) => height(frame(label).querySelector('[data-slot="select-trigger"], [data-affix-control], [data-slot="combobox-anchor"]'));
            const boxed = (label) => {
                const box = frame(label).querySelector('[data-slot="affixes"]');
                const control = box.querySelector('[data-affix-control]');
                const style = getComputedStyle(control);
                const inner = height(box) - parseFloat(getComputedStyle(box).borderTopWidth) - parseFloat(getComputedStyle(box).borderBottomWidth);
                return {
                    height: height(box),
                    boxBorder: getComputedStyle(box).borderTopWidth,
                    controlBorder: [style.borderTopWidth, style.borderLeftWidth, style.borderRightWidth],
                    dividers: [...box.querySelectorAll('[data-slot="affix-prefix-region"], [data-slot="affix-suffix-region"]')].map((region) => Math.abs(height(region) - inner) <= 0.5),
                };
            };
            return {
                plans: plain('Plan'), region: boxed('Region'),
                topics: plain('Topics'), keywords: boxed('Keywords'),
                city: plain('City'), timezone: boxed('Timezone'),
            };
        })()
        JS;
    $boxes = $page->script($measure);

    foreach ([['plans', 'region'], ['topics', 'keywords'], ['city', 'timezone']] as [$plain, $affixed]) {
        expect($boxes[$affixed]['height'])->toBe($boxes[$plain])
            ->and($boxes[$affixed]['boxBorder'])->toBe('1px')
            ->and($boxes[$affixed]['controlBorder'])->toBe(['0px', '0px', '0px'])
            ->and($boxes[$affixed]['dividers'])->not->toBeEmpty()->each->toBeTrue();
    }

    // Tabbing from the Topics input onto the Region trigger rings the whole box.
    $ring = "(() => { const box = [...document.querySelectorAll('[data-slot=affixes]')].find((element) => element.closest('[data-slot=field]').textContent.includes('Region')); return { focused: box.contains(document.activeElement), shadow: getComputedStyle(box).boxShadow }; })()";
    expect($page->script($ring))->focused->toBeFalse()->shadow->toBe('none');
    $page->keys('[data-slot="field"]:has-text("Topics") input', 'Tab');
    eventually(fn () => expect($page->script($ring))->focused->toBeTrue()->shadow->not->toBe('none'));

    // A tags input that wraps grows its box, the dividers growing with it.
    $tags = '[data-slot="field"]:has-text("Keywords") input';
    foreach (['server driven interfaces', 'laravel and inertia', 'vue renderer', 'wire protocol', 'filament parity', 'accessible by default'] as $tag) {
        $page->type($tags, $tag)->keys($tags, 'Enter');
    }
    eventually(fn () => expect($page->script($measure)['keywords'])->height->toBeGreaterThan($boxes['keywords']['height'])->dividers->each->toBeTrue());

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light', 'dark']);
