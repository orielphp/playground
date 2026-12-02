<?php

use App\Enums\HR\TaskPriority;
use App\Enums\HR\TaskStatus;
use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Models\HR\Task;
use Oriel\Oriel\Page;

// The demo's tasks at the envelope layer: the list with its truncated titles, red overdue rows, groups and filters, the row menu each status draws and the routes behind it with their guards, the bulk actions, and the form whose Completed at follows the status.

/** @return array<string, mixed> The tasks table's props. */
function tasksTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/tasks'.$query)['envelope']['schema'], 'table')['props'];
}

/** @return array<string, Task> One task per status, created a minute apart, the backlog one newest. */
function tasksByStatus(): array
{
    return collect(TaskStatus::cases())->mapWithKeys(fn (TaskStatus $status, int $minute): array => [
        $status->value => Task::factory()->create(['status' => $status, 'title' => $status->getLabel().' task', 'created_at' => now()->subMinutes($minute), 'due_date' => null]),
    ])->all();
}

it('lists the demo\'s columns newest first, a long title cut with its tooltip, the assignee or Unassigned, each row opening its edit page', function () {
    $project = Project::factory()->create(['name' => 'Apollo']);
    $long = str_repeat('A long task title ', 4);
    Task::factory()->create(['project_id' => $project->id, 'title' => $long, 'assigned_to' => null, 'created_at' => now()->subDay()]);
    $short = Task::factory()->create(['project_id' => $project->id, 'title' => 'Short', 'assigned_to' => Employee::factory()->create(['name' => 'Ada'])->id]);

    $table = tasksTable();

    expect(array_column($table['columns'], 'key'))->toBe(['title', 'project.name', 'assignee.name', 'status', 'priority', 'estimated_hours', 'due_date'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => (bool) ($column['toggleable'] ?? false)), 'key'))->toBe(['assignee.name', 'estimated_hours', 'due_date'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => isset($column['visibleFrom'])), 'visibleFrom', 'key'))->toBe([])
        ->and(array_column($table['rows'], 'title'))->toBe(['Short', ['value' => $long, 'tooltip' => $long]])
        ->and(array_column($table['rows'], 'assignee.name'))->toBe(['Ada', null])
        ->and(collect($table['columns'])->firstWhere('key', 'assignee.name')['placeholder'])->toBe('Unassigned')
        ->and($table['rows'][0]['_url'])->toBe("/tasks/{$short->id}/edit")
        ->and(array_column($table['groupOptions'], 'label'))->toBe(['Project', 'Status', 'Priority', 'Assignee'])
        ->and(array_column($table['filters'], 'name'))->toBe(['status', 'priority', 'project', 'assignee'])
        ->and(hrLabels($table['toolbarActions']))->toBe(['Set status', 'Assign', 'Delete selected']);
});

it('tints only an open task past its due date red', function () {
    $overdue = Task::factory()->create(['status' => TaskStatus::InProgress, 'due_date' => now()->subDay()]);
    $done = Task::factory()->create(['status' => TaskStatus::Completed, 'due_date' => now()->subDay()]);
    $upcoming = Task::factory()->create(['status' => TaskStatus::Todo, 'due_date' => now()->addDay()]);

    $classes = collect(tasksTable()['rows'])->mapWithKeys(fn (array $row): array => [$row['_key'] => $row['_class'] ?? null]);

    expect($classes->all())->toEqual([(string) $upcoming->id => null, (string) $done->id => null, (string) $overdue->id => 'bg-destructive/10']);
});

it('draws the row menu each status draws', function () {
    tasksByStatus();

    $table = tasksTable();
    $hidden = array_combine(array_column($table['rows'], 'title'), array_map(fn (array $row): array => $row['_hiddenActions'] ?? [], $table['rows']));

    expect(hrLabels($table['recordActions'][0]['children']))->toBe(['Edit', 'Start', 'Send to review', 'Complete', 'Assign', 'Set priority', 'Replicate', 'Delete'])
        ->and($hidden)->toBe([
            'Backlog task' => ['send_to_review', 'complete'],
            'To Do task' => ['send_to_review', 'complete'],
            'In Progress task' => ['start'],
            'In Review task' => ['start', 'send_to_review'],
            'Completed task' => ['start', 'send_to_review', 'complete'],
            'Cancelled task' => ['start', 'send_to_review', 'complete'],
        ]);
});

