<?php

use App\Enums\HR\ProjectStatus;
use App\Enums\HR\TaskStatus;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Models\HR\Timesheet;
use App\Models\Project as WorkProject;
use Oriel\Oriel\Page;

// The demo's projects at the envelope layer: the list with its stats and money sums, the status actions of each status and their guards on the list and the view page, the three tab form, the view page's two tabs, and the Tasks and Timesheets managers below the view (read only) and edit pages. Also the Projects group in the sidebar and in global search, apart from the Work group's older projects.

/** @return array<string, mixed> The projects table's props. */
function projectsTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/projects'.$query)['envelope']['schema'], 'table')['props'];
}

/** @return array<string, Project> One project per status, started a day apart, the planning one latest. */
function projectsByStatus(): array
{
    return collect(ProjectStatus::cases())->mapWithKeys(fn (ProjectStatus $status, int $day): array => [
        $status->value => Project::factory()->create(['status' => $status, 'name' => $status->getLabel().' project', 'start_date' => now()->subDays($day + 1)->toDateString()]),
    ])->all();
}

/** @return list<string> The action labels of a manager region's slot, a group's children included. */
function projectManagerLabels(array $props, string $relation, string $slot): array
{
    return collect($props['regions'][$relation][0]['props'][$slot] ?? [])
        ->flatMap(fn (array $action): array => $action['type'] === 'action-group' ? hrLabels($action['children']) : [$action['props']['label']])
        ->all();
}

it('builds the table once on the first paint, the stats reading its query only when drawn', function () {
    $departmentOptions = array_filter(queriesOn(queriesDuring(fn () => shopProps('/projects')), 'hr_departments'), fn (string $sql): bool => $sql === 'select "name", "id" from "hr_departments"');

    expect($departmentOptions)->toHaveCount(1);
});

it('lists the demo\'s columns latest start first, with the budget and spent summed, the progress past 100% and a row opening its view page', function () {
    $department = Department::factory()->create(['name' => 'Engineering']);
    $over = Project::factory()->create(['name' => 'Over', 'department_id' => $department->id, 'budget' => 1000, 'spent' => 400, 'estimated_hours' => 10, 'actual_hours' => 12, 'start_date' => '2026-10-01']);
    Project::factory()->create(['name' => 'Idle', 'department_id' => null, 'budget' => 500, 'spent' => 100, 'estimated_hours' => 0, 'actual_hours' => 0, 'start_date' => '2026-09-01']);

    $table = projectsTable();

    expect(array_column($table['columns'], 'key'))->toBe(['name', 'status', 'priority', 'department.name', 'budget', 'spent', 'progress', 'start_date', 'end_date'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => (bool) ($column['toggleable'] ?? false)), 'key'))->toBe(['department.name', 'start_date', 'end_date'])
        ->and(array_column($table['rows'], 'name'))->toBe(['Over', 'Idle'])
        ->and(array_column($table['rows'], 'progress'))->toBe([['value' => 120], ['value' => 0]])
        ->and(collect($table['columns'])->firstWhere('key', 'progress'))->toMatchArray(['type' => 'custom', 'component' => 'playground:progress-bar', 'align' => 'end'])
        ->and(array_column($table['rows'], 'department.name'))->toBe(['Engineering', null])
        ->and(collect($table['columns'])->firstWhere('key', 'department.name')['placeholder'])->toBe('No department')
        ->and($table['rows'][0]['_url'])->toBe("/projects/{$over->id}")
        ->and($table['summaries'])->toBe([['heading' => 'Total', 'values' => ['budget' => '$1,500.00', 'spent' => '$500.00']]])
        ->and(array_column($table['filters'], 'name'))->toBe(['status', 'priority', 'department', 'trashed'])
        ->and(hrLabels($table['toolbarActions']))->toBe(['Delete selected']);
});

