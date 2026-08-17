<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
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

/**
 * Every table node a screen serves, in order: the envelope's own, then each
 * region's.
 *
 * Widened for ADR-0039, and only the LOCATOR was widened. A region's content
 * travels in the sibling `regions` prop rather than inside the envelope, so a
 * search of the envelope alone stopped finding the relation table the moment it
 * became a region. Every assertion below is unchanged; what a table's node
 * contains, and what each of these tests claims about it, is exactly what it was.
 *
 * @return list<array<string, mixed>> The table nodes on a screen, in order.
 */
function taskPageTables(string $url): array
{
    $captured = null;

    test()->get($url)
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props'];
        });

    $tables = taskFindNodes($captured['envelope']['schema'], 'table');

    foreach ($captured['regions'] ?? [] as $nodes) {
        foreach ($nodes as $node) {
            $tables = [...$tables, ...taskFindNodes($node, 'table')];
        }
    }

    return $tables;
}

/**
 * The asset version the Inertia middleware will compare against. Inertia::getVersion()
 * is empty until a request has been through the middleware, and an empty header
 * is a mismatch, which answers 409 rather than the partial being tested.
 */
function taskInertiaVersion(): string
{
    return (string) (new HandleInertiaRequests)->version(request());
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

    // Keyed by title rather than read positionally: the property under test is
    // the FORMATTING, and the row order is this table's own concern (it now
    // declares a fallback-chain default sort, ADR-0045). A positional assertion
    // here would fail on an ordering change that has nothing to do with dates.
    //
    // The key ORDER is sorted away before comparing, because `toBe()` on an
    // associative array is assertSame, which compares key order too — so the
    // "keyed by title" mitigation above was vacuous and the test was positional
    // in fact while claiming not to be. It stayed green only while the wall
    // clock sat before the hardcoded due date: this table sorts on
    // `coalesce(due_date, created_at)` ascending, so an undated row sorts by
    // the moment it was created, and on 2026-08-17 the dated row overtook it.
    $formatted = array_column($rows, 'due_date', 'title');
    ksort($formatted);

    expect($formatted)->toBe(['Dated' => 'Aug 16, 2026', 'Undated' => '—']);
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

    // The edit page carries THREE relation tables (tasks, and the ADR-0047
    // collaborators/tags demos), because the projects table itself lives on
    // the index. Each one's own identity is what lets all three coexist with
    // any other table state on the URL.
    $identifiers = array_column(array_column($tables, 'props'), 'queryStringIdentifier');

    expect($tables)->toHaveCount(3)
        ->and($identifiers)->toEqualCanonicalizing(['tasks', 'collaborators', 'labels']);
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

    $tables = taskPageTables("/oriel-projects/{$project->id}/edit?tasks%5Bfilter%5D%5Bdone%5D%5Bvalue%5D=1");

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
        "/oriel-projects/{$project->id}/tasks/bulk-destroy?filter%5Bdone%5D%5Bvalue%5D=0&tasks%5Bfilter%5D%5Bdone%5D%5Bvalue%5D=1",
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

// ---------------------------------------------------------------------------
// ADR-0039: the tasks relation manager as a region.
// ---------------------------------------------------------------------------

it('serves the relation table in the regions prop, with only a placeholder in the envelope', function () {
    $project = taskSeedProject();

    $props = null;

    $this->get("/oriel-projects/{$project->id}/edit")
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

    // The envelope carries the placeholders and NOT the tables — one per
    // relation manager placed on this page (tasks, plus the ADR-0047
    // collaborators/tags demos)...
    $placeholders = taskFindNodes($props['envelope']['schema'], 'region');

    expect($placeholders)->toHaveCount(3)
        ->and(array_column(array_column($placeholders, 'props'), 'name'))
        ->toEqualCanonicalizing(['tasks', 'collaborators', 'labels'])
        ->and(taskFindNodes($props['envelope']['schema'], 'table'))->toBe([]);

    // ...and the region prop carries the table, keyed by the same name.
    expect($props['regions'])->toHaveKey('tasks')
        ->and($props['regions']['tasks'])->toHaveCount(1)
        ->and($props['regions']['tasks'][0]['type'])->toBe('table')
        ->and($props['regions']['tasks'][0]['props']['queryStringIdentifier'])->toBe('tasks');

    // The parent form is still in the envelope, which is what a region reload
    // then does NOT have to rebuild.
    expect(taskFindNodes($props['envelope']['schema'], 'form'))->toHaveCount(1);
});

it('returns the region and NOT the rest of the page on a scoped partial', function () {
    $project = taskSeedProject(8);

    $response = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => taskInertiaVersion(),
        'X-Inertia-Partial-Data' => 'regions.tasks',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->getJson("/oriel-projects/{$project->id}/edit?tasks[page]=2");

    $props = $response->assertOk()->json('props');

    // The region came back...
    expect($props)->toHaveKey('regions')
        ->and($props['regions'])->toHaveKey('tasks');

    // ...and the rest did not. THE assertion of this record: the envelope prop
    // is absent, so its closure never ran and content() never rebuilt the form.
    expect($props)->not->toHaveKey('envelope')
        ->and($props)->not->toHaveKey('title');

    // The shared bag still arrives, because it rides always() (ADR-0035 N2a).
    expect($props)->toHaveKey('oriel');
});

it('reads the region against its own namespaced state on a scoped partial', function () {
    // The positive control for the suppression above: the region is not merely
    // present, it is correct, and it honoured the page parameter on the URL.
    $project = taskSeedProject(0);

    foreach (range(1, 8) as $index) {
        Task::factory()->create([
            'project_id' => $project->id,
            'title' => sprintf('Task %02d', $index),
            'due_date' => null,
        ]);
    }

    $props = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => taskInertiaVersion(),
        'X-Inertia-Partial-Data' => 'regions.tasks',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->getJson("/oriel-projects/{$project->id}/edit?tasks[page]=2")
        ->assertOk()
        ->json('props');

    $rows = $props['regions']['tasks'][0]['props']['rows'];

    expect($rows)->toHaveCount(3)
        ->and($rows[0]['title'])->toBe('Task 06');
});

it('answers an inline task edit with a refresh effect for its own region', function () {
    // The ADR-0039 R5 consumer. The edit returns one cell, so the Completed
    // summary would be stale; the effect reloads the region that owns it.
    $project = taskSeedProject(0);
    $task = Task::factory()->create(['project_id' => $project->id, 'done' => false]);

    $body = $this->patchJson("/oriel-projects/{$project->id}/tasks/{$task->id}/cell", [
        'column' => 'done',
        'value' => true,
    ])->assertOk()->json();

    expect($task->refresh()->done)->toBeTrue()
        ->and($body)->toHaveKey('cell')
        ->and($body['oriel']['effects'][0]['type'])->toBe('refresh')
        ->and($body['oriel']['effects'][0]['region'])->toBe('tasks');
});

it('404s an inline edit of a task belonging to a different project', function () {
    // The ADR-0037 R1 security posture, extended to the new endpoint: parent
    // scoping is checked before the body is read at all.
    $project = taskSeedProject(0);
    $other = Project::factory()->create();
    $stranger = Task::factory()->create(['project_id' => $other->id, 'done' => false]);

    $this->patchJson("/oriel-projects/{$project->id}/tasks/{$stranger->id}/cell", [
        'column' => 'done',
        'value' => true,
    ])->assertNotFound();

    expect($stranger->refresh()->done)->toBeFalse();
});

it('refuses an inline edit of a column the tasks table never made editable', function () {
    $project = taskSeedProject(0);
    $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Untouched']);

    $this->patchJson("/oriel-projects/{$project->id}/tasks/{$task->id}/cell", [
        'column' => 'title',
        'value' => 'Rewritten',
    ])->assertStatus(422);

    expect($task->refresh()->title)->toBe('Untouched');
});

it('keeps the view page read-only, with no cell endpoint on the wire at all', function () {
    // Read-only means the write endpoint never reaches the client, not that a
    // control is disabled on arrival.
    $project = taskSeedProject(3);

    $tables = taskPageTables("/oriel-projects/{$project->id}");

    expect(collect($tables[0]['props']['columns'])->pluck('editable')->filter())->toBeEmpty()
        // The positive control: the SAME column on the edit page does carry one.
        ->and(
            collect(taskPageTables("/oriel-projects/{$project->id}/edit")[0]['props']['columns'])
                ->pluck('editable')
                ->filter()
        )->not->toBeEmpty();
});

/**
 * THE MEASUREMENT (ADR-0039 R6). One nested pagination, before and after.
 *
 * "Before" is the pre-region cost, reproduced exactly rather than approximated.
 * Until this record the table lived INSIDE the envelope, so a pagination click
 * fetched one prop containing the parent form and the table together; asking for
 * `envelope` AND `regions.tasks` in one partial rebuilds precisely that set of
 * work and precisely that payload. "After" is the region-scoped visit the same
 * click now makes.
 *
 * Measuring `only: ['envelope']` alone would flatter the result rather than
 * measure it: with the table already moved out to a region, that request no
 * longer builds the table at all, so it is not the old behaviour, it is a third
 * thing that does less than either.
 *
 * It asserts a direction, not a number, because a number would pin the demo's
 * seed data rather than the mechanism. The numbers themselves are reported in
 * the session record; the guard here is that the saving does not silently
 * reverse.
 */
it('costs strictly less to page the region than to reload the envelope', function () {
    $project = taskSeedProject(0);

    foreach (range(1, 8) as $index) {
        Task::factory()->create([
            'project_id' => $project->id,
            'title' => sprintf('Task %02d', $index),
            'due_date' => null,
        ]);
    }

    // ONE listener for the whole test. Registering it per measurement would leave
    // the first listener attached for the second, double-counting it and turning
    // a saving into an apparent regression.
    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    $measure = function (string $only) use ($project, &$queries): array {
        $queries = 0;

        $response = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => taskInertiaVersion(),
            'X-Inertia-Partial-Data' => $only,
            'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
        ])->getJson("/oriel-projects/{$project->id}/edit?tasks[page]=2")->assertOk();

        return ['queries' => $queries, 'bytes' => strlen($response->getContent())];
    };

    $before = $measure('envelope,regions.tasks');
    $after = $measure('regions.tasks');

    // Reported in the session record; asserted only as a direction here.
    fwrite(STDERR, sprintf(
        "\n[ADR-0039 MEASUREMENT] nested pagination: queries %d -> %d, payload bytes %d -> %d\n",
        $before['queries'],
        $after['queries'],
        $before['bytes'],
        $after['bytes'],
    ));

    expect($after['queries'])->toBeLessThan($before['queries'])
        ->and($after['bytes'])->toBeLessThan($before['bytes']);
});

