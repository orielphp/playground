<?php

declare(strict_types=1);

use App\Enums\HR\EmploymentType;
use App\Models\HR\Employee;
use App\Models\HR\Timesheet;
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

it('opens Deactivate from v5\'s tableAction address with focus inside, cancels without a request and confirms with one', function (string $mode) {
    $employee = Employee::factory()->create(['name' => 'Grace Hopper', 'is_active' => true]);
    $address = "/hr/employees?tableAction=toggle_active&tableActionRecord={$employee->id}";
    $record = <<<'JS'
        (() => {
            window.__hrRequests = [];
            const send = XMLHttpRequest.prototype.send;
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) { this.__hr = [String(method).toUpperCase(), new URL(String(url), location.href).pathname]; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function () { window.__hrRequests.push(this.__hr); return send.apply(this, arguments); };
        })()
    JS;

    $page = withoutMotion(visit($address)->{$mode}());
    awaitDialogOpen($page)->assertSee('Deactivate');
    eventually(fn () => expect($page->script('document.querySelector(\'[role="alertdialog"]\').contains(document.activeElement)'))->toBeTrue());
    $page->assertNoAccessibilityIssues();

    $page->script($record);
    $page->click('[role="alertdialog"] button >> text=Cancel');
    awaitDialogClosed($page);
    expect($page->script('location.search'))->toBe('')
        ->and($page->script('window.__hrRequests'))->toBe([])
        ->and($employee->fresh()->is_active)->toBeTrue();

    $page = withoutMotion(visit($address)->{$mode}());
    awaitDialogOpen($page);
    $page->script($record);
    $page->click('[role="alertdialog"] button >> text=Confirm');
    awaitDialogClosed($page);

    eventually(fn () => expect($employee->fresh()->is_active)->toBeFalse());
    $page->assertSee('Employee deactivated');
    expect(array_values(array_filter((array) $page->script('window.__hrRequests'), fn (mixed $request): bool => ((array) $request)[0] === 'POST')))
        ->toBe([['POST', "/hr/employees/_oriel/call/toggle_active/{$employee->id}"]]);
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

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

it('keeps the list\'s overflow inside its own box at 1280, every column drawn and the row menu reachable', function () {
    $this->seed(HrSeeder::class);

    $page = awaitMounted(visit('/hr/employees'));
    resizeAndSettle($page, 1280);

    expect(listReach($page))->toBe(['pageOverflow' => 0, 'boxOverflows' => true, 'actionsReachable' => true, 'headers' => ['Name', 'Email', 'Department', 'Job title', 'Employment type', 'Salary', 'Hire date', 'Active', 'Actions']]);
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
    $page->assertNoAccessibilityIssues();
});

it('shapes the phone typed key by key to its mask, and saves what the field showed', function () {
    $employee = Employee::factory()->create(['phone' => null]);

    $page = withoutMotion(visit("/hr/employees/{$employee->id}/edit"))
        ->click(hrEmployeeField('Phone'))
        // One key press at a time, as a reader types; type() fills the value at once. The x is dropped by the pattern.
        ->keys(hrEmployeeField('Phone'), str_split('2025550123x9'));

    expect($page->value(hrEmployeeField('Phone')))->toBe('(202) 555-0123');

    $page->click('button[type="submit"] >> text="Save changes"')->assertSee('Saved');

    expect($employee->fresh()->phone)->toBe('(202) 555-0123');
    $page->assertNoJavaScriptErrors();
});

it('draws the select\'s "Clear selection" cross inside its control while it holds a value, and scans clean', function () {
    $employee = Employee::factory()->create();

    $page = withoutMotion(visit("/hr/employees/{$employee->id}/edit"))->click('[role="tab"] >> text=Employment');
    $place = $page->script(<<<'JS'
        (() => {
            const field = document.querySelector('[data-oriel-select="department_id"]').closest('[data-slot="field"]');
            const cross = field.querySelectorAll('button[aria-label="Clear selection"]');
            const control = field.querySelector('input[role="combobox"]').parentElement.getBoundingClientRect();
            const box = cross[0]?.getBoundingClientRect();
            return { crosses: cross.length, inside: box !== undefined && box.left >= control.left && box.right <= control.right && box.top >= control.top && box.bottom <= control.bottom, held: field.querySelector('input[role="combobox"]').value };
        })()
    JS);

    expect($place)->toBe(['crosses' => 1, 'inside' => true, 'held' => $employee->department->name]);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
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

it('gives the select page checkbox a target axe passes, at least 4px clear of the first sort button, wide and narrow', function (int $width) {
    Employee::factory()->count(3)->create();
    $page = resizeAndSettle(withoutMotion(visit('/hr/employees')), $width);
    $page->assertPresent('th > [data-slot="table-select-page"]');

    $gap = $page->script(<<<'JS'
        (() => {
            const box = document.querySelector('th > [data-slot="table-select-page"]').getBoundingClientRect();
            const sort = [...document.querySelectorAll('thead th button')].find((button) => button.getBoundingClientRect().left >= box.right);
            return sort.getBoundingClientRect().left - box.right;
        })()
        JS);
    $axe = axeRule($page, 'target-size', 'thead');

    expect($gap)->toBeGreaterThanOrEqual(4)
        ->and($axe['violations'])->toBe([])
        ->and($axe['passes'])->toBeGreaterThan(0);
})->with([1350, 412]);

it('reveals the Employment tab after a failed save and scrolls its empty job title into view, leaving focus where it was', function () {
    $employee = Employee::factory()->create(['job_title' => 'Engineer']);

    $page = awaitMounted(visit("/hr/employees/{$employee->id}/edit"));
    resizeAndSettle($page, 1280, 420);

    $page->click('[data-slot="tabs-trigger"]:has-text("Employment")')
        ->clear('[data-slot="field"]:has(label:text-is("Job title")) input')
        ->click('[data-slot="tabs-trigger"]:has-text("Personal")')
        ->assertMissing('[data-slot="field"]:has(label:text-is("Job title")) input');
    $page->script('window.scrollTo(0, document.documentElement.scrollHeight)');

    $page->click('button[type="submit"] >> text="Save changes"')
        ->assertAttribute('[data-slot="tabs-trigger"]:has-text("Employment")', 'data-state', 'active');

    // v5 scrolls after 200ms, once the tab has revealed the field.
    eventually(fn () => expect($page->script('(() => { const box = [...document.querySelectorAll(\'[data-slot="field"]\')].find((field) => field.querySelector("label")?.textContent.trim().startsWith("Job title"))?.querySelector("input"); const rect = box.getBoundingClientRect(); return rect.top >= 0 && rect.bottom <= innerHeight; })()'))->toBeTrue());

    expect($page->script('document.activeElement?.closest(\'[data-slot="field"]\') === null'))->toBeTrue()
        ->and($employee->fresh()->job_title)->toBe('Engineer');
    $page->assertNoJavaScriptErrors();
});

it('remembers a hidden timesheet column across employees, and Reset to default brings it back on both', function () {
    [$ada, $grace] = Employee::factory()->count(2)->create();
    foreach ([$ada, $grace] as $employee) {
        Timesheet::factory()->create(['employee_id' => $employee->id]);
    }

    $dateHeader = 'th[data-oriel-col-key="date"]';
    // One page throughout: the choice lives in that browser's storage, and a second visit() is a second browser.
    $page = withoutMotion(visit("/hr/employees/{$ada->id}/edit"));
    $timesheets = fn (Employee $employee) => withoutMotion($page->navigate("/hr/employees/{$employee->id}/edit"))
        ->click('[data-oriel-tab-trigger="timesheets"]')
        ->assertPresent('th[data-oriel-col-key="project.name"]');
    $openManager = fn () => $page->click('[data-slot="table-column-manager-trigger"]')->assertVisible('[data-slot="table-column-manager-apply"]');

    $timesheets($ada)->assertPresent($dateHeader);
    $openManager()->click('[aria-label="Toggle Date"]')->click('[data-slot="table-column-manager-apply"]')->assertMissing($dateHeader);

    // The table is one table on every record, so the choice follows the reader to the next page.
    $timesheets($grace)->assertMissing($dateHeader);
    $openManager()->click('[data-slot="table-column-manager-reset"]')->assertPresent($dateHeader);

    $timesheets($ada)->assertPresent($dateHeader);
    $page->assertNoJavaScriptErrors();
});
