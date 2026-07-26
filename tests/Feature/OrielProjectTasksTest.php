<?php

use App\Models\Project;
use App\Models\Task;
use Inertia\Testing\AssertableInertia;

/**
 * ADR-0037: the relation manager end to end. The load-bearing test in this file
 * is the parent-scoping pin; everything else is the surface around it.
 *
 * Helpers carry a task prefix because Pest loads test files independently and a
 * helper defined in a sibling file is not available here.
 */

/**
 * Every node of a given type in a wire tree, in document order.
 *
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function taskFindNodes(array $node, string $type): array
{
    $found = ($node['type'] ?? null) === $type ? [$node] : [];

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = [...$found, ...taskFindNodes($child, $type)];
        }
    }

    return $found;
}

/** @return list<array<string, mixed>> The table nodes on a screen, in order. */
function taskPageTables(string $url): array
{
    $captured = null;

    test()->get($url)
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props'];
        });

    return taskFindNodes($captured['envelope']['schema'], 'table');
}

function taskSeedProject(int $tasks = 3): Project
{
    $project = Project::factory()->create(['name' => 'Apollo']);

    Task::factory()->count($tasks)->create(['project_id' => $project->id]);

    return $project;
}

// THE SECURITY PIN (ADR-0037 R1). A task belonging to another project must be
// unreachable through this project's endpoints, and indistinguishable from one
// that does not exist.

it('404s a task belonging to a different project', function () {
    $ours = taskSeedProject(1);
    $theirs = taskSeedProject(1);

    $ourTask = $ours->tasks()->first();
    $theirTask = $theirs->tasks()->first();

    // The positive control first: our own task updates through our own project.
    $this->put("/oriel-projects/{$ours->id}/tasks/{$ourTask->id}", ['title' => 'Renamed'])
        ->assertRedirect();
    expect($ourTask->fresh()->title)->toBe('Renamed');

    // Their task is a 404 from our project, on every mutation verb...
    $this->put("/oriel-projects/{$ours->id}/tasks/{$theirTask->id}", ['title' => 'Stolen'])->assertNotFound();
    $this->delete("/oriel-projects/{$ours->id}/tasks/{$theirTask->id}")->assertNotFound();

    // ...and it is untouched, which is the assertion that matters.
    expect($theirTask->fresh())->not->toBeNull()
        ->and($theirTask->fresh()->title)->not->toBe('Stolen');

    // A key that does not exist at all is the SAME 404, so the response cannot
    // be used to discover that another project's task exists.
    $this->delete("/oriel-projects/{$ours->id}/tasks/999999")->assertNotFound();
});

it('ignores a project id in the payload rather than reparenting', function () {
    $ours = taskSeedProject(0);
    $theirs = taskSeedProject(0);

    $this->post("/oriel-projects/{$ours->id}/tasks", [
        'title' => 'Ours',
        'project_id' => $theirs->id,
    ])->assertRedirect();

    expect($ours->tasks()->count())->toBe(1)
        ->and($theirs->tasks()->count())->toBe(0);
});

it('formats the due date rather than emitting the raw datetime', function () {
    // The rule 3 visual pass caught ->date()->formatStateUsing() silently
    // discarding the date formatter (ADR-0024 D1: one slot, last write wins),
    // so the column rendered "2026-08-16 00:00:00". Pinned here.
    $project = taskSeedProject(0);

    Task::factory()->create(['project_id' => $project->id, 'title' => 'Dated', 'due_date' => '2026-08-16']);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Undated', 'due_date' => null]);

    $rows = taskPageTables("/oriel-projects/{$project->id}/edit")[0]['props']['rows'];

    expect(array_column($rows, 'due_date'))->toBe(['Aug 16, 2026', '—']);
});

it('scopes the relation table to the parent project', function () {
    $ours = taskSeedProject(0);
    $theirs = taskSeedProject(0);

    Task::factory()->create(['project_id' => $ours->id, 'title' => 'Visible here']);
    Task::factory()->create(['project_id' => $theirs->id, 'title' => 'Not visible here']);

    $tables = taskPageTables("/oriel-projects/{$ours->id}/edit");
    $titles = array_column($tables[0]['props']['rows'], 'title');

    expect($titles)->toBe(['Visible here']);
});

// The T1 tie-in on a real screen.

it('carries both tables on the edit envelope with distinct identities', function () {
    $project = taskSeedProject();

    $tables = taskPageTables("/oriel-projects/{$project->id}/edit");

    // The edit page carries ONE table (the relation), because the projects
    // table lives on the index. Its identity is what lets it coexist with any
    // other table state on the URL.
    expect($tables)->toHaveCount(1)
        ->and($tables[0]['props']['queryStringIdentifier'])->toBe('tasks');
});

it('leaves the projects index table unnamespaced', function () {
    taskSeedProject();

    $tables = taskPageTables('/oriel-projects');

    // The additivity proof on a real screen: the resource's own table never
    // asked for an identity, so its node carries none and its URLs are the
    // bare keys they always were.
    expect($tables)->toHaveCount(1)
        ->and($tables[0]['props'])->not->toHaveKey('queryStringIdentifier');
});

it('round-trips only its own parameters on a nested state change', function () {
    $project = taskSeedProject(0);

    foreach (['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot'] as $title) {
        Task::factory()->create(['project_id' => $project->id, 'title' => $title, 'due_date' => null]);
    }

    // A parent-shaped bare sort rides the URL beside the nested state. The
    // relation table must read tasks[...] and ignore the bare keys entirely.
    $tables = taskPageTables(
        "/oriel-projects/{$project->id}/edit?sort=-name&page=3&tasks%5Bsort%5D=title&tasks%5Bpage%5D=2",
    );

    $props = $tables[0]['props'];

    expect($props['sort'])->toBe(['column' => 'title', 'direction' => 'asc'])
        ->and($props['pagination']['page'])->toBe(2)
        // perPage 5, ascending by title, page 2 is the sixth row alone.
        ->and(array_column($props['rows'], 'title'))->toBe(['Foxtrot']);
});

