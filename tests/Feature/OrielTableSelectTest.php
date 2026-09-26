<?php

use App\Models\Project;
use App\Models\Task;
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
