<?php

// The sub navigation fixture page: record sub navigation in each of v5's three positions.

it('draws the sub navigation in the position the address names, marking it, start by default', function (string $query, string $position) {
    $nav = findFirstNodeOfType(shopProps('/oriel-sub-navigation'.$query)['envelope']['schema'], 'sub-navigation')['props'];

    expect($nav['position'] ?? 'start')->toBe($position)
        ->and(array_column($nav['items'], 'label'))->toBe(['Start', 'End', 'Top'])
        ->and(array_column(array_filter($nav['items'], fn (array $item): bool => $item['active'] ?? false), 'label'))->toBe([ucfirst($position)]);
})->with([
    'default' => ['', 'start'],
    'start' => ['?position=start', 'start'],
    'end' => ['?position=end', 'end'],
    'top' => ['?position=top', 'top'],
    'unknown' => ['?position=middle', 'start'],
]);