// ORDERING (ADR-0045). This table's two demos of the vocabulary: a fallback
// chain as the declared default, and a per-column override on the Due header.
// The property under test is ROW ORDER (rule 11), read off the rendered rows.

/** @return list<string> The task titles, in the order the table produced them. */
function taskTitles(Project $project, string $query = ''): array
{
    return array_column(
        taskPageTables("/oriel-projects/{$project->id}/edit".$query)[0]['props']['rows'],
        'title',
    );
}

/** Three tasks whose due dates and ages deliberately disagree. */
function taskOrderingFixture(): Project
{
    $project = taskSeedProject(0);

    // "No due date" is the OLDEST, so a chain falling back to created_at places
    // it first while a plain due_date sort could only put it at one end.
    $rows = [
        ['No due date', '2026-01-01 09:00:00', null],
        ['Due later', '2026-06-01 09:00:00', '2026-09-01'],
        ['Due soon', '2026-06-02 09:00:00', '2026-08-01'],
    ];

    foreach ($rows as [$title, $createdAt, $dueDate]) {
        Task::factory()->create([
            'project_id' => $project->id,
            'title' => $title,
            'due_date' => $dueDate,
        ])->forceFill(['created_at' => $createdAt])->save();
    }

    return $project;
}

it('orders the tasks by the fallback chain, so an undated task sits by its age', function () {
    $project = taskOrderingFixture();

    // coalesce(due_date, created_at) ascending: the undated task falls back to
    // its 2026-01 creation and leads, then the two dated ones by due date. A
    // plain due_date sort could not place the undated row here at all.
    expect(taskTitles($project))->toBe(['No due date', 'Due soon', 'Due later']);
});