it('moves a task along its workflow as the demo\'s closures, answering a task in the wrong status as a missing action', function () {
    $tasks = tasksByStatus();
    $toast = fn (string $title): Closure => fn (array $toasts): bool => end($toasts)['title'] === $title;

    $this->post("/tasks/_oriel/call/start/{$tasks['completed']->id}")->assertNotFound();
    $this->post("/tasks/_oriel/call/send_to_review/{$tasks['backlog']->id}")->assertNotFound();
    $this->post("/tasks/_oriel/call/complete/{$tasks['backlog']->id}")->assertNotFound();

    $this->post("/tasks/_oriel/call/start/{$tasks['backlog']->id}")->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Task started'));
    $this->post("/tasks/_oriel/call/send_to_review/{$tasks['backlog']->id}")->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Task sent to review'));
    $tasks['in_review']->update(['actual_hours' => 3]);
    expect(actionModalFill('/tasks', 'complete', $tasks['in_review']))->toBe(['actual_hours' => '3.0']);
    $this->post("/tasks/_oriel/call/complete/{$tasks['in_review']->id}", ['actual_hours' => '-1'])->assertSessionHasErrors('actual_hours');
    $this->post("/tasks/_oriel/call/complete/{$tasks['in_review']->id}", ['actual_hours' => '4.5'])->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Task completed'));

    expect($tasks['backlog']->fresh()->status)->toBe(TaskStatus::InReview)
        ->and($tasks['in_review']->fresh()->only(['status', 'actual_hours']))->toEqual(['status' => TaskStatus::Completed, 'actual_hours' => '4.5'])
        ->and($tasks['in_review']->fresh()->completed_at)->not->toBeNull();
});

it('completes a task whose request leaves out actual_hours or posts it empty, keeping the hours it has', function () {
    $tasks = tasksByStatus();
    $tasks['in_review']->update(['actual_hours' => 3]);

    $this->post("/tasks/_oriel/call/complete/{$tasks['in_review']->id}")->assertRedirect();

    expect($tasks['in_review']->fresh()->only(['status', 'actual_hours']))->toEqual(['status' => TaskStatus::Completed, 'actual_hours' => '3.0']);

    $tasks['in_progress']->update(['actual_hours' => 3]);
    $this->post("/tasks/_oriel/call/complete/{$tasks['in_progress']->id}", ['actual_hours' => ''])->assertRedirect();

    expect($tasks['in_progress']->fresh()->only(['status', 'actual_hours']))->toEqual(['status' => TaskStatus::Completed, 'actual_hours' => '3.0']);
});

it('assigns, sets the priority and replicates a task, the last two as the demo\'s closures, and refuses a deleted employee', function () {
    $task = Task::factory()->create(['title' => 'Write docs', 'status' => TaskStatus::Completed, 'completed_at' => now(), 'actual_hours' => 2, 'priority' => TaskPriority::Low]);
    $ada = Employee::factory()->create();
    $gone = Employee::factory()->create(['deleted_at' => now()]);

    $this->post("/tasks/_oriel/call/assign/{$task->id}", ['assigned_to' => $gone->id])->assertSessionHasErrors('assigned_to');
    $this->post("/tasks/_oriel/call/assign/{$task->id}", ['assigned_to' => $ada->id])->assertRedirect();
    $this->post("/tasks/_oriel/call/set_priority/{$task->id}", ['priority' => 'nonsense'])->assertSessionHasErrors('priority');
    $this->post("/tasks/_oriel/call/set_priority/{$task->id}", ['priority' => 'critical'])->assertRedirect();
    $this->post("/tasks/_oriel/call/replicate/{$task->id}")->assertRedirect();

    $copy = Task::query()->whereKeyNot($task->id)->sole();
    expect($task->fresh()->only(['assigned_to', 'priority']))->toEqual(['assigned_to' => $ada->id, 'priority' => TaskPriority::Critical])
        ->and($copy->only(['title', 'status', 'completed_at', 'actual_hours']))->toEqual(['title' => 'Write docs', 'status' => TaskStatus::Completed, 'completed_at' => null, 'actual_hours' => '0.0']);
});

