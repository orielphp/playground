<?php

use App\Models\Project;
use App\Models\Task;
use App\Pages\OrielRelationshipPage;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Schema\Components\Fields\Repeater;

/**
 * The Repeater's relationship() end to end through the application, which is where the seam
 * actually closes: Oriel owns no submit, so the only proof that this capability works is a real
 * POST that a real controller turns into real rows.
 *
 * Every test traverses the real join: the rows are read back through `$project->tasks()`, never
 * out of the payload that was just sent.
 *
 * Helpers carry a `rel` prefix because Pest loads test files independently.
 */
function relProject(string $name = 'Renderer audit'): Project
{
    return Project::factory()->create(['name' => $name]);
}

/**
 * The demo's parent and a SECOND project whose tasks are distinguishable, which
 * is what makes the cross-parent claim assertable. Positions in tens, as
 * ProjectSeeder stamps them, so a permutation and a 1..N renumber differ.
 *
 * @return array{0: Project, 1: Project, 2: Task, 3: Task, 4: Task, 5: Task}
 */
function relSeed(): array
{
    // Created second: the page resolves the seeder's second project by creation order.
    $theirs = relProject('Somebody else');
    $ours = relProject();

    $a = Task::factory()->create(['project_id' => $ours->id, 'title' => 'Alpha', 'position' => 10]);
    $b = Task::factory()->create(['project_id' => $ours->id, 'title' => 'Beta', 'position' => 20]);
    $c = Task::factory()->create(['project_id' => $ours->id, 'title' => 'Gamma', 'position' => 30]);
    $foreign = Task::factory()->create(['project_id' => $theirs->id, 'title' => 'Not ours', 'position' => 10]);

    return [$ours, $theirs, $a, $b, $c, $foreign];
}

/** @return array<string, mixed> */
function relRow(?int $key, string $title): array
{
    return $key === null
        ? ['title' => $title]
        : [Repeater::RECORD_KEY => $key, 'title' => $title];
}

it('renders one item per task, each carrying its own record key', function (): void {
    [$ours, , $a, $b, $c] = relSeed();

    $captured = null;

    $this->get('/oriel-relationship')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props'];
        });

    $items = relFindNodes($captured['envelope']['schema'], 'repeater-item');

    // Three expanded items, in position order, each with the key of the task it
    // stands for. The template is a fourth repeater-item and carries NONE, which
    // is the create marker.
    $expanded = array_values(array_filter($items, fn (array $i): bool => isset($i['props']['recordKey'])));

    expect($expanded)->toHaveCount(3)
        ->and(array_column(array_column($expanded, 'props'), 'recordKey'))
        ->toBe([$a->id, $b->id, $c->id]);

    expect(count($items))->toBe(4);
});

