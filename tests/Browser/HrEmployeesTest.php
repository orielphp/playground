<?php

declare(strict_types=1);

use App\Enums\HR\EmploymentType;
use App\Models\HR\Employee;

// The employees pages where only a browser proves them: the live pay field swap and the create
// write landing on the edit page with its managers, a confirmed Deactivate and the Toggle active
// bulk action. What the server answers is tests/Feature/HR/HrEmployeesTest.php.

function hrEmployeeField(string $label): string
{
    return '[data-slot="field"]:has(label:text-is("'.$label.'")) input';
}

it('swaps Salary for Hourly rate as Contractor is picked, and creates the employee onto the edit page', function () {
    $page = withoutMotion(visit('/hr/employees/create'))
        ->assertNoAccessibilityIssues()
        ->fill(hrEmployeeField('Name'), 'Ada Lovelace')
        ->fill(hrEmployeeField('Email'), 'ada@example.com')
        ->click('[role="tab"] >> text=Employment')
        ->assertVisible(hrEmployeeField('Salary'))
        ->assertMissing(hrEmployeeField('Hourly rate'))
        ->fill(hrEmployeeField('Job title'), 'Analyst')
        ->click('[data-slot="toggle-buttons"] >> text=Contractor')
        ->assertVisible(hrEmployeeField('Hourly rate'))
        ->assertMissing(hrEmployeeField('Salary'))
        ->assertNoAccessibilityIssues()
        ->fill(hrEmployeeField('Hourly rate'), '85')
        ->click('button[type="submit"] >> text="Create"')
        ->assertSee('Edit Ada Lovelace')
        ->assertVisible('[data-oriel-tab-trigger="timesheets"]')
        ->assertVisible('[data-oriel-tab-trigger="leave-requests"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    $ada = Employee::query()->sole();

    expect($ada->only(['employment_type', 'hourly_rate', 'salary']))->toEqual(['employment_type' => EmploymentType::Contractor, 'hourly_rate' => '85.00', 'salary' => null]);
    $page->assertPathIs("/hr/employees/{$ada->id}/edit");
});

it('confirms Deactivate in a dialog drawn with its icon, then writes it', function () {
    $employee = Employee::factory()->create(['name' => 'Grace Hopper', 'is_active' => true]);

    $page = withoutMotion(visit('/hr/employees'))
        ->click('[data-slot="table-body"] tr:has-text("Grace Hopper") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Deactivate');

    awaitDialogOpen($page)
        ->assertVisible('[data-slot="modal-icon"]')
        ->assertSee('Are you sure you would like to do this?')
        ->assertNoAccessibilityIssues()
        ->click('[role="alertdialog"] button >> text=Confirm');

    awaitDialogClosed($page)->assertSee('Employee deactivated')->assertNoJavaScriptErrors();

    expect($employee->fresh()->is_active)->toBeFalse();
});

it('sets a selection inactive from the Toggle active bulk action', function () {
    Employee::factory()->count(2)->sequence(['name' => 'Alpha'], ['name' => 'Beta'])->create(['is_active' => true]);

    $page = withoutMotion(visit('/hr/employees'))
        ->click('[data-slot="table-body"] tr:has-text("Alpha") [data-slot="table-select-row"]')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Toggle active');

    awaitDialogOpen($page)
        ->click('[data-slot="dialog-content"] [data-slot="toggle-buttons"] >> text=Inactive')
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="dialog-content"] button[type=submit]');

    awaitDialogClosed($page)->assertMissing('[data-slot="table-selection-count"]');

    expect(Employee::query()->orderBy('name')->pluck('is_active', 'name')->all())->toBe(['Alpha' => false, 'Beta' => true]);
});