it('sets the status of the selection in bulk as the demo\'s closure, its assignee, and deletes it', function () {
    [$a, $b] = Task::factory()->count(2)->create(['status' => TaskStatus::Backlog]);
    $ada = Employee::factory()->create();

    $this->post('/tasks/_oriel/call/set_status?bulk=1', ['mode' => 'explicit', 'records' => [(string) $a->id], 'status' => 'in_progress'])->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Updated 1 tasks to In Progress');
    $this->post('/tasks/_oriel/call/assign?bulk=1', ['mode' => 'all', 'assigned_to' => $ada->id])->assertRedirect();

    expect([$a->fresh()->status, $b->fresh()->status])->toBe([TaskStatus::InProgress, TaskStatus::Backlog])
        ->and(Task::query()->pluck('assigned_to')->unique()->all())->toBe([$ada->id]);

    $this->post('/tasks/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $b->id]])->assertRedirect();
    expect(Task::query()->pluck('id')->all())->toBe([$a->id]);
});

it('runs a project\'s tasks manager\'s actions on its page\'s call route, over that project\'s tasks only', function (string $page) {
    $project = Project::factory()->create();
    $mine = Task::factory()->create(['project_id' => $project->id, 'status' => TaskStatus::Backlog]);
    $other = Task::factory()->create(['status' => TaskStatus::Backlog]);
    $base = $page === 'edit' ? "/projects/{$project->id}/edit" : "/projects/{$project->id}";

    $this->post("{$base}/_oriel/call/start/{$other->id}?region=tasks")->assertNotFound();
    $this->post("{$base}/_oriel/call/start/{$mine->id}?region=tasks")->assertRedirect();
    $this->post("{$base}/_oriel/call/set_status?bulk=1&region=tasks", ['mode' => 'all', 'status' => 'cancelled'])->assertRedirect();
    $ada = Employee::factory()->create();
    $this->post("{$base}/_oriel/call/assign?bulk=1&region=tasks", ['mode' => 'all', 'assigned_to' => $ada->id])->assertRedirect();

    expect([$mine->fresh()->status, $other->fresh()->status])->toBe([TaskStatus::Cancelled, TaskStatus::Backlog])
        ->and([$mine->fresh()->assigned_to, $other->fresh()->assigned_to])->toBe([$ada->id, $other->assigned_to]);
})->with(['edit', 'view']);

it('draws Completed at only while the status is Completed, live, with Backlog and Medium as the defaults', function () {
    $schema = shopProps('/tasks/create')['envelope']['schema'];
    $react = fn (string $status): array => $this->postJson('/tasks/create/_oriel/reactive', [
        Page::REACTIVE_KEY => ['state' => ['status' => $status], 'updated' => 'status', Page::REACTIVE_FORM_KEY => '/tasks'],
    ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');

    expect(shopFieldNames($schema))->toBe(['title', 'project_id', 'assigned_to', 'status', 'priority', 'estimated_hours', 'due_date', 'description', 'labels'])
        ->and(findFirstNodeNamed($schema, 'toggle-buttons', 'status')['props']['default'])->toBe('backlog')
        ->and(findFirstNodeNamed($schema, 'radio', 'priority')['props'])->toMatchArray(['default' => 'medium', 'inline' => true])
        ->and(findFirstNodeNamed($schema, 'checkbox-list', 'labels')['props']['columns'])->toBe(4)
        ->and(shopFieldNames($react('completed')))->toContain('completed_at')
        ->and(shopFieldNames($react('in_progress')))->not->toContain('completed_at');
});

it('creates and updates a task, refusing a project the form does not offer and keeping Completed at only for a completed task', function () {
    $project = Project::factory()->create();
    $trashed = Project::factory()->create(['deleted_at' => now()]);
    $valid = ['title' => 'Ship it', 'project_id' => $project->id, 'status' => 'in_progress', 'priority' => 'high', 'labels' => ['bug', 'urgent'], 'completed_at' => '2026-11-20 10:00:00'];

    $this->post('/tasks', [...$valid, 'project_id' => $trashed->id])->assertSessionHasErrors('project_id');
    $this->post('/tasks', [...$valid, 'labels' => ['nonsense']])->assertSessionHasErrors('labels.0');
    $this->post('/tasks', $valid)->assertSessionHasNoErrors()->assertRedirect();

    $task = Task::query()->sole();
    expect($task->only(['title', 'status', 'labels', 'completed_at']))->toEqual(['title' => 'Ship it', 'status' => TaskStatus::InProgress, 'labels' => ['bug', 'urgent'], 'completed_at' => null]);

    $this->put("/tasks/{$task->id}", [...$valid, 'status' => 'completed'])->assertSessionHasNoErrors();
    expect($task->fresh()->completed_at?->toDateTimeString())->toBe('2026-11-20 10:00:00');
});

it('has no view page and draws only Delete in the edit page\'s header', function () {
    $task = Task::factory()->create(['title' => 'Ship it']);

    $this->get("/tasks/{$task->id}")->assertMethodNotAllowed();
    expect(hrLabels(shopHeaderActions("/tasks/{$task->id}/edit")))->toBe(['Delete'])
        ->and(json_encode(shopProps("/tasks/{$task->id}/edit")['envelope']))->toContain('Task Details');
});

it('refuses a task for an assignee the form would not offer', function () {
    $project = Project::factory()->create();
    $valid = ['title' => 'Ship it', 'project_id' => $project->id, 'status' => 'backlog', 'priority' => 'high'];

    $this->post('/tasks', [...$valid, 'assigned_to' => Employee::factory()->create(['deleted_at' => now()])->id])->assertSessionHasErrors('assigned_to');
    $this->post("/projects/{$project->id}/tasks", [...$valid, 'assigned_to' => Employee::factory()->create(['deleted_at' => now()])->id])->assertSessionHasErrors('assigned_to');
    expect(Task::query()->count())->toBe(0);

    $this->post('/tasks', [...$valid, 'assigned_to' => Employee::factory()->create()->id])->assertSessionHasNoErrors();
    expect(Task::query()->count())->toBe(1);
});

it('titles a status or priority group by the enum\'s label', function () {
    Task::factory()->create(['status' => TaskStatus::InProgress, 'priority' => TaskPriority::Critical]);

    expect(json_encode(shopProps('/tasks?group=status')['envelope']))->toContain('Status: In Progress')->not->toContain('Status: in_progress')
        ->and(json_encode(shopProps('/tasks?group=priority')['envelope']))->toContain('Priority: Critical')->not->toContain('Priority: critical');
});
