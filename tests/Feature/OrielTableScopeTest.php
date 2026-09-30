<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;

// A scope on the table's query (ADR-0120), on the real demo page: the rows, their count and the
// search all sit inside it, and the positive control is the same names read without the scope.

/** @return array<string, mixed> */
function scopeDemoTable(string $query = ''): array
{
    $tree = test()->get('/oriel-table-scope'.$query, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request())])
        ->assertOk()->json('props.envelope.schema');
    $find = function (array $node) use (&$find): ?array {
        if (($node['type'] ?? null) === 'table') {
            return $node;
        }

        foreach ($node['children'] ?? [] as $child) {
            if (($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };

    return $find($tree)['props'];
}

it('draws only the projects the scope keeps, and counts them', function (): void {
    Project::factory()->create(['name' => 'Alpha live', 'status' => 'active']);
    Project::factory()->create(['name' => 'Bravo live', 'status' => 'active']);
    Project::factory()->create(['name' => 'Charlie shipped', 'status' => 'done']);
    Project::factory()->create(['name' => 'Delta idea', 'status' => 'planned']);

    $props = scopeDemoTable();

    expect(array_column($props['rows'], 'name'))->toEqualCanonicalizing(['Alpha live', 'Bravo live'])
        ->and($props['pagination']['total'])->toBe(2);
});

it('cannot search its way past the scope', function (): void {
    Project::factory()->create(['name' => 'Alpha live', 'status' => 'active']);
    Project::factory()->create(['name' => 'Charlie shipped', 'status' => 'done']);

    // The positive control is the row the scope keeps, found by the same kind of search.
    expect(array_column(scopeDemoTable('?search=Alpha')['rows'], 'name'))->toBe(['Alpha live'])
        ->and(scopeDemoTable('?search=Charlie'))->not->toHaveKey('rows');
});
