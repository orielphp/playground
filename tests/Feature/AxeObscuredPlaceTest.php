<?php

declare(strict_types=1);

use Tests\Support\AxeIncompleteGate;

/**
 * The partially obscured exceptions are keyed on where the page recorder measured the node, so
 * each fact is pinned here: only navigation scrolled out of the sidebar's box is excused in the
 * sidebar, and everything outside the sidebar keeps the coverage it had before the shell.
 *
 * @param  array<string, bool>|null  $place
 * @return list<string>
 */
function obscuredUnexcused(?array $place): array
{
    return AxeIncompleteGate::unexcused([[
        'url' => '/x',
        'incomplete' => [[
            'id' => 'color-contrast',
            'impact' => 'serious',
            'nodes' => [['target' => 'span', 'html' => '<span>Item</span>', 'place' => $place, 'checks' => [['messageKey' => 'elmPartiallyObscured']]]],
        ]],
    ]]);
}

it('excuses a navigation item scrolled out of the sidebar box', function () {
    expect(obscuredUnexcused(['inSidebar' => true, 'inShellNavigation' => true, 'outsideSidebarScrollBox' => true]))->toBe([]);
});

it('keeps excusing a node outside the sidebar, as before the shell', function () {
    expect(obscuredUnexcused(['inSidebar' => false, 'inShellNavigation' => false, 'outsideSidebarScrollBox' => false]))->toBe([]);
});

it('fails a visible navigation item, another sidebar node out of the box, and an unplaced node', function (?array $place) {
    expect(obscuredUnexcused($place))->toHaveCount(1);
})->with([
    'visible navigation item' => [['inSidebar' => true, 'inShellNavigation' => true, 'outsideSidebarScrollBox' => false]],
    'sidebar node out of the box' => [['inSidebar' => true, 'inShellNavigation' => false, 'outsideSidebarScrollBox' => true]],
    'unplaced' => [null],
]);
