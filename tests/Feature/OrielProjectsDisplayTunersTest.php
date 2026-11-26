<?php

use Inertia\Testing\AssertableInertia;

/** The first row the projects table sends, as the wire carries it. */
function displayTunersFirstRecord(): array
{
    $props = [];
    test()->get('/oriel-projects')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    $find = function (array $node) use (&$find): ?array {
        if (isset($node[0]['collaborator_avatars'])) {
            return $node[0];
        }

        foreach ($node as $child) {
            if (is_array($child) && ($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };

    return $find($props);
}

it('formats each money column in its own currency', function () {
    tunersProject();

    $record = displayTunersFirstRecord();

    // The dollar column is the positive control: a money() that ignored its currency would leave it right.
    expect($record['budget'])->toBe('$125,000.00')
        ->and($record['metadata.retainer_cents'])->toBe('€4,500.00');
});

it('names every stacked avatar from its own collaborator', function () {
    $names = tunersProject()->fresh()->collaborator_names;

    $alts = array_column(displayTunersFirstRecord()['collaborator_avatars']['images'], 'alt');

    expect($alts)->toBe(array_slice($names, 0, 3))
        ->and(array_unique($alts))->toHaveCount(3);
});
