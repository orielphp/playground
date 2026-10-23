<?php

declare(strict_types=1);

/**
 * buttonGroup() (ADR-0148): v5 draws the group's actions inline as one segmented run. The docs
 * gallery's "Post actions" group is the surface the screenshot pipeline photographs.
 */
const OBG_TOOLBAR = '[role="toolbar"][aria-label="Post actions"]';

/** Polls in the page until the expression holds, or gives up after five seconds. */
function obgWaitFor($page, string $expression): bool
{
    return $page->script('new Promise((done) => { const until = Date.now() + 5000; const poll = () => { if ('.$expression.') { done(true); } else if (Date.now() > until) { done(false); } else { requestAnimationFrame(poll); } }; poll(); })');
}

/** @return array<string, mixed> */
function obgGeometry($page): array
{
    return $page->script('(() => {
        const toolbar = document.querySelector(\''.OBG_TOOLBAR.'\');
        const box = toolbar.getBoundingClientRect();
        const buttons = [...toolbar.querySelectorAll(":scope > button")].map((button) => {
            const style = getComputedStyle(button);
            const rect = button.getBoundingClientRect();

            return {
                name: button.textContent.trim(),
                left: rect.left, right: rect.right, top: rect.top, bottom: rect.bottom,
                startRadius: parseFloat(style.borderTopLeftRadius) + parseFloat(style.borderBottomLeftRadius),
                endRadius: parseFloat(style.borderTopRightRadius) + parseFloat(style.borderBottomRightRadius),
                divider: style.boxShadow.includes("-1px 0px 0px 0px"),
                rtlDivider: /\) 1px 0px 0px 0px/.test(style.boxShadow),
                borderColor: style.borderLeftColor + " " + style.borderTopColor,
            };
        });
        const style = getComputedStyle(toolbar);

        return {
            box: { left: box.left, right: box.right, top: box.top, bottom: box.bottom },
            radius: parseFloat(style.borderTopLeftRadius),
            ring: /0px 0px 0px 1px/.test(style.boxShadow),
            buttons,
        };
    })()');
}

/**
 * The painted divider against the painted fills beside it, per inner button, as the largest
 * difference on any sRGB channel. Each colour is composited over the page's own backgrounds on a
 * canvas, so an oklch or translucent token resolves to what is actually drawn.
 *
 * @return list<int>
 */
function obgDividerContrast($page): array
{
    return $page->script('(() => {
        const toolbar = document.querySelector(\''.OBG_TOOLBAR.'\');
        const canvas = document.createElement("canvas");
        canvas.width = canvas.height = 1;
        const context = canvas.getContext("2d", { willReadFrequently: true });
        const under = [];

        for (let element = toolbar; element !== null; element = element.parentElement) {
            under.unshift(getComputedStyle(element).backgroundColor);
        }

        const paint = (color) => {
            context.fillStyle = "#fff";
            context.fillRect(0, 0, 1, 1);

            for (const layer of [...under, color]) {
                context.fillStyle = layer;
                context.fillRect(0, 0, 1, 1);
            }

            return [...context.getImageData(0, 0, 1, 1).data.slice(0, 3)];
        };
        const difference = (a, b) => Math.max(...a.map((channel, index) => Math.abs(channel - b[index])));
        const buttons = [...toolbar.querySelectorAll(":scope > button")];

        return buttons.slice(1).map((button, index) => {
            const entry = getComputedStyle(button).boxShadow.split(/,(?![^(]*\))/).map((shadow) => shadow.trim()).find((shadow) => / -?1px 0px 0px 0px$/.test(shadow));

            if (entry === undefined) {
                return 0;
            }

            const divider = paint(entry.replace(/ -?1px 0px 0px 0px$/, ""));
            const fills = [button, buttons[index]].map((neighbour) => paint(getComputedStyle(neighbour).backgroundColor));

            return Math.min(...fills.map((fill) => difference(divider, fill)));
        });
    })()');
}

it('paints each divider clearly apart from the buttons it separates', function (string $mode) {
    $page = withoutMotion($mode === 'dark' ? visit('/oriel-docs-gallery')->inDarkMode() : visit('/oriel-docs-gallery')->inLightMode());

    expect(obgWaitFor($page, 'document.querySelectorAll(\''.OBG_TOOLBAR.' > button\').length === 3'))->toBeTrue();

    $contrast = obgDividerContrast($page);

    expect($contrast)->toHaveCount(2)
        ->and(min($contrast))->toBeGreaterThanOrEqual(20);
})->with(['light', 'dark']);

