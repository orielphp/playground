<?php

use App\Enums\HR\EmploymentType;
use App\Enums\HR\LeaveStatus;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Models\HR\LeaveRequest;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\HrSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

const HR_TABLES = ['hr_departments', 'hr_employees', 'hr_leave_requests'];

/** Every row of every HR table, as one digest. */
function hrChecksum(): string
{
    return sha1(implode("\n", array_map(fn (string $table): string => DB::table($table)->orderBy('id')->get()->toJson(), HR_TABLES)));
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00:00'));
});

it('seeds byte identical data into two fresh databases under a frozen clock', function () {
    $this->seed(HrSeeder::class);
    $first = hrChecksum();

    $path = tempnam(sys_get_temp_dir(), 'hr-twin-');
    config(['database.connections.hr_twin' => [...config('database.connections.sqlite'), 'database' => $path]]);

    try {
        Artisan::call('migrate', ['--database' => 'hr_twin', '--force' => true]);
        DB::setDefaultConnection('hr_twin');
        $this->seed(HrSeeder::class);
        $second = hrChecksum();
    } finally {
        DB::setDefaultConnection('sqlite');
        DB::purge('hr_twin');
        unlink($path);
    }

    expect($second)->toBe($first)
        ->and(array_map(fn (string $table): int => DB::table($table)->count(), HR_TABLES))->toBe([10, 106, 500]);
});

it('pays a salary to salaried staff and a rate to hourly staff, part timers about half', function () {
    $this->seed(HrSeeder::class);

    $employees = Employee::withTrashed()->get();
    $wrongPay = $employees->filter(fn (Employee $employee): bool => in_array($employee->employment_type, [EmploymentType::FullTime, EmploymentType::PartTime], true)
        ? $employee->salary === null || $employee->hourly_rate !== null
        : $employee->salary !== null || $employee->hourly_rate === null);
    $average = fn (EmploymentType $type): float => (float) $employees->where('employment_type', $type)->avg('salary');

    expect($wrongPay)->toBeEmpty()
        ->and($employees->pluck('employment_type')->unique())->toHaveCount(4)
        ->and($average(EmploymentType::PartTime))->toBeLessThan(0.6 * $average(EmploymentType::FullTime))
        ->and($employees->where('employment_type', EmploymentType::Intern)->max('hourly_rate'))->toBeLessThanOrEqual(30);
});

it('dates every employee as an adult hired in the last five years', function () {
    $this->seed(HrSeeder::class);

    $employees = Employee::withTrashed()->get();

    expect($employees->filter(fn (Employee $employee): bool => $employee->hire_date->gt(today()) || $employee->hire_date->lt(today()->subYears(5)->subDay())))->toBeEmpty()
        ->and($employees->filter(fn (Employee $employee): bool => $employee->date_of_birth->gt($employee->hire_date->subYears(18))))->toBeEmpty()
        ->and($employees->filter(fn (Employee $employee): bool => $employee->created_at->toDateString() !== $employee->hire_date->toDateString()))->toBeEmpty();
});

it('counts days as the leave form does, a half day only on one day with its times', function () {
    $this->seed(HrSeeder::class);

    $wrong = LeaveRequest::all()->filter(function (LeaveRequest $leave): bool {
        $span = $leave->start_date->diffInDays($leave->end_date) + 1;

        return (float) $leave->days_requested === 0.5
            ? $span !== 1.0 || $leave->start_time === null || $leave->end_time === null
            : (float) $leave->days_requested !== $span || $leave->start_time !== null;
    });

    expect($wrong)->toBeEmpty()
        ->and(LeaveRequest::where('days_requested', 0.5)->count())->toBeGreaterThan(0);
});

