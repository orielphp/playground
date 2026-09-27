<?php

use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

/**
 * The modal table select through the application: the page draws the picker over a real table of
 * projects, and the save is a real POST whose validation is the picker's own rule.
 *
 * Helpers carry a `mts` prefix because Pest loads test files independently.
 *
 * @return array{0: Task, 1: Project, 2: Project}
 */
function mtsSeed(): array
{
    $home = Project::factory()->create(['name' => 'Home base']);
    $other = Project::factory()->create(['name' => 'Elsewhere']);
    $task = Task::factory()->create(['project_id' => $home->id, 'title' => 'Move me']);

    return [$task, $home, $other];
}

/** @return array<string, mixed>|null */
function mtsFind(array $node, callable $match): ?array
{
    if ($match($node)) {
        return $node;
    }

    foreach ($node as $value) {
        $found = is_array($value) ? mtsFind($value, $match) : null;

        if ($found !== null) {
            return $found;
        }
    }

    return null;
}

it('draws the task\'s project as the picker\'s value, its table withheld until the modal opens', function (): void {
    [, $home] = mtsSeed();

    $props = null;

    $this->get('/oriel-table-select')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

    $picker = mtsFind($props['envelope'], fn (array $node): bool => ($node['props']['name'] ?? null) === 'project_id');
    $table = mtsFind($picker, fn (array $node): bool => ($node['type'] ?? null) === 'table');

    expect($picker['type'])->toBe('select')
        ->and($picker['props']['selectedOptions'])->toBe([['value' => $home->id, 'label' => 'Home base']])
        ->and($table['props']['withheld'] ?? null)->toBe('load')
        ->and($table['props'])->not->toHaveKey('rows');
});

it('saves the picked project', function (): void {
    [$task, , $other] = mtsSeed();

    $this->post('/oriel-table-select', ['project_id' => (string) $other->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($task->fresh()?->project_id)->toBe($other->id);
});

it('refuses a forged project and a trashed one, beside a live one it saves', function (): void {
    [$task, $home, $other] = mtsSeed();
    $trashed = Project::factory()->create(['name' => 'Gone']);
    $trashed->delete();

    $this->post('/oriel-table-select', ['project_id' => '999999'])->assertSessionHasErrors('project_id');
    $this->post('/oriel-table-select', ['project_id' => (string) $trashed->id])->assertSessionHasErrors('project_id');

    expect($task->fresh()?->project_id)->toBe($home->id);

    $this->post('/oriel-table-select', ['project_id' => (string) $other->id])->assertSessionHasNoErrors();

    expect($task->fresh()?->project_id)->toBe($other->id);
});

it('refuses an empty pick, since the field is required', function (): void {
    [$task, $home] = mtsSeed();

    $this->post('/oriel-table-select', ['project_id' => ''])->assertSessionHasErrors('project_id');

    expect($task->fresh()?->project_id)->toBe($home->id);
});

// ---- the sync fields beside the picker ----

/** @return array{0: Task, 1: Project, 2: list<Label>, 3: list<User>} */
function mtsSyncSeed(): array
{
    [$task, $home, $other] = mtsSeed();
    $labels = array_map(fn (string $name): Label => Label::create(['name' => $name]), ['Backend', 'Design', 'Urgent']);
    $users = User::factory()->count(3)->sequence(['name' => 'Ada'], ['name' => 'Grace'], ['name' => 'Alan'])->create()->all();

    $task->labels()->attach($labels[0]->id, ['note' => 'kept']);
    $home->labels()->attach($labels[1]->id);
    $other->collaborators()->attach($users[0]->id, ['role' => 'editor']);
    $other->labels()->attach($labels[2]->id);

    return [$task, $other, $labels, $users];
}

it('draws the task\'s labels select and the project\'s picker and checkbox list filled from their relations', function (): void {
    [, , $labels, $users] = mtsSyncSeed();

    $props = null;

    $this->get('/oriel-table-select')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    $select = mtsFind($props['envelope'], fn (array $node): bool => ($node['props']['name'] ?? null) === 'labels' && $node['type'] === 'select');
    $picker = mtsFind($props['envelope'], fn (array $node): bool => ($node['props']['name'] ?? null) === 'collaborators');
    $list = mtsFind($props['envelope'], fn (array $node): bool => ($node['props']['name'] ?? null) === 'labels' && $node['type'] === 'checkbox-list');

    expect($select['props'])->toMatchArray(['multiple' => true, 'default' => [$labels[0]->id]])
        ->and($picker['props'])->toMatchArray(['multiple' => true, 'badge' => true, 'default' => [$users[0]->id]])
        ->and($picker['props']['selectedOptions'])->toBe([['value' => $users[0]->id, 'label' => 'Ada']])
        ->and($list['props']['default'])->toBe([$labels[2]->id])
        ->and((array) $list['props']['descriptions'])->toBe([$labels[0]->id => 'Used once', $labels[1]->id => 'Used once', $labels[2]->id => 'Used once']);
});

it('syncs the task\'s labels, leaving a project\'s rows for the same label alone', function (): void {
    [$task, , $labels] = mtsSyncSeed();

    $this->post('/oriel-table-select', ['project_id' => (string) $task->project_id, 'labels' => [(string) $labels[1]->id]])->assertSessionHasNoErrors();

    expect($task->labels()->pluck('labels.id')->all())->toBe([$labels[1]->id])
        ->and(DB::table('labelables')->where('labelable_type', Project::class)->where('label_id', $labels[1]->id)->count())->toBe(1);
});

it('syncs the project\'s collaborators with their pivot role and its labels, and refuses a forged key', function (): void {
    [, $project, $labels, $users] = mtsSyncSeed();

    $this->post('/oriel-table-select/project', ['collaborators' => [$users[1]->id, $users[2]->id], 'labels' => [$labels[0]->id]])->assertSessionHasNoErrors();

    expect(DB::table('project_user')->where('project_id', $project->id)->orderBy('user_id')->pluck('role', 'user_id')->all())->toBe([$users[1]->id => 'viewer', $users[2]->id => 'viewer'])
        ->and($project->labels()->pluck('labels.id')->all())->toBe([$labels[0]->id]);

    $this->post('/oriel-table-select/project', ['collaborators' => [$users[1]->id, 999999], 'labels' => []])->assertSessionHasErrors('collaborators');
    $this->post('/oriel-table-select/project', ['collaborators' => [], 'labels' => [999999]])->assertSessionHasErrors('labels');

    expect(DB::table('project_user')->where('project_id', $project->id)->count())->toBe(2)
        ->and($project->labels()->count())->toBe(1);
});

it('refuses more collaborators than maxItems() allows', function (): void {
    [, $project] = mtsSyncSeed();
    $many = User::factory()->count(7)->create()->modelKeys();

    $this->post('/oriel-table-select/project', ['collaborators' => $many])->assertSessionHasErrors('collaborators');

    expect(DB::table('project_user')->where('project_id', $project->id)->count())->toBe(1);
});