it('draws the four stats over the filtered set, with no descriptions or charts', function () {
    Project::factory()->create(['status' => ProjectStatus::Active, 'budget' => 1000, 'spent' => 250, 'estimated_hours' => 10, 'actual_hours' => 5]);
    Project::factory()->create(['status' => ProjectStatus::Planning, 'budget' => 3000, 'spent' => 0, 'estimated_hours' => 10, 'actual_hours' => 0]);

    $stats = fn (string $query): array => collect($query === '' ? shopHeaderWidgets('/projects') : shopHeaderWidgetsAfterTableVisit('/projects'.$query))
        ->map(fn (array $stat): array => [$stat['props']['label'], $stat['props']['value'], isset($stat['props']['description']) || isset($stat['props']['chart'])])->all();

    expect($stats(''))->toBe([['Active Projects', 1, false], ['Total Budget', '$4,000', false], ['Total Spent', '$250', false], ['Avg Completion', '25%', false]])
        ->and($stats('?filter[status][value]=planning')[1])->toBe(['Total Budget', '$3,000', false]);
});

it('draws the row menu each status draws', function () {
    projectsByStatus();

    $table = projectsTable();
    $hidden = array_combine(array_column($table['rows'], 'name'), array_map(fn (array $row): array => $row['_hiddenActions'] ?? [], $table['rows']));

    expect(hrLabels($table['recordActions'][0]['children']))->toBe(['View', 'Edit', 'Change status', 'Put on hold', 'Resume', 'Complete', 'Delete'])
        ->and($hidden)->toBe([
            'Planning project' => ['put_on_hold', 'resume', 'complete'],
            'Active project' => ['resume'],
            'On Hold project' => ['put_on_hold'],
            'Completed project' => ['put_on_hold', 'resume', 'complete'],
            'Cancelled project' => ['put_on_hold', 'resume', 'complete'],
        ])
        // The icon takes the action's warning colour, the renderer's default for a modal icon.
        ->and($table['recordActions'][0]['children'][3]['props'])->toMatchArray(['color' => 'warning', 'modal' => ['heading' => 'Put Project On Hold', 'description' => 'This will pause all work on this project.', 'submitLabel' => 'Confirm', 'cancelLabel' => 'Cancel', 'icon' => 'triangle-alert']]);
});

it('puts on hold, resumes, completes and changes a project\'s status as the demo\'s closures, answering a project in the wrong status as a missing action', function (string $page) {
    $projects = projectsByStatus();
    $call = fn (string $action, Project $project): string => $page === 'row' ? "/projects/_oriel/call/{$action}/{$project->id}" : "/projects/{$project->id}/_oriel/call/{$action}";
    $toast = fn (string $title): Closure => fn (array $toasts): bool => end($toasts)['title'] === $title;

    $this->post($call('put_on_hold', $projects['planning']))->assertNotFound();
    $this->post($call('resume', $projects['active']))->assertNotFound();
    $this->post($call('complete', $projects['completed']))->assertNotFound();

    $this->post($call('put_on_hold', $projects['active']))->assertRedirect()->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Project put on hold' && end($toasts)['status'] === 'warning');
    $this->post($call('resume', $projects['active']))->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Project resumed'));
    $this->post($call('complete', $projects['on_hold']))->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Project completed'));
    // On the row the mount naming it fills the modal; on the view page the record is known, so the data rides the node.
    $fill = $page === 'row'
        ? actionModalFill('/projects', 'change_status', $projects['planning'])
        : collect(json_decode(json_encode(shopProps("/projects/{$projects['planning']->id}")), true))->dot()->filter(fn (mixed $value, string $path): bool => str_contains($path, 'modal.prefill.'))->all();
    expect(array_values($fill))->toBe(['planning']);
    $this->post($call('change_status', $projects['planning']), ['status' => 'nonsense'])->assertSessionHasErrors('status');
    $this->post($call('change_status', $projects['planning']), ['status' => 'cancelled'])->assertRedirect()->assertSessionMissing('oriel::notifications');

    expect($projects['active']->fresh()->status)->toBe(ProjectStatus::Active)
        ->and($projects['on_hold']->fresh()->status)->toBe(ProjectStatus::Completed)
        ->and($projects['on_hold']->fresh()->end_date->isToday())->toBeTrue()
        ->and($projects['planning']->fresh()->status)->toBe(ProjectStatus::Cancelled);
})->with(['row', 'view header']);

