<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * The three table completions end to end: the header region (ADR-0044 H1), the
 * selection reconciliation (ADR-0026 D4 as executed), and the repeatable's
 * table presentation (ADR-0036 amendment 2026-07-29).
 *
 * Helpers carry a `completions` prefix because Pest loads test files
 * independently and a helper defined in a sibling file is not available here.
 */

/**
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function completionsFindNodes(array $node, string $type): array
{
    $found = ($node['type'] ?? null) === $type ? [$node] : [];

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = [...$found, ...completionsFindNodes($child, $type)];
        }
    }

    return $found;
}

/**
 * Every node of a type a screen serves, envelope and regions alike (ADR-0039:
 * a region's content travels in the sibling `regions` prop, so an
 * envelope-only search never sees a relation manager's table).
 *
 * @return list<array<string, mixed>>
 */
function completionsPageNodes(string $url, string $type): array
{
    $captured = null;

    test()->get($url)
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props'];
        });

    $nodes = completionsFindNodes($captured['envelope']['schema'], $type);

    foreach ($captured['regions'] ?? [] as $regionNodes) {
        foreach ($regionNodes as $node) {
            $nodes = [...$nodes, ...completionsFindNodes($node, $type)];
        }
    }

    return $nodes;
}

function completionsProject(): Project
{
    return Project::factory()->create([
        'checklist' => [
            'meta' => ['Owner' => 'Ada'],
            'items' => [
                ['label' => 'Draft the brief', 'state' => 'Done'],
                ['label' => 'Review', 'state' => 'In progress'],
            ],
        ],
    ]);
}

// ADR-0044 H1: the header region on the wire.

it('serves the header region on the users table, with both action shapes', function () {
    $table = completionsPageNodes('/oriel-users', 'table')[0];

    expect($table['props']['heading'])->toBe('Workspace members')
        ->and($table['props']['description'])->toBe('Everyone who can sign in, with their role and status.')
        ->and($table['props']['headerActions'])->toHaveCount(2)
        ->and($table['props']['headerActions'][0]['type'])->toBe('action')
        ->and($table['props']['headerActions'][0]['props']['label'])->toBe('Invite member')
        ->and($table['props']['headerActions'][1]['type'])->toBe('action-group')
        ->and($table['props']['headerActions'][1]['props']['label'])->toBe('Workspace');
});

it('keeps the two action slots distinct on the wire', function () {
    // The distinction an author has to know. A header action is never in the
    // toolbar list and vice versa, and the bulk actions are all on the toolbar
    // side, which is the rule the core enforces at construction.
    $table = completionsPageNodes('/oriel-users', 'table')[0];

    $headerLabels = array_column(array_column($table['props']['headerActions'], 'props'), 'label');
    $toolbarTypes = array_column($table['props']['toolbarActions'], 'type');

    expect($headerLabels)->not->toContain('New user')
        ->and($toolbarTypes)->toContain('bulk-action')
        ->and(array_column($table['props']['headerActions'], 'type'))->not->toContain('bulk-action');
});

it('omits the header region entirely from a table that declares none', function () {
    // The positive control for the two assertions above: the same wire shape,
    // on a table that asked for nothing, carries none of it. The edit page
    // also carries the ADR-0047 collaborators/tags tables now, and both of
    // those DO declare a headerActions() attach action, so this scopes to the
    // one table on the page that still declares none: tasks.
    $project = completionsProject();

    $tasksTable = collect(completionsPageNodes("/oriel-projects/{$project->id}/edit", 'table'))
        ->first(fn (array $table): bool => ($table['props']['queryStringIdentifier'] ?? null) === 'tasks');

    expect($tasksTable['props'])->not->toHaveKey('heading')
        ->and($tasksTable['props'])->not->toHaveKey('description')
        ->and($tasksTable['props'])->not->toHaveKey('headerActions');
});

// ADR-0026 D4: the survivors, on the one bulk handler Oriel owns.

it('empties the selection after a bulk delete, which is the phantom-key case itself', function () {
    $project = completionsProject();

    $goA = Task::factory()->create(['project_id' => $project->id, 'title' => 'Go A']);
    $goB = Task::factory()->create(['project_id' => $project->id, 'title' => 'Go B']);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Keep']);

    $this->post("/oriel-projects/{$project->id}/tasks/bulk-destroy", [
        'mode' => 'explicit',
        'records' => [(string) $goA->id, (string) $goB->id],
    ])->assertRedirect();

    // Present and EMPTY, not absent. Absent reads as "leave the selection
    // alone", which after deleting the whole of it is exactly wrong, and is the
    // state the banner used to keep reporting.
    expect(session('oriel.selection.tasks'))->toBe(['mode' => 'explicit', 'records' => []])
        // The key is the TABLE's, so a second table on the same page cannot
        // read it.
        ->and(session('oriel.selection.projects'))->toBeNull();
});

it('puts the survivors on the relation table\'s own node, inside its region', function () {
    $project = completionsProject();

    $go = Task::factory()->create(['project_id' => $project->id, 'title' => 'Go']);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Keep']);

    $this->post("/oriel-projects/{$project->id}/tasks/bulk-destroy", [
        'mode' => 'explicit',
        'records' => [(string) $go->id],
    ])->assertRedirect();

    // The render that follows the redirect. The relation table lives in a
    // region (ADR-0039), so this is the region case too: the survivors need no
    // channel of their own, because they ride the table node the region already
    // carries.
    $tables = completionsPageNodes("/oriel-projects/{$project->id}/edit", 'table');
    $relation = array_values(array_filter(
        $tables,
        static fn (array $table): bool => ($table['props']['queryStringIdentifier'] ?? null) === 'tasks',
    ));

    expect($relation)->toHaveCount(1)
        ->and($relation[0]['props']['reconciledSelection'])->toBe(['mode' => 'explicit', 'records' => []]);
});

