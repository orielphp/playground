<?php

use App\Models\Project;
use App\Models\Task;
use Inertia\Testing\AssertableInertia;

/**
 * ADR-0055 D4: the app-owned reorder endpoint, its refusals, and posture seven's
 * observable property, asserted against the DATABASE rather than against the
 * order a page happened to render.
 *
 * What this layer CANNOT prove is recorded rather than glossed: it runs inside
 * Laravel's CSRF testing exemption, so a token failure is invisible here and in
 * the browser suite alike. Standing rule 6 is why V3 also carries a live
 * verification against the running app.
 */
function reorderSeedProject(int $tasks = 4, string $name = 'Apollo'): Project
{
    $project = Project::factory()->create(['name' => $name]);

    foreach (range(1, $tasks) as $index) {
        Task::factory()->create([
            'project_id' => $project->id,
            'title' => sprintf('Task %02d', $index),
            'done' => $index % 2 === 0,
            'position' => $index * 10,
        ]);
    }

    return $project;
}

/** Every task's position for one project, keyed by title. */
function reorderPositions(Project $project): array
{
    return $project->tasks()->orderBy('id')->pluck('position', 'title')->all();
}

function reorderKeysByTitle(Project $project, array $titles): array
{
    $byTitle = $project->tasks()->pluck('id', 'title');

    return array_map(static fn (string $title): string => (string) $byTitle[$title], $titles);
}

it('permutes the held positions rather than renumbering them', function () {
    $project = reorderSeedProject();

    $this->patchJson(
        "/oriel-projects/{$project->id}/tasks/reorder",
        ['keys' => reorderKeysByTitle($project, ['Task 03', 'Task 01', 'Task 04', 'Task 02'])],
    )->assertOk();

    // The multiset 10, 20, 30, 40 is unchanged; only its assignment moved.
    expect(reorderPositions($project))->toBe([
        'Task 01' => 20,
        'Task 02' => 40,
        'Task 03' => 10,
        'Task 04' => 30,
    ]);
});

it('leaves the positions of rows the filter excluded exactly where they were', function () {
    // POSTURE SEVEN'S OBSERVABLE PROPERTY, and the reason the seed uses tens: had
    // it been 1..N, a permutation and v5's 1..N renumbering would be
    // indistinguishable and this assertion would pass on either.
    $project = reorderSeedProject();

    // The reader filtered to the two done tasks (02 and 04, at 20 and 40) and
    // reversed them.
    $this->patchJson(
        "/oriel-projects/{$project->id}/tasks/reorder?tasks%5Bfilter%5D%5Bdone%5D%5Bvalue%5D=1",
        ['keys' => reorderKeysByTitle($project, ['Task 04', 'Task 02'])],
    )->assertOk();

    expect(reorderPositions($project))->toBe([
        // Untouched: the reader never saw these two.
        'Task 01' => 10,
        'Task 02' => 40,
        'Task 03' => 30,
        'Task 04' => 20,
    ]);
});

it('refuses WHOLE with a 422 when the claim names a row the filter excludes', function () {
    $project = reorderSeedProject();
    $before = reorderPositions($project);

    // Task 01 is not done, so the done=1 view never showed it.
    $this->patchJson(
        "/oriel-projects/{$project->id}/tasks/reorder?tasks%5Bfilter%5D%5Bdone%5D%5Bvalue%5D=1",
        ['keys' => reorderKeysByTitle($project, ['Task 04', 'Task 01'])],
    )->assertStatus(422)->assertJsonPath('errors.keys.0', 'That new order names a row this table does not currently show.');

    // NO PARTIAL WRITE. Not one position moved.
    expect(reorderPositions($project))->toBe($before);
});

it('accepts that same pair once every key really is inside the view', function () {
    // The positive control for the refusal above: the suppression is only
    // meaningful if the endpoint accepts the legal form of the same request.
    $project = reorderSeedProject();

    $this->patchJson(
        "/oriel-projects/{$project->id}/tasks/reorder?tasks%5Bfilter%5D%5Bdone%5D%5Bvalue%5D=1",
        ['keys' => reorderKeysByTitle($project, ['Task 04', 'Task 02'])],
    )->assertOk();
});

it('refuses a task belonging to another project, which the parent scope never showed', function () {
    $ours = reorderSeedProject(2, 'Ours');
    $theirs = reorderSeedProject(2, 'Theirs');

    $theirBefore = reorderPositions($theirs);

    $keys = [...reorderKeysByTitle($ours, ['Task 01']), ...reorderKeysByTitle($theirs, ['Task 01'])];

    $this->patchJson("/oriel-projects/{$ours->id}/tasks/reorder", ['keys' => $keys])->assertStatus(422);

    expect(reorderPositions($theirs))->toBe($theirBefore);
});

