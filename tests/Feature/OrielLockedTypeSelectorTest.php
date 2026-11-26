<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;

// The locked type picker's edit page for a task stored against a team. The client half (an
// embedded option list filters locally and sends no options request) is the renderer's
// tests/select-breadth.test.ts "makes no request once the round trip drops the url for an
// embedded type".

it('locks a stored team and embeds the teams on the record selector, with no options url', function () {
    $platform = Team::factory()->create(['name' => 'Platform']);
    Team::factory()->create(['name' => 'Design']);
    $task = Task::factory()->create([
        'project_id' => Project::factory()->create()->id,
        'assignable_type' => Team::class,
        'assignable_id' => $platform->id,
    ]);

    $fields = [];
    $walk = function (array $node) use (&$walk, &$fields): void {
        if (in_array($node['props']['name'] ?? null, ['assignable_type', 'assignable_id'], true)) {
            $fields[$node['props']['name']] = $node['props'];
        }

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            foreach ($children as $child) {
                $walk($child);
            }
        }
    };

    $walk(json_decode(json_encode($this->get("/oriel-tasks-locked/{$task->id}/edit")->assertOk()->viewData('page')['props']['envelope']['schema']), true));

    expect($fields['assignable_type'])->toMatchArray(['disabled' => true, 'default' => Team::class])
        ->and($fields['assignable_id'])->not->toHaveKey('optionsUrl')
        ->and($fields['assignable_id'])->not->toHaveKey('disabled')
        ->and($fields['assignable_id']['default'])->toBe($platform->id)
        ->and(array_column($fields['assignable_id']['options'], 'label'))->toBe(['Design', 'Platform']);
});