/**
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function relFindNodes(array $node, string $type): array
{
    $found = ($node['type'] ?? null) === $type ? [$node] : [];

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = [...$found, ...relFindNodes($child, $type)];
        }
    }

    return $found;
}

it('updates the keyed, creates the keyless, deletes the absent, in one submit', function (): void {
    [$ours, $theirs, $a, $b, $c, $foreign] = relSeed();

    $this->post('/oriel-relationship', ['tasks' => [
        relRow($a->id, 'Alpha renamed'),
        relRow(null, 'Brand new'),
        relRow($c->id, 'Gamma'),
    ]])->assertRedirect();

    expect($ours->tasks()->orderBy('position')->pluck('title')->all())
        ->toBe(['Alpha renamed', 'Brand new', 'Gamma']);

    // Updated IN PLACE: the primary key survived, which is what the identity
    // exists to make possible and what delete-and-recreate would have destroyed.
    expect(Task::find($a->id)?->title)->toBe('Alpha renamed')
        ->and(Task::find($b->id))->toBeNull();

    // THE NON-WRITE: the other project is untouched, asserted at the row.
    expect($theirs->tasks()->count())->toBe(1)
        ->and($foreign->fresh()->title)->toBe('Not ours')
        ->and($foreign->fresh()->position)->toBe(10);
});

it('REFUSES WHOLE when a row claims another project\'s task, and writes nothing', function (): void {
    [$ours, $theirs, $a, , , $foreign] = relSeed();

    $this->from('/oriel-relationship')
        ->post('/oriel-relationship', ['tasks' => [
            relRow($a->id, 'Renamed'),
            relRow($foreign->id, 'Stolen'),
        ]])
        ->assertRedirect('/oriel-relationship')
        ->assertSessionHasErrors('tasks');

    // Nothing moved on EITHER side of the boundary. This is the assertion the
    // whole feature exists for, and it is at the rows rather than the response.
    expect($a->fresh()->title)->toBe('Alpha')
        ->and($ours->tasks()->count())->toBe(3)
        ->and($foreign->fresh()->title)->toBe('Not ours')
        ->and($foreign->fresh()->project_id)->toBe($theirs->id)
        ->and($theirs->tasks()->count())->toBe(1);
});

it('creates NO phantom row from a cross-parent claim, asserted at the rows alone', function (): void {
    [$ours, $theirs, $a, , , $foreign] = relSeed();

    // Deliberately asserts nothing about the response, so the damage stays visible even when the
    // refusal itself is what broke.
    //
    // With membership resolved against the model instead of the relation the claim is accepted, so
    // the two rows the submit did not name are deleted as absent and the foreign claim creates a
    // row here, leaving two rows where three stood. The refusal is what keeps all three.
    $this->post('/oriel-relationship', ['tasks' => [
        relRow($a->id, 'Renamed'),
        relRow($foreign->id, 'Stolen'),
    ]]);

    expect($ours->tasks()->count())->toBe(3)
        ->and($ours->tasks()->pluck('title')->all())->not->toContain('Stolen')
        ->and($theirs->tasks()->count())->toBe(1)
        ->and($foreign->fresh()->title)->toBe('Not ours');
});

it('accepts the identical submit once the foreign row is dropped, the refusal\'s positive control', function (): void {
    [$ours, , $a] = relSeed();

    $this->post('/oriel-relationship', ['tasks' => [relRow($a->id, 'Renamed')]])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($a->fresh()->title)->toBe('Renamed')
        ->and($ours->tasks()->count())->toBe(1);
});

it('permutes the positions the rows already hold rather than renumbering them', function (): void {
    [$ours, , $a, $b, $c] = relSeed();

    $this->post('/oriel-relationship', ['tasks' => [
        relRow($c->id, 'Gamma'),
        relRow($b->id, 'Beta'),
        relRow($a->id, 'Alpha'),
    ]])->assertRedirect();

    // The tens survive. A v5-style 1..N stamp would leave 1, 2, 3 here, and would silently rewrite
    // the sequence the table reorder shares.
    expect($ours->tasks()->orderBy('position')->pluck('title')->all())
        ->toBe(['Gamma', 'Beta', 'Alpha'])
        ->and($ours->tasks()->orderBy('position')->pluck('position')->all())
        ->toBe([10, 20, 30]);
});

it('rejects a row with no title before the boundary is ever consulted', function (): void {
    [$ours, , $a] = relSeed();

    $this->from('/oriel-relationship')
        ->post('/oriel-relationship', ['tasks' => [relRow($a->id, '')]])
        ->assertSessionHasErrors('tasks.0.title');

    expect($a->fresh()->title)->toBe('Alpha')
        ->and($ours->tasks()->count())->toBe(3);
});

it('carries the reserved key through validated(), because the ruleset names it', function (): void {
    [$ours, , $a] = relSeed();

    // The FormRequest contract this feature adds: without a rule for the reserved key, validated()
    // would strip every claim and each existing task would look like a create. Proven by outcome:
    // the task is updated, and no duplicate appears.
    $this->post('/oriel-relationship', ['tasks' => [relRow($a->id, 'Still one row')]])
        ->assertRedirect();

    expect($ours->tasks()->count())->toBe(1)
        ->and(Task::find($a->id)?->title)->toBe('Still one row');
});

it('empties the relation when the list is empty, and leaves the neighbour alone', function (): void {
    [$ours, $theirs] = relSeed();

    $this->post('/oriel-relationship', ['tasks' => []])->assertRedirect();

    expect($ours->tasks()->count())->toBe(0)
        ->and($theirs->tasks()->count())->toBe(1);
});

it('keeps serving the demo parent after a visitor renames it', function (): void {
    [$ours, , $a] = relSeed();

    $ours->update(['name' => 'Renderer audit (renamed)']);

    $this->get('/oriel-relationship')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('envelope.schema', fn ($schema) => str_contains(json_encode($schema), '"recordKey":'.$a->id)));
    $this->get('/oriel-locked-tasks')->assertOk();
});

it('validates the save against the one declaration the page renders', function (): void {
    relSeed();

    $captured = null;

    $this->get('/oriel-relationship')->assertInertia(function (AssertableInertia $page) use (&$captured): void {
        $captured = $page->toArray()['props'];
    });

    [$rendered] = relFindNodes($captured['envelope']['schema'], 'repeater');
    $declared = OrielRelationshipPage::repeater()->toNode();

    expect(Arr::only($rendered['props'], ['reorderable', 'cloneable', 'addActionLabel', 'maxItems']))
        ->toBe(Arr::only($declared['props'], ['reorderable', 'cloneable', 'addActionLabel', 'maxItems']))
        ->and($rendered['props']['cloneable'] ?? null)->toBeTrue();
});
