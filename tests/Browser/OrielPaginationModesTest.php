<?php

declare(strict_types=1);

/** The same section as a DOM expression, since `:has-text` is Playwright's alone. */
function paginationCard(string $heading): string
{
    return '[...document.querySelectorAll(\'[data-slot="card"]\')].find((card) => card.textContent.includes("'.$heading.'"))';
}

it('keeps both controls inside the section at a phone width', function () {
    seedPaginationModesDemo();

    $page = resizeAndSettle(withoutMotion(visit('/oriel-pagination?activity%5Bpage%5D=2')->inLightMode()), 390, 844);
    $page->assertSee('Step 3');

    $boxes = (array) $page->script('(() => { const s = '.paginationCard('Recent tasks').'; const b = s.querySelector(\'[data-slot="table-pagination-previous"]\').getBoundingClientRect(); return { right: b.right, section: s.getBoundingClientRect().right, scroll: document.documentElement.scrollWidth, width: innerWidth }; })()');

    expect($boxes['right'])->toBeLessThanOrEqual($boxes['section'])
        ->and($boxes['scroll'])->toBeLessThanOrEqual($boxes['width']);
});

it('passes axe with both bars drawn, in both modes', function () {
    seedPaginationModesDemo();

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        withoutMotion(visit('/oriel-pagination?activity%5Bpage%5D=2')->{$mode}())
            ->assertSee('Step 3')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
