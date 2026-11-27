<?php

declare(strict_types=1);

use App\Enums\HR\EmploymentType;
use App\Models\HR\Employee;
use Database\Seeders\HrSeeder;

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

it('fits the list at 1280 with the row menu in view, drawing Job title and Hire date from 2xl', function () {
    $this->seed(HrSeeder::class);
    $geometry = <<<'JS'
        (() => {
            const table = document.querySelector('[data-slot="table-body"]').closest('table');
            const scroller = table.parentElement;
            const menu = document.querySelector('[data-slot="table-body"] [data-slot="dropdown-menu-trigger"]').getBoundingClientRect();
            return {
                overflow: scroller.scrollWidth - scroller.clientWidth,
                menuInView: menu.right <= scroller.getBoundingClientRect().right,
                headers: [...table.querySelectorAll('thead th')].filter((th) => th.offsetWidth > 0).map((th) => th.textContent.trim()).filter(Boolean),
            };
        })()
    JS;

    $page = awaitMounted(visit('/hr/employees'));
    resizeAndSettle($page, 1280);

    expect($page->script($geometry))->toBe(['overflow' => 0, 'menuInView' => true, 'headers' => ['Name', 'Email', 'Department', 'Employment type', 'Salary', 'Active', 'Actions']]);

    resizeAndSettle($page, 1600);

    expect($page->script($geometry)['headers'])->toBe(['Name', 'Email', 'Department', 'Job title', 'Employment type', 'Salary', 'Hire date', 'Active', 'Actions']);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('lays the skills in one column at 390 and in the demo\'s five from lg, each label inside its own column', function () {
    $employee = Employee::factory()->create();
    $layout = <<<'JS'
        (() => {
            const options = [...document.querySelectorAll('[data-slot="checkbox-list-option"]')];
            return {
                columns: new Set(options.map((option) => Math.round(option.getBoundingClientRect().left))).size,
                clipped: options.filter((option) => option.querySelector('label').getBoundingClientRect().right > option.getBoundingClientRect().right + 0.5).map((option) => option.textContent.trim()),
            };
        })()
    JS;

    $page = awaitMounted(visit("/hr/employees/{$employee->id}/edit"));
    resizeAndSettle($page, 390, 844);

    expect($page->script($layout))->toBe(['columns' => 1, 'clipped' => []]);
    $page->assertNoAccessibilityIssues();

    resizeAndSettle($page, 1280, 900);

    expect($page->script($layout))->toBe(['columns' => 5, 'clipped' => []]);
});

it('starts the overflowing tab strip at its first tab at 390', function () {
    $employee = Employee::factory()->create();

    $page = awaitMounted(visit("/hr/employees/{$employee->id}/edit"));
    resizeAndSettle($page, 390, 844);

    $strip = $page->script(<<<'JS'
        (() => {
            const list = [...document.querySelectorAll('[role="tablist"]')].find((element) => element.scrollWidth > element.clientWidth);
            if (!list) return null;
            const first = list.querySelector('[role="tab"]').getBoundingClientRect();
            return { first: list.querySelector('[role="tab"]').textContent.trim(), scrollLeft: list.scrollLeft, inside: first.left >= list.getBoundingClientRect().left - 0.5 };
        })()
    JS);

    expect($strip)->toBe(['first' => 'Personal', 'scrollLeft' => 0, 'inside' => true]);
    $page->assertNoAccessibilityIssues();
});