it('draws the actions as one bordered run with square inner corners and shared edges', function (string $mode) {
    $page = withoutMotion($mode === 'dark' ? visit('/oriel-docs-gallery')->inDarkMode() : visit('/oriel-docs-gallery')->inLightMode());

    expect(obgWaitFor($page, 'document.querySelectorAll(\''.OBG_TOOLBAR.' > button\').length === 3'))->toBeTrue();

    $geometry = obgGeometry($page);
    [$first, $middle, $last] = $geometry['buttons'];

    expect(array_column($geometry['buttons'], 'name'))->toBe(['Edit', 'Duplicate', 'Archive'])
        // The run is one box: a ring around it, rounded, spanning exactly its buttons.
        ->and($geometry['ring'])->toBeTrue()
        ->and($geometry['radius'])->toBeGreaterThan(0)
        ->and($first['left'])->toEqual($geometry['box']['left'])
        ->and($last['right'])->toEqual($geometry['box']['right'])
        // Only the outer ends are rounded.
        ->and($first['startRadius'])->toBeGreaterThan(0)
        ->and($first['endRadius'])->toEqual(0)
        ->and($middle['startRadius'] + $middle['endRadius'])->toEqual(0)
        ->and($last['startRadius'])->toEqual(0)
        ->and($last['endRadius'])->toBeGreaterThan(0)
        // Shared edges: each button starts where the one before it ends, on one baseline, with a
        // divider drawn before every inner one and no border of its own inside the ring.
        ->and($middle['left'])->toEqual($first['right'])
        ->and($last['left'])->toEqual($middle['right'])
        ->and(array_unique(array_column($geometry['buttons'], 'top')))->toHaveCount(1)
        ->and(array_column($geometry['buttons'], 'divider'))->toBe([false, true, true])
        ->and(array_unique(array_column($geometry['buttons'], 'borderColor')))->toBe(['rgba(0, 0, 0, 0) rgba(0, 0, 0, 0)']);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light', 'dark']);

it('rounds the visually outer ends and draws the dividers between the buttons in a right to left page', function () {
    $page = withoutMotion(visit('/oriel-docs-gallery')->inLightMode());

    expect(obgWaitFor($page, 'document.querySelectorAll(\''.OBG_TOOLBAR.' > button\').length === 3'))->toBeTrue();

    $page->script('document.documentElement.dir = "rtl"');
    expect(obgWaitFor($page, 'getComputedStyle(document.querySelector(\''.OBG_TOOLBAR.'\')).direction === "rtl"'))->toBeTrue();

    $geometry = obgGeometry($page);
    $page->script('document.documentElement.removeAttribute("dir")');

    // Edit is first in reading order and so the rightmost button.
    [$edit, $duplicate, $archive] = $geometry['buttons'];

    expect($archive['right'])->toEqual($duplicate['left'])
        ->and($duplicate['right'])->toEqual($edit['left'])
        ->and($edit['right'])->toEqual($geometry['box']['right'])
        ->and($archive['left'])->toEqual($geometry['box']['left'])
        // The visually outer corners are the rounded ones: Edit's right, Archive's left.
        ->and($edit['endRadius'])->toBeGreaterThan(0)
        ->and($edit['startRadius'])->toEqual(0)
        ->and($duplicate['startRadius'] + $duplicate['endRadius'])->toEqual(0)
        ->and($archive['startRadius'])->toBeGreaterThan(0)
        ->and($archive['endRadius'])->toEqual(0)
        // Each inner divider sits on the button's right edge, between it and the one before it.
        ->and(array_column($geometry['buttons'], 'rtlDivider'))->toBe([false, true, true]);
});

it('moves focus through the run with the arrow keys, Home and End, from one tab stop', function () {
    $page = withoutMotion(visit('/oriel-docs-gallery')->inLightMode());

    expect(obgWaitFor($page, 'document.querySelectorAll(\''.OBG_TOOLBAR.' > button\').length === 3'))->toBeTrue()
        ->and($page->script('[...document.querySelectorAll(\''.OBG_TOOLBAR.' > button\')].map((button) => button.tabIndex)'))->toBe([0, -1, -1]);

    $focused = fn (string $name): bool => obgWaitFor($page, 'document.activeElement?.parentElement?.matches(\''.OBG_TOOLBAR.'\') && document.activeElement.textContent.trim() === "'.$name.'"');

    $page->script('document.querySelector(\''.OBG_TOOLBAR.' > button\').focus()');
    expect($focused('Edit'))->toBeTrue();

    $page->keys(OBG_TOOLBAR.' > button:nth-child(1)', 'ArrowRight');
    expect($focused('Duplicate'))->toBeTrue()
        ->and($page->script('[...document.querySelectorAll(\''.OBG_TOOLBAR.' > button\')].map((button) => button.tabIndex)'))->toBe([-1, 0, -1]);

    $page->keys(OBG_TOOLBAR.' > button:nth-child(2)', 'End');
    expect($focused('Archive'))->toBeTrue();

    $page->keys(OBG_TOOLBAR.' > button:nth-child(3)', 'ArrowRight');
    expect($focused('Edit'))->toBeTrue();

    $page->keys(OBG_TOOLBAR.' > button:nth-child(1)', 'ArrowLeft');
    expect($focused('Archive'))->toBeTrue();

    $page->keys(OBG_TOOLBAR.' > button:nth-child(3)', 'Home');
    expect($focused('Edit'))->toBeTrue();
});

it('names the run by the group label and each button by its own', function () {
    $page = visit('/oriel-docs-gallery')->inLightMode();

    expect(obgWaitFor($page, 'document.querySelectorAll(\''.OBG_TOOLBAR.' > button\').length === 3'))->toBeTrue();

    $page->assertPresent('[role="toolbar"][aria-label="Post actions"] > button:text-is("Edit")')
        ->assertPresent('[role="toolbar"][aria-label="Post actions"] > button:text-is("Duplicate")')
        ->assertPresent('[role="toolbar"][aria-label="Post actions"] > button:text-is("Archive")')
        ->assertMissing('[role="toolbar"][aria-label="Post actions"] [data-slot="dropdown-menu-trigger"]');

    expect($page->script('(() => { const names = [...document.querySelectorAll(\''.OBG_TOOLBAR.' > button\')].map((button) => button.getAttribute("aria-label") ?? button.textContent.trim()); return names; })()'))
        ->toBe(['Edit', 'Duplicate', 'Archive']);
});
