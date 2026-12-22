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

/** The Plan work action's node for a field of its template row. */
function itpField(string $name): array
{
    $action = itpFind(itpEnvelope(), fn (array $node): bool => ($node['props']['modal']['heading'] ?? null) === 'Plan work');

    return itpFind($action, fn (array $node): bool => ($node['props']['name'] ?? null) === 'work.*.'.$name);
}

it('draws no picker table for a row, only where to post for it, and searches by POST', function (): void {
    Project::factory()->create();
    Task::factory()->create();

    $picker = itpField('project_id');

    expect(itpFind($picker, fn (array $node): bool => ($node['type'] ?? null) === 'table'))->toBeNull()
        ->and($picker['props']['tablePost'])->toContain('/_oriel/options/')
        ->and(itpField('task_id')['props']['optionsPost'])->toBeTrue();
});

it('offers each row the projects of its own stage, and accepts no other', function (): void {
    $active = Project::factory()->create(['name' => 'Alpha', 'status' => 'active']);
    $done = Project::factory()->create(['name' => 'Beta', 'status' => 'done']);
    Task::factory()->create(['project_id' => $active->id]);

    $url = itpField('project_id')['props']['tablePost'];
    $state = ['work' => [['stage' => 'active'], ['stage' => 'done'], []]];
    $names = fn (string $path): array => collect($this->postJson($url, ['path' => $path, 'table' => true, '_oriel_reactive' => ['state' => $state]])->assertOk()->json('table.props.rows'))->pluck('name')->sort()->values()->all();

    expect($names('work.0.project_id'))->toContain('Alpha')->not->toContain('Beta')
        ->and($names('work.1.project_id'))->toContain('Beta')->not->toContain('Alpha')
        ->and($names('work.2.project_id'))->toContain('Alpha', 'Beta');

    $call = itpFind(itpEnvelope(), fn (array $node): bool => ($node['props']['modal']['heading'] ?? null) === 'Plan work')['props']['action'];
    $plan = fn (int $project) => $this->from('/oriel-table-select')->post($call, ['work' => [['stage' => 'active', 'project_id' => $project]]]);

    $plan($done->id)->assertSessionHasErrors('work.0.project_id');
    $plan($active->id)->assertSessionHasNoErrors();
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
