<?php

// The filter placement page's server half. The client half (a chip's removal writing the URL, and
// the badge counting one per chip) is the renderer's tests/table-chips.test.ts.

/** Every table node on the page, keyed by id. */
function filterPlacementTables(string $url): array
{
    $tables = [];
    $walk = function (array $node) use (&$walk, &$tables): void {
        if (($node['type'] ?? null) === 'table') {
            $tables[$node['props']['id']] = $node['props'];
        }

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            foreach ($children as $child) {
                $walk($child);
            }
        }
    };

    $walk(json_decode(json_encode(test()->get($url)->assertOk()->viewData('page')['props']['envelope']['schema']), true));

    return $tables;
}

it('writes one keyed chip per applied end of the range, on the namespaced table only', function () {
    $tables = filterPlacementTables('/oriel-filter-placement?dropdown[filter][registered][from]=2020-01-01&dropdown[filter][registered][to]=2030-12-31');

    $registered = fn (string $id): array => collect($tables[$id]['filters'])->firstWhere('name', 'registered');

    expect($registered('placement-dropdown')['indicators'])->toBe([
        ['label' => 'Registered from Jan 1, 2020', 'removeField' => 'from'],
        ['label' => 'Registered until Dec 31, 2030', 'removeField' => 'to'],
    ])
        ->and($registered('placement-dropdown')['value'])->toBe(['from' => '2020-01-01', 'to' => '2030-12-31'])
        ->and($registered('placement-modal'))->not->toHaveKey('indicators');
});

it('keeps the other end applied once one end is dropped from the URL', function () {
    $tables = filterPlacementTables('/oriel-filter-placement?dropdown[filter][registered][to]=2030-12-31');

    expect(collect($tables['placement-dropdown']['filters'])->firstWhere('name', 'registered')['indicators'])
        ->toBe([['label' => 'Registered until Dec 31, 2030', 'removeField' => 'to']]);
});

it('draws no chip, and no error, for a date the query string made up', function () {
    $tables = filterPlacementTables('/oriel-filter-placement?dropdown[filter][registered][from]=notadate&dropdown[filter][registered][to]=2030-12-31');

    expect(collect($tables['placement-dropdown']['filters'])->firstWhere('name', 'registered')['indicators'])
        ->toBe([['label' => 'Registered until Dec 31, 2030', 'removeField' => 'to']]);
});

it('sends the arranged form, the hidden layout and the dropdown height', function () {
    $tables = filterPlacementTables('/oriel-filter-placement');

    expect($tables['placement-arranged']['filtersFormSchema'][0]['type'])->toBe('section')
        ->and(collect($tables['placement-arranged']['filtersFormSchema'])->pluck('type')->all())->toBe(['section', 'table-filter-slot'])
        ->and(collect($tables['placement-arranged']['filters'])->firstWhere('name', 'role'))->toHaveKey('columnStart')
        ->and($tables['placement-hidden']['filtersLayout'])->toBe('hidden')
        ->and($tables['placement-dropdown']['filtersFormMaxHeight'])->toBe('24rem');
});
