<?php

use App\Models\HR\Department;
use App\Models\HR\Employee;

// The HR group in the sidebar, after Shop as the demo places it: Employees then Departments, each
// with its icon and no badge, as the demo draws them.

it('places the HR group after Shop with Employees then Departments, unbadged', function () {
    $groups = collect(shopProps('/hr/employees')['orielNavigation']['groups'])->keyBy(fn (array $group): string => $group['label'] ?? '');

    expect($groups->keys()->search('HR'))->toBe($groups->keys()->search('Shop') + 1)
        ->and($groups['HR']['items'])->toBe([
            ['label' => 'Employees', 'url' => '/hr/employees', 'icon' => 'id-card'],
            ['label' => 'Departments', 'url' => '/hr/departments', 'icon' => 'building-2'],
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
