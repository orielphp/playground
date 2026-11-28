<?php

use App\Enums\HR\EmploymentType;
use App\Enums\HR\ExpenseStatus;
use App\Enums\HR\ProjectStatus;
use App\Enums\HR\TaskStatus;
use App\Models\HR\Expense;
use App\Models\HR\ExpenseLine;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Models\HR\Timesheet;
use Carbon\CarbonImmutable;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

const HR_PROJECT_TABLES = ['hr_projects', 'hr_tasks', 'hr_timesheets', 'hr_expenses', 'hr_expense_lines'];

/** Every row of every Projects table, as one digest. */
function hrProjectsChecksum(): string
{
    return sha1(implode("\n", array_map(fn (string $table): string => DB::table($table)->orderBy('id')->get()->toJson(), HR_PROJECT_TABLES)));
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00:00'));
    $this->seed([HrSeeder::class, HrProjectsSeeder::class]);
});

it('seeds byte identical data into two fresh databases under a frozen clock', function () {
    $first = hrProjectsChecksum();

    $path = tempnam(sys_get_temp_dir(), 'hr-projects-twin-');
    config(['database.connections.hr_projects_twin' => [...config('database.connections.sqlite'), 'database' => $path]]);

    try {
        Artisan::call('migrate', ['--database' => 'hr_projects_twin', '--force' => true]);
        DB::setDefaultConnection('hr_projects_twin');
        $this->seed([HrSeeder::class, HrProjectsSeeder::class]);
        $second = hrProjectsChecksum();
    } finally {
        DB::setDefaultConnection('sqlite');
        DB::purge('hr_projects_twin');
        unlink($path);
    }

    expect($second)->toBe($first)
        ->and(array_map(fn (string $table): int => DB::table($table)->count(), array_slice(HR_PROJECT_TABLES, 0, 4)))->toBe([25, 200, 5000, 300]);
});

it('costs every timesheet at its hours times the employee\'s own rate', function () {
    $wrong = Timesheet::with('employee')->get()->filter(function (Timesheet $timesheet): bool {
        $employee = $timesheet->employee;
        $rate = $employee->hourly_rate ?? round((float) $employee->salary / ($employee->employment_type === EmploymentType::PartTime ? 1040 : 2080), 2);

        return (float) $timesheet->hourly_rate !== (float) $rate
            // In whole cents, so a half cent rounds up rather than the float's way.
            || (int) round((float) $timesheet->total_cost * 100) !== (int) round(round((float) $timesheet->hours * 2) * round((float) $timesheet->hourly_rate * 100) / 2)
            || fmod((float) $timesheet->hours * 2, 1.0) !== 0.0
            || $timesheet->minutes !== 0;
    });

    expect($wrong)->toBeEmpty();
});

it('logs time only on a day the project ran, the employee was hired, and the task was open', function () {
    $timesheets = Timesheet::with('employee', 'project', 'task')->get();
    $misplaced = $timesheets->filter(fn (Timesheet $timesheet): bool => $timesheet->date->gt(today())
        || $timesheet->date->lt(today()->subDays(91))
        || $timesheet->date->lt($timesheet->employee->hire_date)
        || ! $timesheet->employee->is_active
        || $timesheet->project->status === ProjectStatus::Planning
        || $timesheet->date->lt($timesheet->project->start_date)
        || ($timesheet->project->end_date !== null && $timesheet->date->gt($timesheet->project->end_date))
        || ($timesheet->task !== null && ($timesheet->task->project_id !== $timesheet->project_id || $timesheet->task->status === TaskStatus::Cancelled
            || $timesheet->task->created_at->startOfDay()->gt($timesheet->date) || $timesheet->task->completed_at?->startOfDay()->lt($timesheet->date))));
    $weekend = $timesheets->filter(fn (Timesheet $timesheet): bool => $timesheet->date->isWeekend())->count();

    expect($misplaced)->toBeEmpty()
        ->and($weekend)->toBeGreaterThan(0)->toBeLessThan(intdiv(HrProjectsSeeder::TIMESHEETS, 10));
});

it('fits each project status to its dates and its spend', function () {
    $misfit = Project::withTrashed()->get()->filter(fn (Project $project): bool => match ($project->status) {
        ProjectStatus::Planning => $project->start_date->lte(today()) || (float) $project->spent !== 0.0 || (float) $project->actual_hours !== 0.0,
        ProjectStatus::Active, ProjectStatus::OnHold => $project->start_date->gt(today()) || ($project->end_date !== null && $project->end_date->lte(today())),
        ProjectStatus::Completed, ProjectStatus::Cancelled => $project->end_date === null || $project->end_date->gt(today()) || $project->end_date->lt($project->start_date),
    } || $project->created_at->gt($project->start_date->endOfDay()) || $project->created_at->gt(now()));

    expect($misfit)->toBeEmpty()
        ->and(Project::withTrashed()->pluck('status')->unique())->toHaveCount(5);

    foreach (HrProjectsSeeder::BUDGET_ANOMALIES as $id => [$budget, $spent, $status]) {
        expect(Project::findOrFail($id)->only('budget', 'spent', 'status'))->toEqual(['budget' => $budget, 'spent' => $spent, 'status' => $status]);
    }
});

