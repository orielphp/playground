<?php

use App\Enums\HR\EmploymentType;
use App\Enums\HR\LeaveStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Models\HR\LeaveRequest;
use App\Models\HR\Project;
use App\Models\HR\Timesheet;
use Carbon\CarbonImmutable;
use Oriel\Oriel\Page;

// The HR employees resource at the envelope layer: list, tabs and stats, the row and bulk writes,
// the create and edit form with its live pay swap, and the two read only managers.

/** @return array<string, mixed> The employees table's props. */
function hrEmployeesTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/hr/employees'.$query)['envelope']['schema'], 'table')['props'];
}

it('lists the demo\'s columns by name, each row linking to its edit page, with the deferred filters', function () {
    $sales = Department::factory()->create(['name' => 'Sales']);
    Employee::factory()->create(['name' => 'Zoe', 'department_id' => $sales->id, 'employment_type' => EmploymentType::Contractor, 'salary' => null, 'hourly_rate' => 80]);
    $ada = Employee::factory()->create(['name' => 'Ada', 'department_id' => null, 'employment_type' => EmploymentType::FullTime, 'salary' => 75114.22]);

    $table = hrEmployeesTable();

    expect(array_column($table['columns'], 'key'))->toBe(['name', 'email', 'department.name', 'job_title', 'employment_type', 'salary', 'team_color', 'hire_date', 'is_active'])
        ->and(array_column($table['columns'], 'label'))->toBe(['Name', 'Email', 'Department', 'Job title', 'Employment type', 'Salary', 'Team color', 'Hire date', 'Active'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => (bool) ($column['toggleable'] ?? false)), 'key'))->toBe(['department.name', 'job_title', 'salary', 'team_color', 'hire_date'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => (bool) ($column['toggledHiddenByDefault'] ?? false)), 'key'))->toBe(['team_color'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => isset($column['visibleFrom'])), 'visibleFrom', 'key'))->toBe([])
        ->and(array_column($table['rows'], 'name'))->toBe(['Ada', 'Zoe'])
        ->and($table['rows'][0])->toMatchArray(['department.name' => null, 'salary' => '$75,114.22', '_url' => "/hr/employees/{$ada->id}/edit"])
        ->and(collect($table['columns'])->firstWhere('key', 'department.name')['placeholder'])->toBe('No department')
        ->and($table['rows'][0]['employment_type'])->toBe(['value' => 'Full Time', 'color' => 'success', 'icon' => 'users'])
        ->and($table['rows'][1]['employment_type'])->toBe(['value' => 'Contractor', 'color' => 'warning', 'icon' => 'briefcase'])
        ->and($table['rows'][1]['salary'] ?? null)->toBeNull()
        ->and(array_column($table['filters'], 'name'))->toBe(['employment_type', 'department', 'is_active', 'trashed'])
        ->and($table['pagination']['pageOptions'])->toBe([5, 10, 25, 50])
        ->and($table['emptyStateHeading'])->toBe('No employees');
});

it('builds the table once on the first paint and reads the departments once for both Change department modals', function () {
    $paint = queriesOn(queriesDuring(fn () => shopProps('/hr/employees')), 'hr_departments');

    // The department filter's options, read once because the stats read the table's query only when drawn, then the one list the row and bulk modals' selects share.
    expect($paint)->toBe(['select "name", "id" from "hr_departments"', 'select "name", "id" from "hr_departments"']);
});

it('heads the list with Leave requests, badged with the pending count in amber, before New employee', function () {
    LeaveRequest::factory()->count(2)->create(['status' => LeaveStatus::Pending]);
    LeaveRequest::factory()->create(['status' => LeaveStatus::Approved]);

    $header = shopHeaderActions('/hr/employees');

    expect(hrLabels($header))->toBe(['Leave requests', 'New employee'])
        ->and($header[0]['props'])->toMatchArray(['color' => 'gray', 'icon' => 'calendar', 'badge' => '2', 'badgeColor' => 'warning', 'url' => '/hr/leave-requests'])
        ->and($header[1]['props']['url'])->toBe('/hr/employees/create');
});

it('tabs the list into All, Active and Inactive with the demo\'s badge colours, the tab riding the url', function () {
    Employee::factory()->count(2)->create(['is_active' => true]);
    Employee::factory()->create(['name' => 'Idle', 'is_active' => false]);

    $table = hrEmployeesTable();
    $inactive = hrEmployeesTable('?tab=inactive');

    expect(array_map(fn (array $tab): array => [$tab['key'], $tab['label']], $table['tabs']))->toBe([['', 'All'], ['active', 'Active'], ['inactive', 'Inactive']])
        ->and($this->getJson('/hr/employees/_oriel/tab-badges/employees')->assertOk()->json())->toBe([
            '' => ['label' => '3'],
            'active' => ['label' => '2', 'color' => 'success'],
            'inactive' => ['label' => '1', 'color' => 'gray'],
        ])
        ->and(array_column($inactive['rows'], 'name'))->toBe(['Idle'])
        ->and(collect($inactive['tabs'])->firstWhere('active', true)['key'])->toBe('inactive');
});