it('filters the relation table from its own namespace', function () {
    $project = taskSeedProject(0);

    Task::factory()->create(['project_id' => $project->id, 'title' => 'Open one', 'done' => false]);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Done one', 'done' => true]);

    $tables = taskPageTables("/oriel-projects/{$project->id}/edit?tasks%5Bfilter%5D%5Bdone%5D=1");

    expect(array_column($tables[0]['props']['rows'], 'title'))->toBe(['Done one']);
});

// The mutation set (R2).

it('creates a task through the modal endpoint and flashes', function () {
    $project = taskSeedProject(0);

    $this->post("/oriel-projects/{$project->id}/tasks", ['title' => 'Draft the brief'])
        ->assertRedirect("/oriel-projects/{$project->id}/edit");

    expect($project->tasks()->pluck('title')->all())->toBe(['Draft the brief'])
        // mutateFormDataBeforeCreate supplies the default the modal omits.
        ->and($project->tasks()->first()->done)->toBeFalse();
});

it('rejects an invalid task through the FormRequest', function () {
    $project = taskSeedProject(0);

    $this->post("/oriel-projects/{$project->id}/tasks", ['title' => 'x'])
        ->assertSessionHasErrors('title');

    expect($project->tasks()->count())->toBe(0);
});

it('updates and deletes a task', function () {
    $project = taskSeedProject(1);
    $task = $project->tasks()->first();

    $this->put("/oriel-projects/{$project->id}/tasks/{$task->id}", ['title' => 'Reworded'])
        ->assertRedirect();
    expect($task->fresh()->title)->toBe('Reworded');

    $this->delete("/oriel-projects/{$project->id}/tasks/{$task->id}")->assertRedirect();
    expect(Task::find($task->id))->toBeNull();
});

it('bulk deletes the explicitly selected tasks', function () {
    $project = taskSeedProject(0);

    $keep = Task::factory()->create(['project_id' => $project->id, 'title' => 'Keep']);
    $goA = Task::factory()->create(['project_id' => $project->id, 'title' => 'Go A']);
    $goB = Task::factory()->create(['project_id' => $project->id, 'title' => 'Go B']);

    $this->post("/oriel-projects/{$project->id}/tasks/bulk-destroy", [
        'mode' => 'explicit',
        'records' => [(string) $goA->id, (string) $goB->id],
    ])->assertRedirect();

    expect($project->tasks()->pluck('title')->all())->toBe(['Keep']);
});

it('bulk deletes every matching task in all mode, reading its own filter', function () {
    $project = taskSeedProject(0);
    $other = taskSeedProject(0);

    Task::factory()->create(['project_id' => $project->id, 'title' => 'Done one', 'done' => true]);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Done two', 'done' => true]);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Open one', 'done' => false]);
    $theirs = Task::factory()->create(['project_id' => $other->id, 'title' => 'Theirs', 'done' => true]);

    // The ride-along carries BOTH a bare filter and the nested one. Resolution
    // must read the nested namespace, so only the done tasks go.
    $this->post(
        "/oriel-projects/{$project->id}/tasks/bulk-destroy?filter%5Bdone%5D=0&tasks%5Bfilter%5D%5Bdone%5D=1",
        ['mode' => 'all', 'deselected' => []],
    )->assertRedirect();

    expect($project->tasks()->pluck('title')->all())->toBe(['Open one'])
        // ...and the boundary held: another project's done task is untouched.
        ->and(Task::find($theirs->id))->not->toBeNull();
});

it('subtracts the deselected keys in all mode', function () {
    $project = taskSeedProject(0);

    $a = Task::factory()->create(['project_id' => $project->id, 'title' => 'A']);
    $b = Task::factory()->create(['project_id' => $project->id, 'title' => 'B']);

    $this->post("/oriel-projects/{$project->id}/tasks/bulk-destroy", [
        'mode' => 'all',
        'deselected' => [(string) $b->id],
    ])->assertRedirect();

    expect($project->tasks()->pluck('title')->all())->toBe(['B'])
        ->and(Task::find($a->id))->toBeNull();
});

it('refuses a body that smuggles both modes together', function () {
    $project = taskSeedProject(2);

    $this->post("/oriel-projects/{$project->id}/tasks/bulk-destroy", [
        'mode' => 'all',
        'records' => ['1'],
    ])->assertSessionHasErrors('records');

    expect($project->tasks()->count())->toBe(2);
});

// R4: read-only on the view page, with its positive control.

it('renders the relation table read-only on the view page', function () {
    $project = taskSeedProject();

    $viewTables = taskPageTables("/oriel-projects/{$project->id}");
    $editTables = taskPageTables("/oriel-projects/{$project->id}/edit");

    $view = $viewTables[0]['props'];
    $edit = $editTables[0]['props'];

    // The suppression...
    expect($view)->not->toHaveKey('recordActions')
        ->and($view)->not->toHaveKey('toolbarActions')
        // ...beside its positive control, so "absent" cannot pass merely
        // because the actions are broken (the suppression doctrine).
        ->and($edit['recordActions'])->not->toBeEmpty()
        ->and($edit['toolbarActions'])->not->toBeEmpty()
        // Read-only leaves reading alone: same rows, same identity.
        ->and($view['queryStringIdentifier'])->toBe('tasks')
        ->and(array_column($view['rows'], 'title'))->toBe(array_column($edit['rows'], 'title'));
});
