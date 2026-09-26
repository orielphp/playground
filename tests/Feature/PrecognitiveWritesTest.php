<?php

use App\Models\Project;
use App\Models\Task;

// A live field validates on blur with a Precognition request to its form's own write route. It
// is answered and never written: the project edit form's budget line kind is live, and so is
// nothing on the task modal, which is asked the same way a live field there would ask.

it('validates a live budget line kind on blur without saving the project', function (): void {
    $project = Project::factory()->create(['name' => 'Wire protocol', 'status' => 'active']);
    $body = ['name' => 'Renamed on blur', 'status' => 'active', 'budget_lines' => [['item' => 'Venue', 'kind' => 'material', 'amount' => '10']]];
    $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'budget_lines.0.kind'];

    $this->putJson("/oriel-projects/{$project->id}", $body, $headers)
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');
    $this->putJson("/oriel-projects/{$project->id}", ['budget_lines' => [['kind' => 'gift']]], $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['budget_lines.0.kind']);

    expect($project->fresh()->name)->toBe('Wire protocol');
});

it('validates a task modal field on blur without saving the task', function (): void {
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create(['title' => 'Draft']);

    $this->putJson("/oriel-projects/{$project->id}/tasks/{$task->id}", ['title' => 'Renamed on blur'], ['Precognition' => 'true', 'Precognition-Validate-Only' => 'title'])
        ->assertNoContent();

    expect($task->fresh()->title)->toBe('Draft');
});