it('fits each leave status to its dates and its review', function () {
    $this->seed(HrSeeder::class);

    $leaves = LeaveRequest::with('employee')->get();
    $misfit = $leaves->filter(fn (LeaveRequest $leave): bool => match ($leave->status) {
        LeaveStatus::Taken => $leave->end_date->gte(today()) || $leave->reviewed_at === null || $leave->reviewed_at->gt($leave->start_date),
        LeaveStatus::Approved => $leave->end_date->lt(today()) || $leave->reviewed_at === null || $leave->reviewed_at->gt($leave->start_date->endOfDay()),
        LeaveStatus::Pending => $leave->start_date->lte(today()) || $leave->reviewed_at !== null,
        LeaveStatus::Rejected => $leave->reviewed_at === null || $leave->reviewer_notes === null,
        LeaveStatus::Cancelled => $leave->reviewed_at !== null || $leave->approver_id !== null,
    });
    $badDates = $leaves->filter(fn (LeaveRequest $leave): bool => $leave->created_at->gt(now())
        || $leave->created_at->lt($leave->employee->hire_date)
        || ($leave->reviewed_at !== null && ($leave->reviewed_at->lt($leave->created_at) || $leave->reviewed_at->gt(now()))));

    expect($misfit)->toBeEmpty()
        ->and($badDates)->toBeEmpty()
        ->and(LeaveRequest::query()->toBase()->selectRaw('status, count(*) as requests')->groupBy('status')->orderBy('status')->pluck('requests', 'status')->all())
        ->toBe(['approved' => 42, 'cancelled' => 57, 'pending' => 41, 'rejected' => 56, 'taken' => 304]);
});

it('never lets anyone approve their own leave, and every review has an approver already hired', function () {
    $this->seed(HrSeeder::class);

    $leaves = LeaveRequest::with('approver')->get();

    expect($leaves->filter(fn (LeaveRequest $leave): bool => $leave->approver_id === $leave->employee_id))->toBeEmpty()
        ->and($leaves->filter(fn (LeaveRequest $leave): bool => $leave->reviewed_at !== null && $leave->approver === null))->toBeEmpty()
        ->and($leaves->filter(fn (LeaveRequest $leave): bool => $leave->approver !== null && ($leave->approver->hire_date->gt($leave->created_at) || ! $leave->approver->is_active)))->toBeEmpty();
});

it('puts exactly the planted departments over their headcount limit', function () {
    $this->seed(HrSeeder::class);

    $over = Department::withCount('employees')->orderBy('id')->get()
        ->filter(fn (Department $department): bool => $department->headcount_limit > 0 && $department->employees_count > $department->headcount_limit)
        ->pluck('id')->values()->all();

    expect($over)->toBe(HrSeeder::OVER_HEADCOUNT)
        ->and(Department::withCount('employees')->get()->every(fn (Department $department): bool => $department->employees_count > 0))->toBeTrue();
});

it('seeds the curated rows', function () {
    $this->seed(HrSeeder::class);

    foreach (HrSeeder::SALARY_ANOMALIES as $id => [$monthsAgo, $salary]) {
        $employee = Employee::findOrFail($id);
        expect((float) $employee->salary)->toBe((float) $salary)
            ->and($employee->hire_date->toDateString())->toBe(today()->subMonthsNoOverflow($monthsAgo)->toDateString());
    }

    expect(Employee::find(HrSeeder::DELETED_EMPLOYEE))->toBeNull()
        ->and(Employee::withTrashed()->find(HrSeeder::DELETED_EMPLOYEE)?->is_active)->toBeFalse()
        ->and(Employee::where('is_active', false)->count())->toBeGreaterThan(0)
        ->and(Department::where('is_active', false)->pluck('id')->all())->toBe([HrSeeder::INACTIVE_DEPARTMENT])
        ->and(Department::whereNull('parent_id')->count())->toBe(4)
        ->and(Department::with('parent')->whereNotNull('parent_id')->get()->every(fn (Department $department): bool => $department->parent?->parent_id === null))->toBeTrue();
});

it('keeps HR out of DatabaseSeeder under test', function () {
    $this->seed(DatabaseSeeder::class);

    expect(DB::table('users')->count())->toBe(51)
        ->and(DB::table('projects')->count())->toBe(12)
        ->and(DB::table('tasks')->count())->toBe(17)
        ->and(array_sum(array_map(fn (string $table): int => DB::table($table)->count(), [...HR_TABLES, 'hr_projects', 'hr_tasks', 'hr_timesheets', 'hr_expenses', 'hr_expense_lines'])))->toBe(0);
});

it('builds every HR model from its factory', function () {
    $leave = LeaveRequest::factory()->create();
    $contractor = Employee::factory()->hourly()->create();

    expect($leave->employee->department)->toBeInstanceOf(Department::class)
        ->and((float) $leave->days_requested)->toBe($leave->start_date->diffInDays($leave->end_date) + 1)
        ->and($contractor->salary)->toBeNull()
        ->and($contractor->employment_type)->toBe(EmploymentType::Contractor);
});
