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