it('creates each task inside its project, completes only the completed, and leaves exactly the planted ones overdue', function () {
    $tasks = Task::with('project', 'assignee')->get();
    $misfit = $tasks->filter(fn (Task $task): bool => $task->created_at->lt($task->project()->withTrashed()->first()->created_at)
        || $task->created_at->gt(now())
        || ($task->status === TaskStatus::Completed) !== ($task->completed_at !== null)
        || ($task->completed_at !== null && ($task->completed_at->lt($task->created_at) || $task->completed_at->gt(now())))
        || ($task->assignee !== null && $task->assignee->hire_date->gt($task->created_at)));
    // The demo's red row: a due date past on a task that is not completed.
    $overdue = Task::where('status', '!=', TaskStatus::Completed)->whereDate('due_date', '<', today())->orderBy('id')->pluck('id')->all();

    expect($misfit)->toBeEmpty()
        ->and($overdue)->toBe(HrProjectsSeeder::OVERDUE_TASKS)
        ->and($tasks->pluck('status')->unique())->toHaveCount(6)
        ->and(Task::query()->whereHas('project', fn ($query) => $query->where('status', ProjectStatus::Planning))->whereNotIn('status', [TaskStatus::Backlog, TaskStatus::Todo])->count())->toBe(0);
});

it('totals every expense from its lines, each line its quantity at its unit price, dated before the claim and after the hire', function () {
    $expenses = Expense::with('expenseLines', 'employee')->get();
    $wrongTotals = $expenses->filter(fn (Expense $expense): bool => $expense->expenseLines->isEmpty()
        || round($expense->expenseLines->sum(fn (ExpenseLine $line): float => (float) $line->amount), 2) !== (float) $expense->total_amount);
    $wrongLines = $expenses->flatMap->expenseLines->filter(fn (ExpenseLine $line): bool => round($line->quantity * (float) $line->unit_price, 2) !== (float) $line->amount);
    $wrongDates = $expenses->filter(fn (Expense $expense): bool => $expense->created_at->gt(now())
        || $expense->expenseLines->contains(fn (ExpenseLine $line): bool => $line->date->gt($expense->created_at) || $line->date->lt($expense->employee->hire_date)));

    expect($wrongTotals)->toBeEmpty()->and($wrongLines)->toBeEmpty()->and($wrongDates)->toBeEmpty();
});

it('fits each expense status to its submission and approval, never approved by the claimant', function () {
    $misfit = Expense::with('approvedByEmployee')->get()->filter(fn (Expense $expense): bool => match ($expense->status) {
        ExpenseStatus::Draft => $expense->submitted_at !== null || $expense->approved_at !== null,
        ExpenseStatus::Submitted, ExpenseStatus::Rejected => $expense->submitted_at === null || $expense->approved_at !== null || $expense->approved_by !== null,
        ExpenseStatus::Approved, ExpenseStatus::Reimbursed => $expense->submitted_at === null || $expense->approved_at === null || $expense->approvedByEmployee === null,
    } || $expense->approved_by === $expense->employee_id
        || ($expense->submitted_at !== null && ($expense->submitted_at->lt($expense->created_at) || $expense->submitted_at->gt(now())))
        || ($expense->approved_at !== null && ($expense->approved_at->lt($expense->submitted_at) || $expense->approved_at->gt(now()))));

    expect($misfit)->toBeEmpty()
        ->and(Expense::query()->toBase()->selectRaw('status, count(*) as expenses')->groupBy('status')->orderBy('status')->pluck('expenses', 'status')->all())
        ->toBe(['approved' => 42, 'draft' => 16, 'reimbursed' => 167, 'rejected' => 56, 'submitted' => 19]);
});

it('builds every Projects model from its factory', function () {
    $timesheet = Timesheet::factory()->create();
    $line = ExpenseLine::factory()->create();
    $task = Task::factory()->create();

    expect((float) $timesheet->total_cost)->toBe(round((float) $timesheet->hours * (float) $timesheet->hourly_rate, 2))
        ->and((float) $line->amount)->toBe(round($line->quantity * (float) $line->unit_price, 2))
        ->and($task->project->department)->not->toBeNull();
});