it('keeps the whole selection when the action changed nothing the table filters on', function () {
    // The positive control for every emptied-selection pin above: the same
    // mechanism, an action that leaves the rows in the matching set, and all
    // three keys come back. Without this, "the survivors are empty" would pass
    // just as happily on a reconciliation that always returns nothing.
    $users = User::factory()->count(3)->create(['role' => 'member']);
    $keys = $users->pluck('id')->map(strval(...))->all();

    $this->post('/oriel-users/bulk-change-role', [
        'role' => 'admin',
        'mode' => 'explicit',
        'records' => $keys,
    ])->assertRedirect();

    expect(session('oriel.selection.users'))->toBe(['mode' => 'explicit', 'records' => $keys]);
});

it('drops the keys the action moved out of the current filter (the D4 wrinkle)', function () {
    $users = User::factory()->count(3)->create(['role' => 'member']);
    $keys = $users->pluck('id')->map(strval(...))->all();

    // The reader is filtered to members and makes three of them admins. All
    // three still exist; none of them is on this table any more.
    $this->post('/oriel-users/bulk-change-role?filter%5Brole%5D%5Bvalues%5D%5B%5D=member', [
        'role' => 'admin',
        'mode' => 'explicit',
        'records' => $keys,
    ])->assertRedirect();

    expect(session('oriel.selection.users'))->toBe(['mode' => 'explicit', 'records' => []]);
});

it('drops a key the table would render no checkbox for (ADR-0040 S2)', function () {
    // The users table refuses the workspace owner, so a submitted key for a row
    // that is not selectable cannot survive even though the record exists and
    // matches every filter.
    $owner = User::factory()->create(['email' => 'owner@example.com', 'role' => 'admin']);
    $member = User::factory()->create(['role' => 'member']);

    $this->post('/oriel-users/bulk-change-role', [
        'role' => 'member',
        'mode' => 'explicit',
        'records' => [(string) $owner->id, (string) $member->id],
    ])->assertRedirect();

    expect(session('oriel.selection.users'))->toBe([
        'mode' => 'explicit',
        'records' => [(string) $member->id],
    ]);
});

it('prunes the deselected list in all mode instead of clearing the selection', function () {
    $project = completionsProject();

    $survives = Task::factory()->create(['project_id' => $project->id, 'title' => 'Survives']);
    $deleted = Task::factory()->create(['project_id' => $project->id, 'title' => 'Deleted']);

    // All mode with two exclusions. One is a key that does not exist at all,
    // which can never be re-included and therefore must not stay on a list that
    // would otherwise grow without bound.
    $this->post("/oriel-projects/{$project->id}/tasks/bulk-destroy", [
        'mode' => 'all',
        'deselected' => [(string) $survives->id, '99999'],
    ])->assertRedirect();

    expect(Task::find($deleted->id))->toBeNull()
        ->and(session('oriel.selection.tasks'))->toBe([
            'mode' => 'all',
            'deselected' => [(string) $survives->id],
        ]);
});

it('flashes nothing on a handler that never reconciles, which is the short-circuit', function () {
    // The deactivate demo route does no reconciliation, so nothing is flashed
    // and the client keeps what it holds. Paired with the pins above, which
    // prove the flash appears whenever a handler does reconcile.
    $users = User::factory()->count(2)->create(['role' => 'member']);

    $this->post('/oriel-users/bulk-deactivate', [
        'mode' => 'explicit',
        'records' => $users->pluck('id')->map(strval(...))->all(),
    ])->assertRedirect();

    expect(session('oriel.selection.users'))->toBeNull();
});

// ADR-0036 amendment: the repeatable's table presentation.

it('serves the checklist as a headed table on the view page', function () {
    $project = completionsProject();

    $repeatables = completionsPageNodes("/oriel-projects/{$project->id}", 'repeatable-entry');

    // ADR-0049 added two more repeatables over the same items, demonstrating the
    // grid()/contained() item layouts beside the table() one that replaces them,
    // so the headed table is no longer the only one on the page. Selecting it by
    // the presence of tableColumns rather than by position keeps this test about
    // the table rendering rather than about demo ordering.
    $table = collect($repeatables)->firstWhere(fn (array $node): bool => isset($node['props']['tableColumns']));

    expect($repeatables)->toHaveCount(3)
        ->and($table)->not->toBeNull()
        ->and($table['props']['tableColumns'])->toBe([
            ['label' => 'Step'],
            ['label' => 'Status', 'width' => '10rem'],
        ])
        // One column per child entry, which is the pairing the guard enforces,
        // and the rows are the same expanded stacks as ever.
        ->and($table['children'])->toHaveCount(2)
        ->and($table['children'][0]['children'])->toHaveCount(2);
});

it('keeps every checklist cell labelled, now that the labels are no longer suppressed', function () {
    // The narrow rendering has no heading row, so the child labels are what
    // name each cell there. Suppressing them, which is what this demo did
    // before table(), would leave the stacked rows unreadable.
    $project = completionsProject();

    $repeatable = completionsPageNodes("/oriel-projects/{$project->id}", 'repeatable-entry')[0];
    $firstRow = $repeatable['children'][0]['children'];

    expect(array_column(array_column($firstRow, 'props'), 'label'))->toBe(['Step', 'Status'])
        ->and($firstRow[0]['props'])->not->toHaveKey('hiddenLabel');
});
