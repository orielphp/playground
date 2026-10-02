<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;

// The column groups demo over HTTP: the leaf columns stay flat and the groups ride beside them.

/** @return array<string, mixed> */
function columnGroupsTable(string $query = ''): array
{
    $schema = test()->get('/oriel-column-groups'.$query, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
    ])->assertOk()->json('props.envelope.schema');

    $table = findFirstNodeOfType($schema, 'table');

    expect($table)->not->toBeNull();

    return $table['props'];
}

it('serves the leaf columns flat and the groups beside them, naming their members', function (): void {
    Project::factory()->create(['name' => 'Alpha', 'budget' => 1000]);

    $props = columnGroupsTable();

    expect(array_column($props['columns'], 'key'))->toBe(['name', 'status', 'due_date', 'budget', 'code', 'description'])
        ->and($props['columnGroups'])->toBe([
            ['label' => 'Schedule', 'columns' => ['status', 'due_date']],
            ['label' => 'Money', 'columns' => ['budget', 'code'], 'align' => 'center', 'extraHeaderAttributes' => ['data-testid' => 'money-heading']],
            ['label' => 'Notes', 'columns' => ['description'], 'visibleFrom' => 'lg'],
        ])
        ->and($props['reorderableColumns'])->toBeTrue();
});

it('sorts by a grouped member and summarizes under it, as any leaf column', function (): void {
    Project::factory()->create(['name' => 'Alpha', 'budget' => 1000]);
    Project::factory()->create(['name' => 'Bravo', 'budget' => 4000]);

    $props = columnGroupsTable('?sort=-budget');

    expect($props['sort'])->toMatchArray(['column' => 'budget', 'direction' => 'desc'])
        ->and(array_column($props['rows'], 'name'))->toBe(['Bravo', 'Alpha'])
        ->and($props['summaries'][0]['values'])->toHaveKey('budget');
});

it('draws the group row over an empty table, which keeps its groups', function (): void {
    $props = columnGroupsTable();

    expect($props['rows'] ?? [])->toBe([])
        ->and(array_column($props['columnGroups'], 'label'))->toBe(['Schedule', 'Money', 'Notes']);
});
