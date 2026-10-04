<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Saved views, the stacked mobile layout and a deferred region, each on a relation manager's
// table. The manager hands out an ordinary Table, so the three were built for it without knowing
// it, and this pins that they still hold once the table is a manager's: scoped to its owner, under
// the manager's own query string identity, and reached through a region's own request.

function managerPinsSeed(): Project
{
    $project = Project::factory()->create(['name' => 'Pinned']);
    $other = Project::factory()->create(['name' => 'Elsewhere']);

    Task::factory()->create(['project_id' => $project->id, 'title' => 'Open mine', 'done' => false]);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Done mine', 'done' => true]);
    Task::factory()->create(['project_id' => $other->id, 'title' => 'Open theirs', 'done' => false]);

    return $project;
}

/**
 * @param  array<string, string>  $query
 */
function managerPinsRegion(Project $project, array $query = []): TestResponse
{
    return test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'regions.tasks',
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
    ])->getJson("/oriel-manager-pins/{$project->id}?".http_build_query($query));
}

/** @return array<string, mixed> the manager table's props out of a region response */
function managerPinsTable(TestResponse $response): array
{
    $found = [];
    array_walk_recursive_nodes($response->assertOk()->json('props.regions'), $found);

    return $found;
}

function array_walk_recursive_nodes(mixed $value, array &$found): void
{
    if (is_array($value) && ($value['type'] ?? null) === 'table') {
        $found = $value['props'];

        return;
    }

    if (is_array($value)) {
        foreach ($value as $child) {
            array_walk_recursive_nodes($child, $found);
        }
    }
}

function managerPinsTitles(array $props): array
{
    return array_column($props['rows'], 'title');
}

it('runs none of a manager table\'s queries on the first paint, and all of them on the region\'s partial', function (): void {
    $project = managerPinsSeed();

    $statements = [];
    DB::listen(function ($query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $first = test()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request())])
        ->getJson("/oriel-manager-pins/{$project->id}")->assertOk();

    expect(implode(' | ', $statements))->not->toContain('from "tasks"')
        ->and($first->json('deferredProps'))->toBe(['tasks' => ['regions.tasks']]);

    $statements = [];
    managerPinsRegion($project)->assertOk();

    expect(implode(' | ', $statements))->toContain('from "tasks"');
});

it('draws only the owner\'s tasks in the deferred region', function (): void {
    $titles = managerPinsTitles(managerPinsTable(managerPinsRegion(managerPinsSeed())));

    expect($titles)->toContain('Open mine', 'Done mine')->not->toContain('Open theirs');
});

it('applies a saved view under the manager\'s own query string identity, inside the region', function (string $view, array $expected, array $absent): void {
    $project = managerPinsSeed();

    $props = managerPinsTable(managerPinsRegion($project, ['tasks' => ['view' => $view]]));

    expect(managerPinsTitles($props))->toBe($expected)
        ->and($expected)->not->toContain(...$absent);
})->with([
    'open' => ['open', ['Open mine'], ['Done mine', 'Open theirs']],
    'done' => ['done', ['Done mine'], ['Open mine', 'Open theirs']],
]);

it('offers the views and the stacked layout on the manager\'s table', function (): void {
    $props = managerPinsTable(managerPinsRegion(managerPinsSeed()));

    expect($props)->toHaveKey('stackedOnMobile', true)
        ->and(json_encode($props))->toContain('Open tasks')->toContain('Done tasks');
});
