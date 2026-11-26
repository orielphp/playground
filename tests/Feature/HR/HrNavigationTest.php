<?php

use App\Enums\HR\ExpenseStatus;
use App\Enums\HR\LeaveStatus;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Models\HR\Expense;
use App\Models\HR\LeaveRequest;

// The HR group in the sidebar, after Shop as the demo places it: Employees, Departments, Leave Requests and Expenses, each with its icon, the last two badged as the demo badges them.

it('places the HR group after Shop in the demo\'s order, Leave Requests badged with the pending requests and Expenses with the submitted ones', function () {
    LeaveRequest::factory()->count(2)->create(['status' => LeaveStatus::Pending]);
    LeaveRequest::factory()->create(['status' => LeaveStatus::Approved]);
    Expense::factory()->create(['status' => ExpenseStatus::Submitted]);
    Expense::factory()->count(2)->create(['status' => ExpenseStatus::Draft]);

    $groups = collect(shopProps('/hr/employees')['orielNavigation']['groups'])->keyBy(fn (array $group): string => $group['label'] ?? '');

    expect($groups->keys()->search('HR'))->toBe($groups->keys()->search('Shop') + 1)
        ->and($groups['HR']['items'])->toBe([
            ['label' => 'Employees', 'url' => '/hr/employees', 'icon' => 'id-card'],
            ['label' => 'Departments', 'url' => '/hr/departments', 'icon' => 'building-2'],
            ['label' => 'Leave Requests', 'url' => '/hr/leave-requests', 'icon' => 'calendar-days', 'badge' => ['value' => '2']],
            ['label' => 'Expenses', 'url' => '/hr/expenses', 'icon' => 'receipt', 'badge' => ['value' => '1']],
        ]);
});

it('has no record page for a department and no view page for an employee, as the demo', function () {
    $department = Department::factory()->create();
    $employee = Employee::factory()->create();

    $this->get("/hr/departments/{$department->id}/edit")->assertNotFound();
    $this->get('/hr/departments/create')->assertNotFound();
    // Only the update and destroy routes sit at the record's bare url.
    $this->get("/hr/employees/{$employee->id}")->assertMethodNotAllowed();
    $this->get("/hr/employees/{$employee->id}/edit")->assertOk();
});
