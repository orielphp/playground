<?php

// The sub navigation page: a plain page's getSubNavigation() in each of v5's three positions, with a group and a badge.

it('draws the sub navigation in the position the address names, marking it, start by default', function (string $query, string $position) {
    $nav = findFirstNodeOfType(shopProps('/oriel-sub-navigation'.$query)['envelope']['schema'], 'sub-navigation')['props'];

    expect($nav['position'] ?? 'start')->toBe($position)
        ->and(array_column($nav['items'], 'label'))->toBe(['Start', 'End', 'Top', 'Blog posts'])
        ->and(array_column($nav['items'], 'group'))->toBe(['Position', 'Position', 'Position', 'Related'])
        ->and($nav['items'][3]['badge'])->toBe(['value' => '12', 'color' => 'warning', 'tooltip' => 'Three drafts'])
        ->and(array_column(array_filter($nav['items'], fn (array $item): bool => $item['active'] ?? false), 'label'))->toBe([ucfirst($position)]);
})->with([
    'default' => ['', 'start'],
    'start' => ['?position=start', 'start'],
    'end' => ['?position=end', 'end'],
    'top' => ['?position=top', 'top'],
    'unknown' => ['?position=middle', 'start'],
]);