it('sends the undated task last when the reader sorts BY due date, either way', function () {
    // The per-column override. An undated task is not "earliest" and not
    // "latest", it is unscheduled, so it goes last whichever way the dates run.
    // The table is namespaced (ADR-0037), so its sort rides tasks[sort].
    $project = taskOrderingFixture();

    expect(taskTitles($project, '?tasks%5Bsort%5D=due_date'))
        ->toBe(['Due soon', 'Due later', 'No due date']);

    expect(taskTitles($project, '?tasks%5Bsort%5D=-due_date'))
        ->toBe(['Due later', 'Due soon', 'No due date']);
});

it('returns to the declared chain once the reader clears the sort', function () {
    // The round trip rule 11 asks for: the default is not a first-render
    // accident, it is what the table resolves whenever the request carries no
    // sort of its own.
    $project = taskOrderingFixture();

    $default = taskTitles($project);

    expect(taskTitles($project, '?tasks%5Bsort%5D=due_date'))->not->toBe($default)
        ->and(taskTitles($project, '?tasks%5Bsort%5D='))->toBe($default);
});

it('reports the clicked column on the wire, not the expression behind it', function () {
    $project = taskOrderingFixture();

    $props = taskPageTables("/oriel-projects/{$project->id}/edit?tasks%5Bsort%5D=-due_date")[0]['props'];

    expect($props['sort'])->toBe(['column' => 'due_date', 'direction' => 'desc']);
});

