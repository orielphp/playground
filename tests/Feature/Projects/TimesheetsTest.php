<?php

use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Models\HR\Timesheet;
use Oriel\Oriel\Page;

// The demo's timesheets at the envelope layer: the list with its stats, footer summaries, groups and filters, the inline Toggle billable and its guard, the bulk actions, and the form whose task follows the project and whose cost follows hours and rate.

/** @return array<string, mixed> The timesheets table's props. */
function timesheetsTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/timesheets'.$query)['envelope']['schema'], 'table')['props'];
}

/** @return array<string, mixed> A valid create or update body. */
function timesheetPayload(array $overrides = []): array
{
    $project = Project::factory()->create();

    return [
        'employee_id' => Employee::factory()->create()->id,
        'project_id' => $project->id,
        'task_id' => Task::factory()->create(['project_id' => $project->id])->id,
        'date' => '2026-11-20',
        'hours' => '2',
        'minutes' => '30',
        'is_billable' => true,
        'hourly_rate' => '50',
        'total_cost' => '1',
        'description' => 'Pairing',
        ...$overrides,
    ];
}

it('lists the demo\'s columns newest first, with the date range, hours total and average and cost sum in the footer, and its stats', function () {
    // A Sunday, the last day of the week, where a date only upper bound dropped today's stored midnight.
    $this->travelTo('2026-11-29 15:00:00');
    $project = Project::factory()->create(['name' => 'Apollo']);
    $task = Task::factory()->create(['project_id' => $project->id, 'title' => str_repeat('Long task title ', 3)]);
    Timesheet::factory()->create(['project_id' => $project->id, 'task_id' => $task->id, 'date' => '2026-08-28', 'hours' => 2, 'hourly_rate' => 50, 'total_cost' => 100, 'is_billable' => false]);
    Timesheet::factory()->create(['project_id' => $project->id, 'date' => now()->toDateString(), 'hours' => 4, 'hourly_rate' => 25, 'total_cost' => 100]);

    $props = shopProps('/timesheets');
    $table = findFirstNodeOfType($props['envelope']['schema'], 'table')['props'];
    $stats = array_map(fn (array $stat): array => [$stat['props']['label'], $stat['props']['value'], isset($stat['props']['description']) || isset($stat['props']['chart'])], shopHeaderWidgets('/timesheets'));

    expect(array_column($table['columns'], 'key'))->toBe(['employee.name', 'project.name', 'task.title', 'date', 'hours', 'is_billable', 'hourly_rate', 'total_cost'])
        ->and(collect($table['columns'])->firstWhere('key', 'task.title')['placeholder'])->toBe('No task')
        ->and(array_column($table['rows'], 'task.title'))->toBe([null, ['value' => str_repeat('Long task title ', 3), 'tooltip' => str_repeat('Long task title ', 3)]])
        ->and(array_column($table['rows'], 'date'))->toBe([now()->format('M j, Y'), 'Aug 28, 2026'])
        ->and($table['rows'][0]['_url'])->toEndWith('/edit')
        ->and($table['summaries'][0]['values'])->toBe(['date' => 'Aug 28, 2026 - '.now()->format('M j, Y'), 'hours' => [['label' => 'Total', 'value' => '6'], ['label' => 'Avg', 'value' => '3']], 'total_cost' => '$200.00'])
        ->and(array_column($table['groupOptions'], 'label'))->toBe(['Employee', 'Project', 'Date'])
        ->and(array_column($table['filters'], 'name'))->toBe(['employee', 'project', 'is_billable', 'date_range'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['recordActions']))->toBe(['Toggle billable', 'Edit'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['toolbarActions']))->toBe(['Mark billable', 'Mark non billable', 'Delete selected'])
        ->and($stats)->toBe([['Hours This Week', '4.0', false], ['Billable %', '50%', false], ['Total Entries', '2', false], ['Total Cost', '$200', false]]);
});