it('refuses an empty claim and a duplicated key', function () {
    $project = reorderSeedProject();
    $before = reorderPositions($project);

    $this->patchJson("/oriel-projects/{$project->id}/tasks/reorder", ['keys' => []])->assertStatus(422);

    $duplicated = reorderKeysByTitle($project, ['Task 01', 'Task 02', 'Task 01']);
    $this->patchJson("/oriel-projects/{$project->id}/tasks/reorder", ['keys' => $duplicated])->assertStatus(422);

    expect(reorderPositions($project))->toBe($before);
});

it('normalises a never-populated column so the first drag lands', function () {
    $project = reorderSeedProject();
    $project->tasks()->update(['position' => null]);

    $this->patchJson(
        "/oriel-projects/{$project->id}/tasks/reorder",
        ['keys' => reorderKeysByTitle($project, ['Task 03', 'Task 01', 'Task 04', 'Task 02'])],
    )->assertOk();

    expect(reorderPositions($project))->toBe([
        'Task 01' => 2,
        'Task 02' => 4,
        'Task 03' => 1,
        'Task 04' => 3,
    ]);
});

it('answers with the region refresh, so the summary recomputes without a navigation', function () {
    $project = reorderSeedProject();

    $this->patchJson(
        "/oriel-projects/{$project->id}/tasks/reorder",
        ['keys' => reorderKeysByTitle($project, ['Task 02', 'Task 01', 'Task 03', 'Task 04'])],
    )
        ->assertOk()
        ->assertJsonPath('oriel.effects.0.type', 'refresh')
        ->assertJsonPath('oriel.effects.0.region', 'tasks');
});

/**
 * Every node of a given type in a wire tree, in document order. Prefixed because
 * Pest loads test files independently and a helper defined in a sibling file is
 * not available here, while an unprefixed one would collide with it.
 *
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function reorderFindNodes(array $node, string $type): array
{
    $found = ($node['type'] ?? null) === $type ? [$node] : [];

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = [...$found, ...reorderFindNodes($child, $type)];
        }
    }

    return $found;
}

/**
 * The reorder prop of the tasks table on a rendered page, or null when the table
 * carries none.
 *
 * It walks the REGIONS as well as the envelope, because the tasks table has been
 * a region since ADR-0039 and its node never travels inside the envelope. An
 * assertion that searched the envelope alone would report "no reorder prop" for
 * a table that carries one, which is the same trap the sibling file's locator
 * was widened for.
 *
 * @return array<string, mixed>|null
 */
function reorderPropOn(string $url): ?array
{
    $captured = null;

    test()->get($url)
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props'];
        });

    $tables = reorderFindNodes($captured['envelope']['schema'], 'table');

    foreach ($captured['regions'] ?? [] as $nodes) {
        foreach ($nodes as $node) {
            $tables = [...$tables, ...reorderFindNodes($node, 'table')];
        }
    }

    foreach ($tables as $table) {
        if (isset($table['props']['reorder'])) {
            return $table['props']['reorder'];
        }
    }

    return null;
}

it('offers the endpoint on the edit page and withholds it from the read-only view', function () {
    // Read-only means no write endpoint reaches the client at all, which is the
    // same suppression the `done` toggle already carries, with its own positive
    // control beside it.
    $project = reorderSeedProject();

    // The two icon keys arrive because this table dogfoods
    // reorderRecordsTriggerAction() (ADR-0071's amendment). They are asserted
    // here rather than tolerated: this is a whole-block comparison on purpose,
    // so a key appearing without anyone deciding to add it fails.
    expect(reorderPropOn("/oriel-projects/{$project->id}/edit"))->toBe([
        'url' => "/oriel-projects/{$project->id}/tasks/reorder",
        'method' => 'patch',
        'icon' => 'chevrons-up-down',
        'activeIcon' => 'circle-check',
    ]);

    expect(reorderPropOn("/oriel-projects/{$project->id}"))->toBeNull();
});

it('marks the mode active only when the reader asked for it, namespaced under the table', function () {
    $project = reorderSeedProject();

    // The namespaced form is the one that counts: an unnamespaced ?reordering=1
    // belongs to no table on this page and must not switch this one on.
    expect(reorderPropOn("/oriel-projects/{$project->id}/edit?tasks%5Breordering%5D=1"))
        ->toHaveKey('active', true);

    expect(reorderPropOn("/oriel-projects/{$project->id}/edit?reordering=1"))
        ->not->toHaveKey('active');
});