it('draws the demo\'s four stats over the table\'s set, with no descriptions or charts', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00'));
    Employee::factory()->create(['is_active' => true, 'salary' => 90000, 'hire_date' => '2024-11-26']);
    Employee::factory()->create(['is_active' => false, 'salary' => 60001, 'hire_date' => '2025-11-26']);
    Employee::factory()->create(['is_active' => true, 'salary' => null, 'employment_type' => EmploymentType::Intern, 'hire_date' => '2026-11-26']);

    $stats = fn (string $query): array => collect($query === '' ? shopHeaderWidgets('/hr/employees') : shopHeaderWidgetsAfterTableVisit('/hr/employees'.$query))
        ->map(fn (array $stat): array => [$stat['props']['label'], $stat['props']['value'], isset($stat['props']['description']) || isset($stat['props']['chart'])])->all();

    expect($stats(''))->toBe([
        ['Total Employees', 3, false],
        ['Active Employees', 2, false],
        ['Avg Salary', '$75,001', false],
        ['Avg Tenure', '1.0 years', false],
    ])
        ->and($stats('?tab=inactive')[0][1])->toBe(1);
});

it('draws the row menu with one active toggle confirming per record, and the three bulk actions', function () {
    Employee::factory()->create(['name' => 'Ada', 'is_active' => true]);
    Employee::factory()->create(['name' => 'Bo', 'is_active' => false]);

    $table = hrEmployeesTable();
    $menu = $table['recordActions'][0]['children'];

    expect(array_column($menu, 'key'))->toBe(['view_profile', 'edit', 'toggle_active', 'change_department', 'delete'])
        ->and(array_map(fn (array $action): bool => $action['props']['confirm'] ?? false, $menu))->toBe([false, false, true, false, true])
        ->and($menu[2]['props']['action'])->toBe('/hr/employees/_oriel/call/toggle_active/{key}')
        ->and($menu[0]['props'])->toMatchArray(['icon' => 'eye', 'color' => 'gray'])
        ->and($menu[0]['props']['modal'])->toMatchArray(['heading' => 'View profile', 'width' => '4xl', 'slideOver' => true])
        ->and($menu[3]['props']['modal'])->toMatchArray(['width' => 'md', 'submitLabel' => 'Save'])->not->toHaveKey('prefill')
        ->and($menu[3]['props']['action'])->toBe('/hr/employees/_oriel/call/change_department/{key}')
        // As the demo's toggle_active: the label, icon, colour and heading follow each record, and the confirmation keeps v5's triangle.
        ->and($menu[2]['props']['modal']['icon'] ?? null)->toBe('triangle-alert')
        ->and(array_column(array_column($table['rows'], '_actionProps'), 'toggle_active'))->toBe([
            ['label' => 'Deactivate', 'color' => 'danger', 'icon' => 'x', 'modal' => ['heading' => 'Deactivate']],
            ['label' => 'Activate', 'color' => 'success', 'icon' => 'check', 'modal' => ['heading' => 'Activate']],
        ])
        ->and(array_column($table['rows'], '_hiddenActions'))->toBe([])
        ->and(hrLabels($table['toolbarActions']))->toBe(['Change department', 'Toggle active', 'Delete selected'])
        ->and(array_map(fn (array $action): ?string => $action['props']['color'] ?? null, $table['toolbarActions']))->toBe(['gray', 'warning', 'danger']);
});

