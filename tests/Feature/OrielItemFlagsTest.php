<?php

use App\Models\Project;
use App\Models\Task;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Schema\Components\Fields\Repeater;

/**
 * The item-container flags through the application: the demo page's wire, and the locked page,
 * where a relationship-backed repeater's addable(false) and deletable(false) hold at the server.
 * Rows are read back through the relation, never out of the payload just sent.
 *
 * Helpers carry a `flags` prefix because Pest loads test files independently.
 *
 * @return array{0: Project, 1: Task, 2: Task, 3: Task}
 */
function flagsSeed(): array
{
    $project = Project::factory()->create(['name' => 'Renderer audit']);

    return [
        $project,
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Alpha', 'position' => 10]),
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Beta', 'position' => 20]),
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Gamma', 'position' => 30]),
    ];
}

/** Every repeater and builder node in the page's envelope, keyed by field name. */
function flagsNodes(array $node, array &$into = []): array
{
    if (in_array($node['type'] ?? null, ['repeater', 'builder'], true)) {
        $into[$node['props']['name']] = $node['props'];
    }

    foreach ($node['children'] ?? [] as $child) {
        flagsNodes($child, $into);
    }

    foreach ($node['slots'] ?? [] as $region) {
        foreach ($region as $child) {
            flagsNodes($child, $into);
        }
    }

    return $into;
}

it('serves each flag state on the demo page', function (): void {
    $captured = null;

    $this->get('/oriel-item-flags')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props'];
        });

    $fields = flagsNodes($captured['envelope']['schema']);

    expect($fields['roster'])->toMatchArray([
        'reorderableWithButtons' => true,
        'reorderableWithDragAndDrop' => false,
        'addable' => false,
        'deletable' => false,
    ])
        ->and($fields['pinned']['reorderable'])->toBeFalse()
        ->and($fields['agenda'])->not->toHaveKey('reorderable')
        ->and($fields['page']['blockIcons'])->toBeTrue()
        ->and($fields['frozen'])->toMatchArray(['addable' => false, 'deletable' => false, 'reorderable' => false]);
});

it('saves a reorder on the locked page', function (): void {
    [$project, $a, $b, $c] = flagsSeed();

    $this->post('/oriel-locked-tasks', ['tasks' => [
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
    ]])->assertRedirect();

    expect($project->tasks()->orderBy('position')->pluck('title')->all())->toBe(['Gamma', 'Alpha', 'Beta']);
});

it('refuses a task added on the locked page and writes nothing', function (): void {
    [$project, $a, $b, $c] = flagsSeed();

    $this->post('/oriel-locked-tasks', ['tasks' => [
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
        ['title' => 'Smuggled in'],
    ]])->assertSessionHasErrors(['tasks' => 'Items cannot be added to this list.']);

    expect($project->tasks()->pluck('title')->sort()->values()->all())->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('refuses a task dropped on the locked page and deletes nothing', function (): void {
    [$project, $a, $b] = flagsSeed();

    $this->post('/oriel-locked-tasks', ['tasks' => [
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
    ]])->assertSessionHasErrors(['tasks' => 'Items cannot be removed from this list.']);

    expect($project->tasks()->count())->toBe(3);
});

it('lets the relationship page, which declares neither flag, add and remove through the same boundary', function (): void {
    [$project, $a] = flagsSeed();

    $this->post('/oriel-relationship', ['tasks' => [
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        ['title' => 'Delta'],
    ]])->assertRedirect()->assertSessionHasNoErrors();

    expect($project->tasks()->pluck('title')->sort()->values()->all())->toBe(['Alpha', 'Delta']);
});

it('serves the locked page with buttons to reorder and none to add or remove, and saves the order they make', function (): void {
    [$project, $a, $b, $c] = flagsSeed();

    $tasks = flagsNodes(shopProps('/oriel-locked-tasks')['envelope']['schema'])['tasks'];

    expect($tasks)->toMatchArray(['reorderableWithButtons' => true, 'addable' => false, 'deletable' => false]);

    // The first row moved down one place, as its Move down button posts it.
    $this->from('/oriel-locked-tasks')->post('/oriel-locked-tasks', ['tasks' => [
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
    ]])->assertRedirect('/oriel-locked-tasks')->assertSessionHas('oriel::notifications', fn (array $n): bool => count($n) === 1 && $n[0]['title'] === 'Order saved' && $n[0]['status'] === 'success');

    expect($project->tasks()->orderBy('position')->pluck('title')->all())->toBe(['Beta', 'Alpha', 'Gamma']);
});
