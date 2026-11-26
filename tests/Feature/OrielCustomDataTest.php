<?php

use Inertia\Testing\AssertableInertia;

/** The props of the table with the given id on the custom data page, for a query string. */
function customDataTable(string $id, string $query = ''): array
{
    $props = [];
    test()->get('/oriel-custom-data'.$query)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    $find = function (array $node) use (&$find, $id): ?array {
        if (($node['type'] ?? null) === 'table' && ($node['props']['id'] ?? null) === $id) {
            return $node['props'];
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

it('sends every row a records() array holds on its one page, past the page size', function () {
    $shelf = customDataTable('shelf');

    expect($shelf['rows'])->toHaveCount(6)
        ->and($shelf['pagination'])->toMatchArray(['page' => 1, 'perPage' => 5, 'total' => 6, 'lastPage' => 1]);
});

it('pages through what the closure fetched, in the declared order', function () {
    expect(array_column(customDataTable('catalogue')['rows'], 'title'))->toBe(['A Wizard of Earthsea', 'Beloved', 'Brave New World', 'Dune', 'Emma'])
        ->and(customDataTable('catalogue')['pagination']['total'])->toBe(20)
        ->and(array_column(customDataTable('catalogue', '?page=2')['rows'], 'title'))->toBe(['Frankenstein', 'Gilead', 'Hyperion', 'Jane Eyre', 'Kindred']);
});

it('searches, sorts and filters through the closure', function () {
    expect(array_column(customDataTable('catalogue', '?search=the')['rows'], 'title'))->toBe(['The Hobbit', 'The Left Hand of Darkness', 'The Remains of the Day'])
        // By author the three reorder, an order only the closure could have produced.
        ->and(array_column(customDataTable('catalogue', '?search=the&sort=author')['rows'], 'title'))->toBe(['The Hobbit', 'The Remains of the Day', 'The Left Hand of Darkness']);

    $fantasy = customDataTable('catalogue', '?filter%5Bgenre%5D%5Bvalue%5D=Fantasy');

    expect(array_column($fantasy['rows'], 'title'))->toContain('Piranesi')->not->toContain('Dune')
        ->and($fantasy['pagination']['total'])->toBe(3);
});
