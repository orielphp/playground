<?php

declare(strict_types=1);

use App\Enums\HR\ProjectStatus;
use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Models\HR\Timesheet;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;

// The Projects group where only a browser proves it: the timesheet form's task options and total cost over the reactive round trip and its save, Completed at appearing with the status, a confirmed Put on hold from the row menu, a bulk action, the red overdue row's paint and each list's overflow kept inside its own box at 1280. What the server answers is tests/Feature/Projects.

/** A labelled field's control. */
function projectsField(string $label, string $control = 'input'): string
{
    return '[data-slot="field"]:has(label:text-is("'.$label.'")) '.$control;
}

/** Records each reactive POST's body. */
const PROJECTS_REACTIVE_RECORDER = <<<'JS'
    (() => {
        window.__reactive = [];
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) { this.__url = String(url); return open.apply(this, arguments); };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__url.endsWith('/_oriel/reactive')) window.__reactive.push(typeof body === 'string' ? body : null);
            return send.apply(this, arguments);
        };
    })()
JS;

it('narrows the task to the chosen project\'s, computes the total cost as the hours and rate are typed, and creates the timesheet', function () {
    $apollo = Project::factory()->create(['name' => 'Apollo']);
    Project::factory()->create(['name' => 'Gemini']);
    Task::factory()->create(['project_id' => $apollo->id, 'title' => 'Apollo task']);
    Task::factory()->create(['project_id' => Project::query()->where('name', 'Gemini')->value('id'), 'title' => 'Gemini task']);
    Employee::factory()->create(['name' => 'Grace Hopper', 'hourly_rate' => null]);

    $page = withoutMotion(visit('/timesheets/create'))->assertSee('Timesheet Entry')->assertNoAccessibilityIssues();
    $page->script(PROJECTS_REACTIVE_RECORDER);

    $page->click('[data-oriel-select="employee_id"] input')
        ->type('[data-oriel-select="employee_id"] input', 'Grace')
        ->click('[role="option"] >> text="Grace Hopper"')
        ->click('[data-oriel-select="project_id"] input')
        ->type('[data-oriel-select="project_id"] input', 'Apollo')
        ->click('[role="option"] >> text="Apollo"');

    eventually(fn () => expect(collect((array) $page->script('window.__reactive'))->contains(fn (?string $body): bool => str_contains((string) $body, '"updated":"project_id"')))->toBeTrue());

    $page->click('[data-oriel-select="task_id"] input')
        ->assertSee('Apollo task')
        ->assertDontSee('Gemini task')
        ->click('[role="option"] >> text="Apollo task"')
        ->fill(projectsField('Hours'), '2')
        ->fill(projectsField('Hourly rate'), '50')
        ->click(projectsField('Hours'));

    eventually(fn () => expect($page->script('[...document.querySelectorAll(\'[data-slot="field"]\')].find((field) => field.querySelector("label")?.textContent.trim() === "Total cost").querySelector("input").value'))->toBe('100.00'));

    $page->assertNoAccessibilityIssues()->click('button[type="submit"] >> text="Create"')->assertSee('Edit Timesheet');

    expect(Timesheet::query()->sole()->only(['hours', 'hourly_rate', 'total_cost']))->toEqual(['hours' => '2.0', 'hourly_rate' => '50.00', 'total_cost' => '100.00']);
    $page->assertNoJavaScriptErrors();
});

it('shows Completed at as the task is set Completed, and hides it again', function () {
    $task = Task::factory()->create(['title' => 'Ship it']);

    $page = withoutMotion(visit("/tasks/{$task->id}/edit"))->assertMissing(projectsField('Completed at'));

    $page->click('[data-slot="toggle-buttons"] >> text=Completed')
        ->assertVisible(projectsField('Completed at'))
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="toggle-buttons"] >> text=Backlog')
        ->assertVisible('[data-slot="toggle-buttons"] [data-state="on"]:has-text("Backlog")')
        ->assertMissing(projectsField('Completed at'))
        ->assertNoJavaScriptErrors();
});

it('confirms Put on hold from the row menu in the demo\'s warning dialog, then writes it', function () {
    $project = Project::factory()->create(['name' => 'Apollo', 'status' => ProjectStatus::Active]);

    $page = withoutMotion(visit('/projects'))
        ->click('[data-slot="table-body"] tr:has-text("Apollo") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Put on hold');

    awaitDialogOpen($page)
        ->assertSee('Put Project On Hold')
        ->assertSee('This will pause all work on this project.')
        ->assertVisible('[data-slot="modal-icon"]')
        ->assertNoAccessibilityIssues()
        ->click('[role="alertdialog"] button >> text=Confirm');

    awaitDialogClosed($page)->assertSee('Project put on hold')->assertNoJavaScriptErrors();

    expect($project->fresh()->status)->toBe(ProjectStatus::OnHold);
});

it('marks a selection non billable from the bulk action', function () {
    Timesheet::factory()->count(2)->sequence(['description' => 'Alpha', 'date' => now()->toDateString()], ['description' => 'Beta', 'date' => now()->subDay()->toDateString()])->create(['is_billable' => true]);
    $first = Timesheet::query()->orderByDesc('date')->first();

    $page = withoutMotion(visit('/timesheets'))
        ->click('[data-slot="table-body"] tr >> nth=0 >> [data-slot="table-select-row"]')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Mark non billable');

    awaitDialogOpen($page)->assertNoAccessibilityIssues()->click('[role="alertdialog"] button >> text=Confirm');
    awaitDialogClosed($page)->assertMissing('[data-slot="table-selection-count"]');

    expect(Timesheet::query()->orderByDesc('date')->pluck('is_billable')->all())->toBe([false, true])
        ->and($first->fresh()->is_billable)->toBeFalse();
});

it('paints an overdue task\'s row red and leaves the others plain', function () {
    Task::factory()->create(['title' => 'Late', 'status' => 'in_progress', 'due_date' => now()->subDay()]);
    Task::factory()->create(['title' => 'On time', 'status' => 'in_progress', 'due_date' => now()->addDay()]);
    $page = awaitMounted(visit('/tasks'));
    $background = fn (string $title): string => (string) $page->script("getComputedStyle([...document.querySelectorAll('[data-slot=\"table-body\"] tr')].find((row) => row.textContent.includes('{$title}'))).backgroundColor");

    expect($background('Late'))->not->toBe('rgba(0, 0, 0, 0)')
        ->and($background('On time'))->toBe('rgba(0, 0, 0, 0)');
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('keeps each list\'s overflow inside its own box at 1280, every column drawn and the row actions reachable', function (string $url, array $headers) {
    $this->seed([HrSeeder::class, HrProjectsSeeder::class]);

    $page = awaitMounted(visit($url));
    resizeAndSettle($page, 1280);

    expect(listReach($page))->toBe(['pageOverflow' => 0, 'boxOverflows' => true, 'actionsReachable' => true, 'headers' => $headers]);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with([
    'projects' => ['/projects', ['Name', 'Status', 'Priority', 'Department', 'Budget', 'Spent', 'Progress', 'Start date', 'End date', 'Actions']],
    'tasks' => ['/tasks', ['Title', 'Project', 'Assignee', 'Status', 'Priority', 'Estimated hours', 'Due date', 'Actions']],
    'timesheets' => ['/timesheets', ['Employee', 'Project', 'Task', 'Date', 'Hours', 'Billable', 'Hourly rate', 'Total cost', 'Actions']],
]);