it('shows a row\'s profile in the View profile slide over', function () {
    $employee = Employee::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com', 'phone' => '(202) 555-0199', 'job_title' => 'Rear admiral', 'employment_type' => 'full_time', 'salary' => 91000, 'hire_date' => '2024-03-01', 'department_id' => Department::factory()->create(['name' => 'Navy'])->id]);

    $answer = $this->post('/hr/employees/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'view_profile', Page::REACTIVE_RECORD_KEY => (string) $employee->id],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(json_encode($answer))->toContain('Grace Hopper')->toContain('grace@example.com')->toContain('(202) 555-0199')->toContain('Navy')->toContain('Rear admiral')
        ->toContain('Full Time')->toContain('$91,000.00')->toContain('Mar 1, 2024')->toContain('Is active');
});

it('draws the create form as the demo\'s three tabs, Full Time and today preselected', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00'));
    $schema = shopProps('/hr/employees/create')['envelope']['schema'];
    $tabs = findFirstNodeOfType($schema, 'tabs');

    expect(array_map(fn (array $tab): array => [$tab['props']['label'], $tab['props']['icon']], $tabs['children']))->toBe([['Personal', 'user'], ['Employment', 'briefcase'], ['Documents & Metadata', 'file-text']])
        ->and(shopFieldNames($schema))->toBe(['name', 'email', 'phone', 'date_of_birth', 'team_color', 'skills', 'department_id', 'job_title', 'employment_type', 'hire_date', 'salary', 'is_active', 'metadata'])
        ->and(findFirstNodeNamed($schema, 'toggle-buttons', 'employment_type')['props']['default'])->toBe('full_time')
        ->and(findFirstNodeNamed($schema, 'date-picker', 'hire_date')['props']['default'])->toBe('2026-11-26')
        ->and(findFirstNodeNamed($schema, 'checkbox-list', 'skills')['props']['columns'])->toBe(5)
        ->and(findFirstNodeNamed($schema, 'text-input', 'phone')['props'])->toMatchArray(['mask' => '(999) 999-9999'])
        ->and(findFirstNodeNamed($schema, 'text-input', 'salary')['props'])->toMatchArray(['minValue' => 0, 'maxValue' => 99999999.99])
        ->and(array_column(findFirstNodeNamed($schema, 'checkbox-list', 'skills')['props']['options'], 'label'))->toBe(['PHP', 'Laravel', 'JavaScript', 'TypeScript', 'React', 'Vue.js', 'Python', 'SQL', 'Docker', 'AWS'])
        ->and(findFirstNodeNamed($schema, 'key-value', 'metadata')['props'])->toMatchArray(['keyLabel' => 'Property', 'valueLabel' => 'Value', 'reorderable' => true]);
});