it('draws the form in Overview, Plan and Budget tabs, filling the slug from the name on create only', function () {
    $schema = shopProps('/projects/create')['envelope']['schema'];
    $react = fn (string $url): array => $this->postJson($url, [
        Page::REACTIVE_KEY => ['state' => ['name' => 'Moon Landing'], 'updated' => 'name', Page::REACTIVE_FORM_KEY => '/projects'],
    ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');
    $project = Project::factory()->create(['slug' => 'kept']);

    expect(array_map(fn (array $tab): string => $tab['props']['label'], findFirstNodeOfType($schema, 'tabs')['children']))->toBe(['Overview', 'Plan', 'Budget'])
        ->and(array_values(array_filter(shopFieldNames($schema), fn (string $name): bool => ! str_starts_with($name, 'plan.'))))->toBe(['name', 'slug', 'description', 'department_id', 'status', 'priority', 'color', 'start_date', 'end_date', 'plan', 'budget', 'spent', 'estimated_hours', 'actual_hours'])
        ->and(findFirstNodeNamed($schema, 'toggle-buttons', 'status')['props']['default'])->toBe('planning')
        ->and(json_encode(findFirstNodeNamed($schema, 'builder', 'plan')))->toContain('"Milestone"')->toContain('"Task group"')->toContain('"Checkpoint"')->toContain('"Add to plan"')
        ->and(findFirstNodeNamed($react('/projects/create/_oriel/reactive'), 'text-input', 'slug')['props']['default'])->toBe('moon-landing')
        ->and(findFirstNodeNamed($react("/projects/{$project->id}/edit/_oriel/reactive"), 'text-input', 'slug')['props']['default'] ?? null)->not->toBe('moon-landing');
});

it('creates a project with its plan, refusing a taken slug and an end before the start', function () {
    Project::factory()->create(['slug' => 'taken']);
    $valid = ['name' => 'Moon Landing', 'slug' => 'moon-landing', 'status' => 'planning', 'priority' => 'medium', 'start_date' => '2026-11-01', 'budget' => '1000', 'spent' => '0', 'estimated_hours' => '10', 'actual_hours' => '0', 'plan' => [['type' => 'milestone', 'data' => ['title' => 'Liftoff', 'target_date' => '2026-12-01']]]];

    $this->post('/projects', [...$valid, 'slug' => 'taken'])->assertSessionHasErrors('slug');
    $this->post('/projects', [...$valid, 'end_date' => '2026-10-01'])->assertSessionHasErrors('end_date');
    $this->post('/projects', $valid)->assertSessionHasNoErrors()->assertRedirect();

    expect(Project::query()->where('slug', 'moon-landing')->sole()->plan)->toBe([['type' => 'milestone', 'data' => ['title' => 'Liftoff', 'target_date' => '2026-12-01']]]);
});

it('draws the view page with the status actions its status draws, the Overview and Budget tabs and both managers read only', function () {
    $project = Project::factory()->create(['status' => ProjectStatus::Active, 'name' => 'Apollo', 'estimated_hours' => 1713.7]);
    Task::factory()->create(['project_id' => $project->id, 'status' => TaskStatus::InProgress]);
    Timesheet::factory()->count(2)->create(['project_id' => $project->id, 'hours' => 2, 'total_cost' => 100]);

    $props = shopProps("/projects/{$project->id}");
    $schema = json_encode($props['envelope']);

    expect(hrLabels(shopHeaderActions("/projects/{$project->id}")))->toBe(['Change status', 'Put on hold', 'Complete', 'Edit'])
        ->and($schema)->toContain('View Apollo')->toContain('"value":"1,713.7","suffix":" hours"')
        ->and(array_map(fn (array $tab): string => $tab['props']['label'], findFirstNodeOfType($props['envelope']['schema'], 'tabs')['children']))->toBe(['Overview', 'Budget'])
        ->and(projectManagerLabels($props, 'tasks', 'headerActions'))->toBe([])
        ->and(projectManagerLabels($props, 'tasks', 'recordActions'))->toBe(['Start', 'Send to review', 'Complete', 'Assign', 'Set priority'])
        ->and(projectManagerLabels($props, 'tasks', 'toolbarActions'))->toBe(['Set status', 'Assign'])
        ->and(projectManagerLabels($props, 'timesheets', 'recordActions'))->toBe([])
        ->and(shopManager("/projects/{$project->id}", 'timesheets')[0]['props']['summaries'])->toBe([['heading' => 'Total', 'values' => ['hours' => [['label' => 'Total hours', 'value' => '4']], 'total_cost' => [['label' => 'Total cost', 'value' => '$200.00']]]]]);
});

it('draws the edit page with View and Delete, the writable tasks manager grouped and filtered, and the read only timesheets', function () {
    $project = Project::factory()->create(['name' => 'Apollo']);
    Task::factory()->create(['project_id' => $project->id]);

    $props = shopProps("/projects/{$project->id}/edit");
    $tasks = $props['regions']['tasks'][0]['props'];

    expect(hrLabels(shopHeaderActions("/projects/{$project->id}/edit")))->toBe(['View', 'Delete'])
        ->and(shopHeaderActions("/projects/{$project->id}/edit")[1]['props']['modal']['heading'])->toBe('Delete Apollo')
        ->and(array_column($tasks['columns'], 'key'))->not->toContain('project.name')
        ->and(array_column($tasks['groupOptions'], 'label'))->toBe(['Status', 'Priority', 'Assignee'])
        ->and(array_column($tasks['filters'], 'name'))->toBe(['status', 'priority', 'assignee'])
        ->and(projectManagerLabels($props, 'tasks', 'headerActions'))->toBe(['New task'])
        ->and(projectManagerLabels($props, 'tasks', 'recordActions'))->toBe(['Edit', 'Start', 'Send to review', 'Complete', 'Assign', 'Set priority', 'Replicate', 'Delete'])
        ->and(projectManagerLabels($props, 'tasks', 'toolbarActions'))->toBe(['Set status', 'Assign', 'Delete selected'])
        ->and(projectManagerLabels($props, 'timesheets', 'recordActions'))->toBe([]);
});

it('creates, edits and deletes a task through the project\'s manager, the project taken from the relation whatever the payload names', function () {
    $project = Project::factory()->create();
    $other = Project::factory()->create();
    $task = ['title' => 'Kickoff', 'status' => 'backlog', 'priority' => 'medium', 'project_id' => $other->id];

    $this->post("/projects/{$project->id}/tasks", $task)->assertSessionHasNoErrors()->assertRedirect();
    $created = Task::query()->sole();
    $this->put("/projects/{$project->id}/tasks/{$created->id}", [...$task, 'title' => 'Kickoff call'])->assertSessionHasNoErrors();
    $foreign = Task::factory()->create(['project_id' => $other->id]);
    $this->put("/projects/{$project->id}/tasks/{$foreign->id}", $task)->assertNotFound();

    expect($created->fresh()->only(['project_id', 'title']))->toBe(['project_id' => $project->id, 'title' => 'Kickoff call']);

    $this->delete("/projects/{$project->id}/tasks/{$created->id}")->assertRedirect();
    expect(Task::query()->pluck('id')->all())->toBe([$foreign->id]);
});

// Security audit L8 on the HR manager (code review P1-02): the edit modal's prefill read answers the modal's fields, not every column of the task.
it('prefills the project task edit modal with only the fields it draws', function () {
    $task = Task::factory()->create(['title' => 'Kickoff']);

    $data = $this->getJson("/projects/{$task->project_id}/tasks/{$task->id}")->assertOk()->json();

    expect(array_keys($data))->toEqualCanonicalizing(['title', 'assigned_to', 'status', 'priority', 'estimated_hours', 'due_date'])
        ->and($data['title'])->toBe('Kickoff');
});

it('places the Projects group after HR, badged with the active projects and the tasks in progress, apart from the Work group\'s projects', function () {
    Project::factory()->count(2)->create(['status' => ProjectStatus::Active]);
    $planning = Project::factory()->create(['status' => ProjectStatus::Planning]);
    Task::factory()->create(['project_id' => $planning->id, 'status' => TaskStatus::InProgress]);
    Task::factory()->create(['project_id' => $planning->id, 'status' => TaskStatus::Backlog]);

    $groups = collect(shopProps('/projects')['orielNavigation']['groups'])->keyBy(fn (array $group): string => $group['label'] ?? '');

    expect($groups->keys()->search('Projects'))->toBe($groups->keys()->search('HR') + 1)
        ->and($groups['Projects']['items'])->toBe([
            ['label' => 'Projects', 'url' => '/projects', 'icon' => 'folder', 'badge' => ['value' => '2']],
            ['label' => 'Tasks', 'url' => '/tasks', 'icon' => 'clipboard-check', 'badge' => ['value' => '1']],
            ['label' => 'Timesheets', 'url' => '/timesheets', 'icon' => 'clock'],
        ])
        ->and(array_column($groups['Components']['items'], 'url'))->toContain('/oriel-projects');
});

it('finds projects by name and tasks by title in global search, each linking to its own page', function () {
    $project = Project::factory()->create(['name' => 'Zephyr Rollout']);
    $task = Task::factory()->create(['title' => 'Zephyr checklist']);
    WorkProject::factory()->create(['name' => 'Zephyr Legacy']);

    $results = collect($this->getJson('/oriel/search?search=Zephyr')->assertOk()->json('groups'))->flatMap(fn (array $group): array => $group['results'])->pluck('url', 'title');

    expect($results->all())->toMatchArray(['Zephyr Rollout' => "/projects/{$project->id}", 'Zephyr checklist' => "/tasks/{$task->id}/edit"]);
});

it('sets the status and assignee of all matching rows in a project\'s tasks manager on that project\'s tasks only', function (string $page) {
    $project = Project::factory()->create();
    $mine = Task::factory()->create(['project_id' => $project->id, 'status' => TaskStatus::Backlog]);
    $foreign = Task::factory()->create(['status' => TaskStatus::Backlog]);
    $ada = Employee::factory()->create();
    $bulk = collect(shopProps("/projects/{$project->id}{$page}")['regions']['tasks'][0]['props']['toolbarActions'])->keyBy(fn (array $action): string => $action['props']['label']);

    $this->post($bulk['Set status']['props']['action'], ['mode' => 'all', 'status' => 'cancelled'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($bulk['Assign']['props']['action'], ['mode' => 'all', 'assigned_to' => $ada->id])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($bulk['Set status']['props']['action'], ['mode' => 'explicit', 'records' => [(string) $foreign->id], 'status' => 'completed'])->assertRedirect();

    expect($mine->fresh()->only(['status', 'assigned_to']))->toBe(['status' => TaskStatus::Cancelled, 'assigned_to' => $ada->id])
        ->and($foreign->fresh()->only(['status', 'assigned_to']))->toBe(['status' => TaskStatus::Backlog, 'assigned_to' => null]);
})->with(['edit page' => '/edit', 'view page' => '']);

it('answers a status call for a trashed project the table does not list as a missing action, and lists it under the trashed filter', function () {
    $project = projectsByStatus()['active'];
    $project->delete();

    $this->post("/projects/_oriel/call/put_on_hold/{$project->id}")->assertNotFound();
    expect($project->fresh()->status)->toBe(ProjectStatus::Active);

    $this->post("/projects/_oriel/call/put_on_hold/{$project->id}?filter[trashed][value]=1")->assertRedirect();
    expect($project->fresh()->status)->toBe(ProjectStatus::OnHold);
});
