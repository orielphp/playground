<?php

declare(strict_types=1);

use App\Models\HR\Department;
use App\Models\HR\Employee;

// The departments list's modals where only a browser proves them: a row click mounting the edit
// modal with the row's values, the slug filled as the name blurs, and Deactivate running with no
// dialog. What the server answers is tests/Feature/HR/HrDepartmentsTest.php.

function hrDepartmentField(string $label): string
{
    return '[data-slot="dialog-content"] [data-slot="field"]:has(label:text-is("'.$label.'")) input';
}

it('opens a row\'s Edit modal with its values on a click, and saves it', function () {
    $department = Department::factory()->create(['name' => 'Engineering', 'slug' => 'engineering', 'headcount_limit' => 1]);
    Employee::factory()->count(2)->create(['department_id' => $department->id]);

    $page = withoutMotion(visit('/hr/departments'))
        ->assertSee('Engineering')
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="table-body"] tr:has-text("Engineering") td:has-text("$")');

    awaitDialogOpen($page)
        ->assertSeeIn('[data-slot="dialog-title"]', 'Edit Engineering')
        ->assertValue(hrDepartmentField('Name'), 'Engineering')
        ->assertValue(hrDepartmentField('Slug'), 'engineering')
        ->assertNoAccessibilityIssues()
        ->fill(hrDepartmentField('Name'), 'Platform engineering')
        ->click('[data-slot="dialog-content"] button[type="submit"] >> text="Save changes"');

    awaitDialogClosed($page)->assertSee('Platform engineering')->assertNoJavaScriptErrors();

    expect($department->fresh()->only(['name', 'slug']))->toBe(['name' => 'Platform engineering', 'slug' => 'engineering']);
});

it('fills the slug as the new department\'s name blurs, and creates it', function () {
    $page = withoutMotion(visit('/hr/departments'))->click('text=New department');

    awaitDialogOpen($page)
        ->fill(hrDepartmentField('Name'), 'Test Dept')
        ->click(hrDepartmentField('Budget'))
        ->assertValue(hrDepartmentField('Slug'), 'test-dept')
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="dialog-content"] button[type="submit"] >> text="Create"');

    awaitDialogClosed($page)->assertSee('Test Dept')->assertNoJavaScriptErrors();

    expect(Department::query()->sole()->only(['name', 'slug', 'is_active']))->toBe(['name' => 'Test Dept', 'slug' => 'test-dept', 'is_active' => true]);
});

it('deactivates a department at once from the row menu, with no confirmation', function () {
    $department = Department::factory()->create(['name' => 'Design', 'is_active' => true]);

    $page = withoutMotion(visit('/hr/departments'))
        ->click('[data-slot="table-body"] tr:has-text("Design") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Deactivate');

    // The demo's toggle sends no toast: the write itself is the settled signal.
    eventually(fn () => expect($department->fresh()->is_active)->toBeFalse());

    $page->assertMissing('[role="alertdialog"]')->assertMissing('[data-slot="dialog-content"]')->assertNoJavaScriptErrors();
});
