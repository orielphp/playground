<?php

use App\Models\Project;
use App\Models\Task;
use Inertia\Testing\AssertableInertia;

/**
 * The "Plan work" action: a repeater whose rows pick a project from a table and then a task from
 * a search that reads the row's project.
 *
 * Helpers carry an `itp` prefix because Pest loads test files independently.
 */
function itpFind(array $node, callable $match): ?array
{
    if ($match($node)) {
        return $node;
    }

    foreach ($node as $value) {
        $found = is_array($value) ? itpFind($value, $match) : null;

        if ($found !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<string, mixed> */
function itpEnvelope(): array
{
    $props = [];

    test()->get('/oriel-table-select')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    return $props['envelope'];
}

it('draws the row\'s picker and task search, the search as a POST', function (): void {
    Project::factory()->create();
    Task::factory()->create();

    $action = itpFind(itpEnvelope(), fn (array $node): bool => ($node['props']['modal']['heading'] ?? null) === 'Plan work');
    $picker = itpFind($action, fn (array $node): bool => ($node['props']['name'] ?? null) === 'work.*.project_id');
    $task = itpFind($action, fn (array $node): bool => ($node['props']['name'] ?? null) === 'work.*.task_id');

    expect(itpFind($picker, fn (array $node): bool => ($node['type'] ?? null) === 'table')['props']['id'])->toBe('work-project-id-table-select')
        ->and($task['props']['optionsPost'])->toBeTrue();
});

it('searches the tasks of the row\'s own project, and no other row\'s', function (): void {
    $alpha = Project::factory()->create();
    $beta = Project::factory()->create();
    Task::factory()->create(['project_id' => $alpha->id, 'title' => 'Paint alpha']);
    Task::factory()->create(['project_id' => $beta->id, 'title' => 'Paint beta']);
    Task::factory()->create(['project_id' => $beta->id, 'title' => 'Sweep beta']);

    $action = itpFind(itpEnvelope(), fn (array $node): bool => ($node['props']['modal']['heading'] ?? null) === 'Plan work');
    $url = itpFind($action, fn (array $node): bool => ($node['props']['name'] ?? null) === 'work.*.task_id')['props']['optionsUrl'];
    $state = ['work' => [['project_id' => (string) $alpha->id], ['project_id' => (string) $beta->id]]];
    $search = fn (string $path) => $this->postJson($url, ['path' => $path, 'search' => 'Paint', '_oriel_reactive' => ['state' => $state]]);

    expect(array_column($search('work.0.task_id')->assertOk()->json(), 'label'))->toBe(['Paint alpha'])
        ->and(array_column($search('work.1.task_id')->assertOk()->json(), 'label'))->toBe(['Paint beta']);
});

it('answers nothing for a row with no project', function (): void {
    // The page itself needs two projects and a task.
    Project::factory()->create();
    Task::factory()->create(['title' => 'Paint']);

    $action = itpFind(itpEnvelope(), fn (array $node): bool => ($node['props']['modal']['heading'] ?? null) === 'Plan work');
    $url = itpFind($action, fn (array $node): bool => ($node['props']['name'] ?? null) === 'work.*.task_id')['props']['optionsUrl'];

    $this->postJson($url, ['path' => 'work.0.task_id', 'search' => 'Paint', '_oriel_reactive' => ['state' => ['work' => [['project_id' => null]]]]])
        ->assertOk()
        ->assertExactJson([]);
});
