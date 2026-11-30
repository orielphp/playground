<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use Illuminate\Pagination\Cursor;

// The server half of tests/Browser/OrielPaginationModesTest.php: what each table answers for the
// page key its control writes. The browser file keeps the address bar and the drawn controls.

function paginationModesSeed(): void
{
    $project = Project::factory()->create(['name' => 'Anchor project', 'status' => 'active', 'budget' => 1000]);

    foreach (range(2, 12) as $n) {
        Project::factory()->create(['name' => sprintf('Ledger %02d', $n), 'status' => 'planned', 'budget' => $n * 1000]);
    }

    foreach (range(1, 8) as $n) {
        Task::factory()->create(['project_id' => $project->id, 'title' => "Step {$n}", 'done' => false]);
    }
}

/** @return array<string, array<string, mixed>> each table's props by its id */
function paginationModesTables(string $query = ''): array
{
    $tables = [];
    $walk = function (array $node) use (&$walk, &$tables): void {
        if (($node['type'] ?? null) === 'table') {
            $tables[$node['props']['id']] = $node['props'];
        }

        foreach ($node['children'] ?? [] as $child) {
            $walk($child);
        }
    };
    $walk(shopProps('/oriel-pagination'.$query)['envelope']['schema']);

    return $tables;
}

/**
 * @param  array<string, mixed>  $table
 * @return list<string>
 */
function paginationModesFirstCells(array $table, string $column): array
{
    return array_column($table['rows'], $column);
}

it('pages the simple table by number with no count, its next page on its own key ending the run', function () {
    paginationModesSeed();

    $first = paginationModesTables()['activity'];
    $second = paginationModesTables('?activity%5Bpage%5D=2')['activity'];

    expect(paginationModesFirstCells($first, 'title'))->toBe(['Step 8', 'Step 7', 'Step 6', 'Step 5', 'Step 4'])
        ->and($first['pagination'])->not->toHaveKey('total')
        ->and($first['pagination']['hasMorePages'] ?? null)->toBeTrue()
        ->and(paginationModesFirstCells($second, 'title'))->toBe(['Step 3', 'Step 2', 'Step 1'])
        ->and($second['pagination'])->toMatchArray(['page' => 2])->not->toHaveKey('total')->not->toHaveKey('hasMorePages');
});

it('pages the cursor table by an opaque token on its own key, and back, leaving the simple table on its first page', function () {
    paginationModesSeed();

    $first = paginationModesTables()['ledger'];
    $next = $first['pagination']['nextCursor'];
    $tables = paginationModesTables('?ledger%5Bpage%5D='.rawurlencode($next));
    $back = paginationModesTables('?ledger%5Bpage%5D='.rawurlencode($tables['ledger']['pagination']['previousCursor']))['ledger'];

    expect($next)->toBeString()->not->toMatch('/^\d+$/')
        ->and(paginationModesFirstCells($tables['ledger'], 'name'))->toBe(['Ledger 06', 'Ledger 07', 'Ledger 08', 'Ledger 09', 'Ledger 10'])
        ->and(paginationModesFirstCells($tables['activity'], 'title'))->toBe(['Step 8', 'Step 7', 'Step 6', 'Step 5', 'Step 4'])
        ->and(paginationModesFirstCells($back, 'name'))->toBe(paginationModesFirstCells($first, 'name'));
});

it('answers a hand edited cursor with the first page instead of failing', function () {
    paginationModesSeed();

    $edited = rawurlencode((new Cursor(['name' => 'Ledger 09'], true))->encode());

    expect(paginationModesFirstCells(paginationModesTables("?ledger%5Bpage%5D={$edited}")['ledger'], 'name'))->toBe(['Anchor project', 'Ledger 02', 'Ledger 03', 'Ledger 04', 'Ledger 05']);
});

it('starts the cursor over when the reader sorts, with no way back', function () {
    paginationModesSeed();

    $next = paginationModesTables()['ledger']['pagination']['nextCursor'];
    $sorted = paginationModesTables('?ledger%5Bpage%5D='.rawurlencode($next).'&ledger%5Bsort%5D=budget')['ledger'];

    expect(paginationModesFirstCells($sorted, 'name'))->toBe(['Anchor project', 'Ledger 02', 'Ledger 03', 'Ledger 04', 'Ledger 05'])
        ->and($sorted['pagination'])->not->toHaveKey('previousCursor');
});