// ADR-0055 D2: "All" on the tasks table. Twelve tasks against a default page of
// five, so the page size is what decides the row count and a request that
// silently fell back to the default would return five rather than twelve.
it('serves every task on one page when the reader chooses all', function () {
    $project = taskSeedProject(12);

    $default = taskPageTables("/oriel-projects/{$project->id}/edit")[0]['props'];
    $all = taskPageTables("/oriel-projects/{$project->id}/edit?tasks%5Bper_page%5D=all")[0]['props'];

    expect($default['rows'])->toHaveCount(5)
        ->and($default['pagination']['lastPage'])->toBe(3)
        ->and($all['rows'])->toHaveCount(12)
        ->and($all['pagination']['perPage'])->toBe('all')
        ->and($all['pagination']['lastPage'])->toBe(1)
        ->and($all['pagination']['pageOptions'])->toBe([5, 10, 25, 'all']);
});

it('keeps all namespaced to the table that offered it', function () {
    // The ADR-0037 T1 bracket namespacing, exercised on the new option: an
    // UNNAMESPACED ?per_page=all must not reach the tasks table, whose state
    // lives under tasks[...]. Without the namespace the parameter is simply not
    // this table's, so it pages normally.
    $project = taskSeedProject(12);

    $props = taskPageTables("/oriel-projects/{$project->id}/edit?per_page=all")[0]['props'];

    expect($props['rows'])->toHaveCount(5)
        ->and($props['pagination']['perPage'])->toBe(5);
});
