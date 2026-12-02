<?php

use App\Enums\HR\ExpenseStatus;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Models\HR\Expense;
use App\Models\HR\ExpenseLine;
use App\Models\HR\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

// The HR routes answer the refusals ADR-0155 gives the routes `routes()` registers: `viewAny`
// first, then each write's own ability. Each case checks nothing was written.

/** @return array<string, array{0: string, 1: string, 2: Closure(): array<string, mixed>}> */
function hrTableRoutes(): array
{
    return [
        'department create' => ['post', '/hr/departments/_oriel/call/create', fn (): array => ['name' => 'Refused', 'slug' => 'refused', 'budget' => '1', 'headcount_limit' => 1]],
        'department update' => ['post', '/hr/departments/_oriel/call/edit/{department}', fn (): array => ['name' => 'Refused', 'slug' => 'refused', 'budget' => '1', 'headcount_limit' => 1]],
        'department budget' => ['post', '/hr/departments/_oriel/call/adjust_budget/{department}', fn (): array => ['budget' => '1']],
        'department toggle active' => ['post', '/hr/departments/_oriel/call/toggle_active/{department}', fn (): array => []],
        'department replicate' => ['post', '/hr/departments/_oriel/call/replicate/{department}', fn (): array => []],
        'department delete' => ['post', '/hr/departments/_oriel/call/delete/{department}', fn (): array => []],
        'department bulk delete' => ['post', '/hr/departments/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'employee toggle active' => ['post', '/hr/employees/_oriel/call/toggle_active/{employee}', fn (): array => []],
        'employee department' => ['post', '/hr/employees/_oriel/call/change_department/{employee}', fn (): array => ['department_id' => '{inactive}']],
        'employee bulk department' => ['post', '/hr/employees/_oriel/call/change_department?bulk=1', fn (): array => ['mode' => 'all', 'department_id' => '{inactive}']],
        'employee bulk active' => ['post', '/hr/employees/_oriel/call/toggle_active?bulk=1', fn (): array => ['mode' => 'all', 'is_active' => '0']],
        'employee delete' => ['post', '/hr/employees/_oriel/call/delete/{employee}', fn (): array => []],
        'employee bulk delete' => ['post', '/hr/employees/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'leave approve' => ['post', '/hr/leave-requests/_oriel/call/approve/{leave}', fn (): array => []],
        'leave reject' => ['post', '/hr/leave-requests/_oriel/call/reject/{leave}', fn (): array => ['reviewer_notes' => 'Refused']],
        'leave status cell' => ['patch', '/hr/leave-requests/{leave}/cell', fn (): array => ['column' => 'status', 'value' => 'taken']],
        'leave bulk approve' => ['post', '/hr/leave-requests/_oriel/call/approve?bulk=1', fn (): array => ['mode' => 'all']],
        'leave bulk reject' => ['post', '/hr/leave-requests/_oriel/call/reject?bulk=1', fn (): array => ['mode' => 'all', 'reviewer_notes' => 'Refused']],
        'leave delete' => ['post', '/hr/leave-requests/_oriel/call/delete/{leave}', fn (): array => []],
        'leave bulk delete' => ['post', '/hr/leave-requests/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'expense submit' => ['post', '/hr/expenses/_oriel/call/submit/{draft}', fn (): array => []],
        'expense approve' => ['post', '/hr/expenses/_oriel/call/approve/{submitted}', fn (): array => []],
        'expense reject' => ['post', '/hr/expenses/_oriel/call/reject/{submitted}', fn (): array => ['rejection_reason' => 'Refused']],
        'expense reimburse' => ['post', '/hr/expenses/_oriel/call/reimburse/{approved}', fn (): array => []],
        'expense flag' => ['post', '/hr/expenses/_oriel/call/flag/{draft}', fn (): array => ['flag_reason' => 'Refused']],
        'expense delete' => ['post', '/hr/expenses/_oriel/call/delete/{draft}', fn (): array => []],
        'expense bulk delete' => ['post', '/hr/expenses/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
    ];
}

/** @return array{department: Department, inactive: Department, employee: Employee, idle: Employee, leave: LeaveRequest, draft: Expense, submitted: Expense, approved: Expense, snapshot: Closure(): array<string, mixed>} */
function hrAuthorizationRecords(): array
{
    $department = Department::factory()->create(['is_active' => true, 'budget' => 100]);

    return [
        'department' => $department,
        'inactive' => Department::factory()->create(['is_active' => false]),
        'employee' => Employee::factory()->create(['department_id' => $department->id, 'is_active' => true]),
        'idle' => Employee::factory()->create(['department_id' => $department->id, 'is_active' => false]),
        'leave' => LeaveRequest::factory()->create(),
        'draft' => ExpenseLine::factory()->create()->expense,
        'submitted' => Expense::factory()->create(['status' => ExpenseStatus::Submitted]),
        'approved' => Expense::factory()->create(['status' => ExpenseStatus::Approved]),
        'snapshot' => fn (): array => [
            Department::query()->get(['id', 'name', 'budget', 'is_active'])->toArray(),
            Employee::withTrashed()->get(['id', 'department_id', 'is_active', 'deleted_at'])->toArray(),
            LeaveRequest::query()->get(['id', 'status', 'reviewer_notes', 'days_requested'])->toArray(),
            Expense::query()->get(['id', 'status', 'notes', 'total_amount', 'receipt_path'])->toArray(),
        ],
    ];
}

/** @param  array<string, mixed>  $records */
function hrRouteUrl(string $url, array $records): string
{
    return strtr($url, ['{department}' => $records['department']->id, '{inactive}' => $records['inactive']->id, '{employee}' => $records['employee']->id, '{idle}' => $records['idle']->id, '{leave}' => $records['leave']->id, '{draft}' => $records['draft']->id, '{submitted}' => $records['submitted']->id, '{approved}' => $records['approved']->id]);
}

/**
 * @param  array<string, mixed>  $body
 * @param  array<string, mixed>  $records
 * @return array<string, mixed>
 */
function hrBody(array $body, array $records): array
{
    return array_map(fn (mixed $value): mixed => is_string($value) ? hrRouteUrl($value, $records) : $value, $body);
}

it('answers 403 on every HR route for a reader viewAny refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = hrAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);

    $this->json($method, hrRouteUrl($url, $records), hrBody($body(), $records))->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(hrTableRoutes());

it('answers every HR route for a reader the policies allow, the positive control beside each refusal', function (string $method, string $url, Closure $body) {
    $records = hrAuthorizationRecords();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (): bool => true);

    $status = $this->json($method, hrRouteUrl($url, $records), hrBody($body(), $records))->status();

    expect($status)->toBeIn([200, 302]);
})->with(hrTableRoutes());

it('answers 403 on each row write for a reader update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = hrAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->json($method, hrRouteUrl($url, $records), hrBody($body(), $records))->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_intersect_key(hrTableRoutes(), array_flip(['department prefill', 'department update', 'department budget', 'department toggle active', 'employee toggle active', 'employee department', 'leave approve', 'leave reject', 'leave status cell', 'expense submit', 'expense approve', 'expense reject', 'expense reimburse', 'expense flag'])));

// Code review P1-06: a bulk write asks update of each selected record through authorizeIndividualRecords(), as v5 does, so a refused record is left out of the write rather than the whole request answering 403.
it('leaves out of a bulk write every record update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = hrAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->json($method, hrRouteUrl($url, $records), hrBody($body(), $records))
        ->assertRedirect();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_intersect_key(hrTableRoutes(), array_flip(['employee bulk department', 'employee bulk active', 'leave bulk approve', 'leave bulk reject'])));

it('answers 403 on the write each other ability guards, and writes nothing', function (string $ability, string $route) {
    $records = hrAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === $ability ? false : null);
    [$method, $url, $body] = hrTableRoutes()[$route];

    $this->json($method, hrRouteUrl($url, $records), hrBody($body(), $records))->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with([
    'department create' => ['create', 'department create'],
    'department delete' => ['delete', 'department delete'],
    'department bulk delete' => ['deleteAny', 'department bulk delete'],
    'employee delete' => ['delete', 'employee delete'],
    'employee bulk delete' => ['deleteAny', 'employee bulk delete'],
    'leave delete' => ['delete', 'leave delete'],
    'expense delete' => ['delete', 'expense delete'],
    'leave bulk delete' => ['deleteAny', 'leave bulk delete'],
    'expense bulk delete' => ['deleteAny', 'expense bulk delete'],
]);

it('answers 403 on the employee resource routes for the ability each asks, and writes nothing', function (string $ability, string $method, string $url) {
    $records = hrAuthorizationRecords();
    $records['idle']->delete();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === $ability ? false : null);

    $this->json($method, hrRouteUrl($url, $records), ['name' => 'Refused'])->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with([
    'list' => ['viewAny', 'get', '/hr/employees'],
    'departments list' => ['viewAny', 'get', '/hr/departments'],
    'tab badges' => ['viewAny', 'get', '/hr/employees/_oriel/tab-badges/employees'],
    'options' => ['viewAny', 'get', '/hr/employees/options/department_id'],
    'create' => ['create', 'post', '/hr/employees'],
    'update' => ['update', 'put', '/hr/employees/{employee}'],
    'delete' => ['delete', 'delete', '/hr/employees/{employee}'],
    'restore' => ['restore', 'put', '/hr/employees/{idle}/restore'],
    'force delete' => ['forceDelete', 'delete', '/hr/employees/{idle}/force'],
    'leave list' => ['viewAny', 'get', '/hr/leave-requests'],
    'leave tab badges' => ['viewAny', 'get', '/hr/leave-requests/_oriel/tab-badges/leave-requests'],
    'leave view' => ['view', 'get', '/hr/leave-requests/{leave}'],
    'leave create' => ['create', 'post', '/hr/leave-requests'],
    'leave update' => ['update', 'put', '/hr/leave-requests/{leave}'],
    'leave edit page' => ['update', 'get', '/hr/leave-requests/{leave}/edit'],
    'leave delete' => ['delete', 'delete', '/hr/leave-requests/{leave}'],
    'expenses list' => ['viewAny', 'get', '/hr/expenses'],
    'expense receipt upload' => ['viewAny', 'post', '/hr/expenses/receipts'],
    'expense view' => ['view', 'get', '/hr/expenses/{draft}'],
    'expense create' => ['create', 'post', '/hr/expenses'],
    'expense update' => ['update', 'put', '/hr/expenses/{draft}'],
    'expense delete' => ['delete', 'delete', '/hr/expenses/{draft}'],
]);

it('hides the department Replicate preset from a reader replicate refuses, as v5 does, and refuses its call with 403, copying nothing', function () {
    $records = hrAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === 'replicate' ? false : null);

    $rows = findFirstNodeOfType(shopProps('/hr/departments')['envelope']['schema'], 'table')['props']['rows'];

    // The positive control: only Replicate is hidden.
    expect(array_unique(array_merge(...array_map(fn (array $row): array => $row['_hiddenActions'] ?? [], $rows))))->toBe(['replicate']);

    $this->json('post', hrRouteUrl('/hr/departments/_oriel/call/replicate/{department}', $records))->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
});

// Code review P1-06: the row writes ask update through authorize(), so a reader it refuses is not shown them, where a before() check drew them and refused only on submit.
it('hides the department row writes from a reader update refuses, and draws them for one it allows', function () {
    hrAuthorizationRecords();
    $this->actingAs(User::factory()->create());
    $hidden = function (): array {
        $rows = findFirstNodeOfType(shopProps('/hr/departments')['envelope']['schema'], 'table')['props']['rows'];

        return array_values(array_unique(array_merge(...array_map(fn (array $row): array => $row['_hiddenActions'] ?? [], $rows))));
    };

    expect($hidden())->toBe([]);

    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    expect($hidden())->toEqualCanonicalizing(['adjust_budget', 'toggle_active', 'edit']);
});