it('swaps Salary for Hourly rate as the employment type changes, without saving', function (string $type, string $shown, string $hidden) {
    $schema = $this->postJson('/hr/employees/create/_oriel/reactive', [
        Page::REACTIVE_KEY => ['state' => ['employment_type' => $type], 'updated' => 'employment_type', Page::REACTIVE_FORM_KEY => '/hr/employees'],
    ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');

    expect(shopFieldNames($schema))->toContain($shown)->not->toContain($hidden);
})->with([
    'contractor' => ['contractor', 'hourly_rate', 'salary'],
    'intern' => ['intern', 'hourly_rate', 'salary'],
    'part time' => ['part_time', 'salary', 'hourly_rate'],
]);

it('creates and updates an employee, refusing a taken email', function () {
    Employee::factory()->create(['email' => 'taken@example.com']);
    $department = Department::factory()->create();
    $valid = ['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'job_title' => 'Analyst', 'employment_type' => 'full_time', 'hire_date' => '2026-01-05', 'salary' => '90000', 'is_active' => true, 'department_id' => $department->id, 'skills' => ['PHP', 'SQL'], 'metadata' => ['Desk' => '4B']];

    $this->post('/hr/employees', [...$valid, 'email' => 'taken@example.com'])->assertSessionHasErrors('email');
    $this->post('/hr/employees', $valid)->assertSessionHasNoErrors()->assertRedirect();

    $ada = Employee::query()->where('email', 'ada@example.com')->sole();
    expect($ada->only(['name', 'employment_type', 'salary', 'skills', 'metadata']))->toEqual(['name' => 'Ada Lovelace', 'employment_type' => EmploymentType::FullTime, 'salary' => '90000.00', 'skills' => ['PHP', 'SQL'], 'metadata' => ['Desk' => '4B']]);

    $this->put("/hr/employees/{$ada->id}", [...$valid, 'job_title' => 'Lead analyst'])->assertSessionHasNoErrors();
    expect($ada->fresh()->job_title)->toBe('Lead analyst');
});

it('drops the pay field the employment type hides, so a forged salary for a contractor is not written', function () {
    $valid = ['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'job_title' => 'Analyst', 'employment_type' => 'contractor', 'hire_date' => '2026-01-05', 'hourly_rate' => '85', 'salary' => '90000', 'is_active' => true];

    $this->post('/hr/employees', $valid)->assertSessionHasNoErrors()->assertRedirect();

    expect(Employee::query()->sole()->only(['hourly_rate', 'salary']))->toEqual(['hourly_rate' => '85.00', 'salary' => null]);
});

it('draws the edit page with Delete and the two read only managers as tabs, Restore and Force delete only when trashed', function () {
    $employee = Employee::factory()->create(['name' => 'Ada']);
    Timesheet::factory()->create(['employee_id' => $employee->id, 'project_id' => Project::factory()->create(['name' => 'Apollo'])->id, 'date' => '2026-11-02', 'hours' => 7.5, 'total_cost' => 600]);
    LeaveRequest::factory()->create(['employee_id' => $employee->id, 'status' => LeaveStatus::Pending, 'days_requested' => 2]);

    $timesheets = shopManager("/hr/employees/{$employee->id}/edit", 'timesheets')[0]['props'];
    $leave = shopManager("/hr/employees/{$employee->id}/edit", 'leave-requests')[0]['props'];

    expect(hrLabels(shopHeaderActions("/hr/employees/{$employee->id}/edit")))->toBe(['Delete'])
        ->and(shopHeaderActions("/hr/employees/{$employee->id}/edit")[0]['props']['modal']['heading'])->toBe('Delete Ada')
        ->and(array_column($timesheets['columns'], 'key'))->toBe(['project.name', 'date', 'hours', 'is_billable', 'total_cost'])
        ->and($timesheets['rows'][0])->toMatchArray(['project.name' => 'Apollo', 'hours' => '7.5', 'total_cost' => '$600.00'])
        ->and(array_column($leave['columns'], 'key'))->toBe(['type', 'status', 'start_date', 'end_date', 'days_requested'])
        ->and($leave['rows'][0]['days_requested'])->toBe('2.0')
        ->and($leave['rows'][0]['status'])->toMatchArray(['value' => 'Pending', 'color' => 'warning'])
        ->and([$timesheets, $leave])->each->not->toHaveKeys(['recordActions', 'headerActions', 'toolbarActions']);

    $employee->delete();

    expect(hrLabels(shopHeaderActions("/hr/employees/{$employee->id}/edit")))->toBe(['Restore', 'Force delete']);
});

it('toggles an employee inactive and back, telling which way it went', function () {
    $employee = Employee::factory()->create(['is_active' => true]);

    $this->post("/hr/employees/_oriel/call/toggle_active/{$employee->id}")->assertRedirect()->assertSessionHas('oriel::notifications', fn (array $notifications): bool => end($notifications)['title'] === 'Employee deactivated');
    expect($employee->fresh()->is_active)->toBeFalse();

    $this->post("/hr/employees/_oriel/call/toggle_active/{$employee->id}")->assertRedirect()->assertSessionHas('oriel::notifications', fn (array $notifications): bool => end($notifications)['title'] === 'Employee activated');
    expect($employee->fresh()->is_active)->toBeTrue();

    $this->post("/hr/employees/{$employee->id}/deactivate")->assertNotFound();
});

it('changes one employee\'s department from the row through the demo\'s fillForm() and closure, refusing an unknown department', function () {
    [$from, $to] = Department::factory()->count(2)->create();
    $employee = Employee::factory()->create(['department_id' => $from->id]);

    expect(actionModalFill('/hr/employees', 'change_department', $employee))->toBe(['department_id' => $from->id]);

    $this->post("/hr/employees/_oriel/call/change_department/{$employee->id}", ['department_id' => 999])->assertSessionHasErrors('department_id');
    $this->post("/hr/employees/_oriel/call/change_department/{$employee->id}", ['department_id' => $to->id])->assertSessionHasNoErrors()
        // The demo's change_department sends no toast.
        ->assertSessionMissing('oriel::notifications');

    expect($employee->fresh()->department_id)->toBe($to->id);
});

it('changes a selection\'s department from the bulk menu, and toggles a selection active', function () {
    [$from, $to] = Department::factory()->count(2)->create();
    [$a, $b, $c] = Employee::factory()->count(3)->create(['department_id' => $from->id, 'is_active' => true]);
    $a->update(['department_id' => $to->id]);

    $this->post('/hr/employees/_oriel/call/change_department?bulk=1', ['mode' => 'explicit', 'records' => [(string) $b->id], 'department_id' => $to->id])->assertRedirect();
    $this->post('/hr/employees/_oriel/call/toggle_active?bulk=1', ['mode' => 'all', 'deselected' => [(string) $a->id], 'is_active' => '0'])->assertRedirect();

    expect(Employee::query()->orderBy('id')->get(['department_id', 'is_active'])->map->only(['department_id', 'is_active'])->all())->toBe([
        ['department_id' => $to->id, 'is_active' => true],
        ['department_id' => $to->id, 'is_active' => false],
        ['department_id' => $from->id, 'is_active' => false],
    ]);

    $this->post('/hr/employees/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $c->id]])->assertRedirect();
    expect($c->fresh()->trashed())->toBeTrue();
});

it('finds an employee by name, email or job title, with the department as the detail line and the edit link', function () {
    $employee = Employee::factory()->create(['name' => 'Grant Lee', 'email' => 'glee@example.com', 'job_title' => 'Designer', 'department_id' => Department::factory()->create(['name' => 'QA'])->id]);

    foreach (['Grant', 'glee@', 'Designer'] as $term) {
        $results = collect($this->getJson('/oriel/search?search='.urlencode($term))->assertOk()->json('groups'))->keyBy('label')['Employees']['results'];

        expect($results[0])->toMatchArray(['title' => 'Grant Lee', 'details' => ['Department' => 'QA'], 'url' => "/hr/employees/{$employee->id}/edit"]);
    }
});