it('narrows to a date range and names each bound in an indicator', function () {
    Timesheet::factory()->create(['date' => '2026-08-28']);
    Timesheet::factory()->create(['date' => '2026-10-01']);

    $table = timesheetsTable('?filter[date_range][from]=2026-09-01&filter[date_range][until]=2026-10-31');

    expect(array_column($table['rows'], 'date'))->toBe(['Oct 1, 2026'])
        ->and(json_encode($table))->toContain('From Sep 1, 2026')->toContain('Until Oct 31, 2026');
});

it('toggles billable on a recent entry, answers one more than a week old as a missing action as the row draws it disabled, and marks the selection in bulk, all as the demo\'s closures', function () {
    $recent = Timesheet::factory()->create(['date' => now()->toDateString(), 'is_billable' => true]);
    $old = Timesheet::factory()->create(['date' => now()->subDays(8)->toDateString(), 'is_billable' => true]);

    $rows = collect(timesheetsTable()['rows'])->keyBy('_key');
    expect($rows[(string) $old->id]['_actionProps']['toggle_billable']['disabled'] ?? false)->toBeTrue()
        ->and($rows[(string) $recent->id]['_actionProps']['toggle_billable']['disabled'] ?? false)->toBeFalse();

    $this->post("/timesheets/_oriel/call/toggle_billable/{$recent->id}")->assertRedirect();
    $this->post("/timesheets/_oriel/call/toggle_billable/{$old->id}")->assertNotFound();
    expect([$recent->fresh()->is_billable, $old->fresh()->is_billable])->toBe([false, true]);

    $this->post('/timesheets/_oriel/call/mark_non_billable?bulk=1', ['mode' => 'all'])->assertRedirect();
    expect(Timesheet::query()->where('is_billable', true)->count())->toBe(0);
    $this->post('/timesheets/_oriel/call/mark_billable?bulk=1', ['mode' => 'explicit', 'records' => [(string) $old->id]])->assertRedirect();
    expect([$recent->fresh()->is_billable, $old->fresh()->is_billable])->toBe([false, true]);

    $this->post('/timesheets/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $old->id]])->assertRedirect();
    expect(Timesheet::query()->pluck('id')->all())->toBe([$recent->id]);
});

it('draws the demo\'s entry section, the minutes with their min suffix, the cost disabled and today as the date', function () {
    $schema = shopProps('/timesheets/create')['envelope']['schema'];

    expect(shopFieldNames($schema))->toBe(['employee_id', 'project_id', 'task_id', 'date', 'hours', 'minutes', 'is_billable', 'hourly_rate', 'total_cost', 'description'])
        ->and(findFirstNodeNamed($schema, 'text-input', 'minutes')['props'])->toMatchArray(['suffix' => 'min', 'default' => 0, 'minValue' => 0, 'maxValue' => 59, 'mask' => '99'])
        ->and(findFirstNodeNamed($schema, 'text-input', 'total_cost')['props']['disabled'])->toBeTrue()
        ->and(findFirstNodeNamed($schema, 'date-picker', 'date')['props']['default'])->toBe(now()->toDateString());
});

it('offers only the chosen project\'s tasks, and every task with no project chosen, live', function () {
    $apollo = Project::factory()->create();
    $gemini = Project::factory()->create();
    Task::factory()->create(['project_id' => $apollo->id, 'title' => 'Apollo task']);
    Task::factory()->create(['project_id' => $gemini->id, 'title' => 'Gemini task']);
    $options = function (array $state): array {
        $schema = $this->postJson('/timesheets/create/_oriel/reactive', [
            Page::REACTIVE_KEY => ['state' => $state, 'updated' => 'project_id', Page::REACTIVE_FORM_KEY => '/timesheets'],
        ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');

        return array_column(findFirstNodeNamed($schema, 'select', 'task_id')['props']['options'], 'label');
    };

    expect($options(['project_id' => (string) $apollo->id]))->toBe(['Apollo task'])
        ->and($options(['project_id' => '']))->toBe(['Apollo task', 'Gemini task']);
});

it('computes the total cost as hours times rate while typing, and fills the rate from the employee', function () {
    $react = fn (array $state, string $updated): array => $this->postJson('/timesheets/create/_oriel/reactive', [
        Page::REACTIVE_KEY => ['state' => $state, 'updated' => $updated, Page::REACTIVE_FORM_KEY => '/timesheets'],
    ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');
    $contractor = Employee::factory()->create(['hourly_rate' => 80]);

    expect(findFirstNodeNamed($react(['hours' => '2', 'hourly_rate' => '50'], 'hourly_rate'), 'text-input', 'total_cost')['props']['default'])->toBe('100.00')
        ->and(findFirstNodeNamed($react(['hours' => '1.5', 'employee_id' => (string) $contractor->id], 'employee_id'), 'text-input', 'total_cost')['props']['default'])->toBe('120.00');
});

it('creates and updates a timesheet with the cost derived on the server, refusing a task of another project and minutes past 59', function () {
    $other = Task::factory()->create();

    $this->post('/timesheets', timesheetPayload(['task_id' => $other->id]))->assertSessionHasErrors('task_id');
    $this->post('/timesheets', timesheetPayload(['minutes' => '60']))->assertSessionHasErrors('minutes');
    $this->post('/timesheets', timesheetPayload(['project_id' => Project::factory()->create(['deleted_at' => now()])->id, 'task_id' => null]))->assertSessionHasErrors('project_id');
    expect(Timesheet::query()->count())->toBe(0);

    $this->post('/timesheets', timesheetPayload())->assertSessionHasNoErrors()->assertRedirect();
    $timesheet = Timesheet::query()->sole();
    expect($timesheet->only(['hours', 'minutes', 'hourly_rate', 'total_cost']))->toEqual(['hours' => '2.0', 'minutes' => 30, 'hourly_rate' => '50.00', 'total_cost' => '100.00']);

    $this->put("/timesheets/{$timesheet->id}", timesheetPayload(['hours' => '3', 'hourly_rate' => '40']))->assertSessionHasNoErrors();
    expect($timesheet->fresh()->total_cost)->toBe('120.00');
});

it('has no view page and draws Delete in the edit page\'s header', function () {
    $timesheet = Timesheet::factory()->create();

    $this->get("/timesheets/{$timesheet->id}")->assertMethodNotAllowed();
    expect(json_encode(shopProps("/timesheets/{$timesheet->id}/edit")['envelope']))->toContain('Timesheet Entry')->toContain('"Delete"');
});

it('refuses a timesheet for an employee or a task the form would not offer', function () {
    $this->post('/timesheets', timesheetPayload(['employee_id' => Employee::factory()->create(['deleted_at' => now()])->id]))->assertSessionHasErrors('employee_id');
    $this->post('/timesheets', timesheetPayload(['task_id' => 999999]))->assertSessionHasErrors('task_id');
    $timesheet = Timesheet::factory()->create();
    $this->put("/timesheets/{$timesheet->id}", timesheetPayload(['task_id' => Task::factory()->create()->id]))->assertSessionHasErrors('task_id');

    expect(Timesheet::query()->count())->toBe(1);

    $this->post('/timesheets', timesheetPayload())->assertSessionHasNoErrors();
    expect(Timesheet::query()->count())->toBe(2);
});

it('ranges the dates of the page\'s rows on the page summary and of every row on the total', function () {
    Timesheet::factory()->create(['date' => '2026-01-05']);
    Timesheet::factory()->count(9)->create(['date' => '2026-10-01']);
    Timesheet::factory()->create(['date' => '2026-10-03']);

    $summaries = findFirstNodeOfType(shopProps('/timesheets')['envelope']['schema'], 'table')['props']['summaries'];

    expect(array_column(array_column($summaries, 'values'), 'date'))->toBe(['Oct 1, 2026 - Oct 3, 2026', 'Jan 5, 2026 - Oct 3, 2026']);
});
