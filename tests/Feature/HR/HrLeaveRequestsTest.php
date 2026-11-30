<?php

use App\Enums\HR\LeaveStatus;
use App\Enums\HR\LeaveType;
use App\Models\HR\Employee;
use App\Models\HR\LeaveRequest;
use Carbon\CarbonImmutable;
use Oriel\Oriel\Page;

// The HR leave requests resource at the envelope layer: the list with its tabs, status cell and summary, Approve and Reject from a row, the bulk menu and the view header, the form's live day count, and the view page's infolist.

/** @return array<string, mixed> The leave requests table's props. */
function hrLeaveTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/hr/leave-requests'.$query)['envelope']['schema'], 'table')['props'];
}

it('lists the demo\'s columns newest first, the status a select edited in the cell, with the days summed', function () {
    $ada = Employee::factory()->create(['name' => 'Ada']);
    LeaveRequest::factory()->create(['employee_id' => $ada->id, 'type' => LeaveType::Sick, 'status' => LeaveStatus::Approved, 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'days_requested' => 2]);
    $later = LeaveRequest::factory()->create(['employee_id' => $ada->id, 'type' => LeaveType::Annual, 'start_date' => '2027-01-04', 'end_date' => '2027-01-08', 'days_requested' => 5]);

    $table = hrLeaveTable();
    $status = collect($table['columns'])->firstWhere('key', 'status');

    expect(array_column($table['columns'], 'key'))->toBe(['employee.name', 'type', 'status', 'start_date', 'end_date', 'days_requested', 'approver.name'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => (bool) ($column['toggledHiddenByDefault'] ?? false)), 'key'))->toBe(['approver.name'])
        ->and($status)->toMatchArray(['type' => 'select', 'editable' => ['url' => '/hr/leave-requests/{key}/cell', 'method' => 'patch'], 'selectablePlaceholder' => false])
        ->and(array_column($status['options'], 'value'))->toBe(['pending', 'approved', 'rejected', 'taken', 'cancelled'])
        ->and($table['rows'][0])->toMatchArray(['_key' => (string) $later->id, 'employee.name' => 'Ada', 'start_date' => 'Jan 4, 2027', 'days_requested' => '5.0', 'approver.name' => null, '_url' => "/hr/leave-requests/{$later->id}"])
        ->and(collect($table['columns'])->firstWhere('key', 'approver.name')['placeholder'])->toBe('Not assigned')
        ->and($table['rows'][0]['type'])->toBe(['value' => 'Annual Leave', 'color' => 'success', 'icon' => 'sun'])
        ->and($table['rows'][0]['status'])->toBe(['value' => 'pending'])
        ->and($table['summaries'])->toBe([['heading' => 'Total', 'values' => ['days_requested' => '7']]])
        ->and($table['filters'] ?? [])->toBe([]);
});

it('sums this page and all leave requests separately once they span two pages', function () {
    LeaveRequest::factory()->count(6)->create(['days_requested' => 2]);

    expect(hrLeaveTable('?per_page=5')['summaries'])->toBe([
        ['heading' => 'This page', 'values' => ['days_requested' => '10']],
        ['heading' => 'Total', 'values' => ['days_requested' => '12']],
    ]);
});

it('tabs the list by status with the demo\'s badge colours, the tab riding the url', function () {
    LeaveRequest::factory()->count(2)->create(['status' => LeaveStatus::Pending]);
    LeaveRequest::factory()->create(['status' => LeaveStatus::Taken, 'reason' => 'Taken one']);

    $taken = hrLeaveTable('?tab=taken');

    expect(array_map(fn (array $tab): array => [$tab['key'], $tab['label']], hrLeaveTable()['tabs']))->toBe([['', 'All'], ['pending', 'Pending'], ['approved', 'Approved'], ['rejected', 'Rejected'], ['taken', 'Taken'], ['cancelled', 'Cancelled']])
        ->and($this->getJson('/hr/leave-requests/_oriel/tab-badges/leave-requests')->assertOk()->json())->toBe([
            '' => ['label' => '3'],
            'pending' => ['label' => '2', 'color' => 'warning'],
            'approved' => ['label' => '0', 'color' => 'success'],
            'rejected' => ['label' => '0', 'color' => 'danger'],
            'taken' => ['label' => '1', 'color' => 'info'],
            'cancelled' => ['label' => '0', 'color' => 'gray'],
        ])
        ->and($taken['rows'])->toHaveCount(1)
        ->and(collect($taken['tabs'])->firstWhere('active', true)['key'])->toBe('taken');
});

it('draws Approve and Reject only on a pending row, then View, Edit and Delete, and the three bulk actions', function () {
    LeaveRequest::factory()->create(['status' => LeaveStatus::Pending, 'start_date' => '2027-02-01', 'end_date' => '2027-02-01']);
    LeaveRequest::factory()->create(['status' => LeaveStatus::Approved, 'start_date' => '2027-01-01', 'end_date' => '2027-01-01']);

    $table = hrLeaveTable();
    $menu = $table['recordActions'][0]['children'];

    expect(hrLabels($menu))->toBe(['Approve', 'Reject', 'View', 'Edit', 'Delete'])
        ->and(array_map(fn (array $action): ?string => $action['props']['color'] ?? null, $menu))->toBe(['success', 'danger', 'gray', 'primary', 'danger'])
        ->and($menu[0]['props']['confirm'])->toBeTrue()
        ->and($menu[1]['props']['modal'])->toMatchArray(['width' => 'md', 'submitLabel' => 'Reject'])
        ->and(array_map(fn (array $row): ?array => $row['_hiddenActions'] ?? null, $table['rows']))->toBe([null, ['approve', 'reject']])
        ->and(hrLabels($table['toolbarActions']))->toBe(['Approve', 'Reject', 'Delete selected'])
        ->and(findFirstNodeNamed($table['toolbarActions'][1], 'textarea', 'reviewer_notes'))->not->toBeNull();
});

it('approves and rejects a pending request with the demo\'s toasts, refusing one no longer pending', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00'));
    [$a, $b] = LeaveRequest::factory()->count(2)->create(['status' => LeaveStatus::Pending]);

    $this->post("/hr/leave-requests/_oriel/call/approve/{$a->id}")->assertRedirect()->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Leave request approved');
    expect($a->fresh()->only(['status', 'reviewed_at']))->toEqual(['status' => LeaveStatus::Approved, 'reviewed_at' => now()]);

    $this->post("/hr/leave-requests/_oriel/call/approve/{$a->id}")->assertNotFound();
    $this->post("/hr/leave-requests/_oriel/call/reject/{$a->id}", ['reviewer_notes' => 'Late'])->assertNotFound();
    $this->post("/hr/leave-requests/_oriel/call/reject/{$b->id}")->assertSessionHasErrors('reviewer_notes');
    $this->post("/hr/leave-requests/_oriel/call/reject/{$b->id}", ['reviewer_notes' => 'Busy week'])->assertRedirect()->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Leave request rejected');

    expect($b->fresh()->only(['status', 'reviewer_notes']))->toEqual(['status' => LeaveStatus::Rejected, 'reviewer_notes' => 'Busy week'])
        ->and($a->fresh()->status)->toBe(LeaveStatus::Approved);
});

it('approves or rejects only the pending requests of a selection, and deletes a selection', function () {
    [$pending, $other, $taken] = [
        LeaveRequest::factory()->create(['status' => LeaveStatus::Pending]),
        LeaveRequest::factory()->create(['status' => LeaveStatus::Pending]),
        LeaveRequest::factory()->create(['status' => LeaveStatus::Taken]),
    ];

    $this->post('/hr/leave-requests/_oriel/call/approve?bulk=1', ['mode' => 'explicit', 'records' => [(string) $pending->id, (string) $taken->id]])->assertRedirect();
    $this->post('/hr/leave-requests/_oriel/call/reject?bulk=1', ['mode' => 'all'])->assertSessionHasErrors('reviewer_notes');
    $this->post('/hr/leave-requests/_oriel/call/reject?bulk=1', ['mode' => 'all', 'reviewer_notes' => 'Freeze'])->assertRedirect();

    expect([$pending->fresh()->status, $other->fresh()->status, $taken->fresh()->status])->toBe([LeaveStatus::Approved, LeaveStatus::Rejected, LeaveStatus::Taken])
        ->and($other->fresh()->reviewer_notes)->toBe('Freeze');

    $this->post('/hr/leave-requests/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $taken->id]])->assertRedirect();
    expect(LeaveRequest::query()->count())->toBe(2);
});

it('writes the status from its cell, answering the new cell, and refuses a value outside the enum or an empty one', function () {
    $request = LeaveRequest::factory()->create(['status' => LeaveStatus::Pending]);

    $this->patchJson("/hr/leave-requests/{$request->id}/cell", ['column' => 'status', 'value' => 'taken'])
        ->assertOk()
        ->assertJsonPath('cell', ['value' => 'taken']);
    expect($request->fresh()->status)->toBe(LeaveStatus::Taken);

    $this->patchJson("/hr/leave-requests/{$request->id}/cell", ['column' => 'status', 'value' => 'lost'])->assertUnprocessable();
    $this->patchJson("/hr/leave-requests/{$request->id}/cell", ['column' => 'status', 'value' => ''])->assertUnprocessable();
    $this->patchJson("/hr/leave-requests/{$request->id}/cell", ['column' => 'reason', 'value' => 'Forged'])->assertUnprocessable();

    expect($request->fresh()->only(['status', 'reason']))->toBe(['status' => LeaveStatus::Taken, 'reason' => $request->reason]);
});

it('draws the create form as Leave Details only, and the edit form with the Review section, View and Delete', function () {
    $request = LeaveRequest::factory()->create();

    $create = shopProps('/hr/leave-requests/create')['envelope']['schema'];
    $edit = shopProps("/hr/leave-requests/{$request->id}/edit")['envelope']['schema'];

    expect(shopFieldNames($create))->toBe(['employee_id', 'type', 'start_date', 'end_date', 'start_time', 'end_time', 'days_requested', 'reason'])
        ->and(findFirstNodeNamed($create, 'text-input', 'days_requested')['props'])->toMatchArray(['disabled' => true, 'step' => 0.5])
        ->and(findFirstNodeNamed($create, 'time-picker', 'start_time')['props']['label'])->toBe('Start time (half days)')
        ->and(shopFieldNames($edit))->toBe(['employee_id', 'type', 'start_date', 'end_date', 'start_time', 'end_time', 'days_requested', 'reason', 'status', 'approver_id', 'reviewer_notes'])
        ->and(json_encode($edit))->toContain('Note: Approving this request will deduct days from the employee\'s leave balance.')
        ->and(hrLabels(shopHeaderActions("/hr/leave-requests/{$request->id}/edit")))->toBe(['View', 'Delete'])
        ->and(shopHeaderActions("/hr/leave-requests/{$request->id}/edit")[0]['props']['url'])->toBe("/hr/leave-requests/{$request->id}");
});

it('recomputes the days requested as a date changes, without saving', function (array $state, string $updated, ?string $days) {
    $schema = $this->postJson('/hr/leave-requests/create/_oriel/reactive', [
        Page::REACTIVE_KEY => ['state' => $state, 'updated' => $updated, Page::REACTIVE_FORM_KEY => '/hr/leave-requests'],
    ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');

    expect(findFirstNodeNamed($schema, 'text-input', 'days_requested')['props']['default'] ?? null)->toBe($days)
        ->and(LeaveRequest::query()->count())->toBe(0);
})->with([
    'a week' => [['start_date' => '2026-12-07', 'end_date' => '2026-12-11'], 'end_date', '5'],
    'one day' => [['start_date' => '2026-12-07', 'end_date' => '2026-12-07'], 'start_date', '1'],
    'no end yet' => [['start_date' => '2026-12-07'], 'start_date', null],
]);

it('creates and updates a request with the days counted on the server, refusing an end before the start', function () {
    $employee = Employee::factory()->create();
    $valid = ['employee_id' => $employee->id, 'type' => 'annual', 'start_date' => '2026-12-07', 'end_date' => '2026-12-11', 'days_requested' => '99', 'reason' => 'Holiday'];

    $this->post('/hr/leave-requests', [...$valid, 'end_date' => '2026-12-01'])->assertSessionHasErrors('end_date');
    $this->post('/hr/leave-requests', [...$valid, 'status' => 'approved', 'approver_id' => $employee->id, 'reviewer_notes' => 'Forged'])->assertSessionHasNoErrors()->assertRedirect();

    $request = LeaveRequest::query()->sole();
    expect($request->only(['type', 'status', 'days_requested', 'approver_id', 'reviewer_notes']))->toEqual(['type' => LeaveType::Annual, 'status' => LeaveStatus::Pending, 'days_requested' => '5.0', 'approver_id' => null, 'reviewer_notes' => null]);

    $this->put("/hr/leave-requests/{$request->id}", [...$valid, 'end_date' => '2026-12-07', 'status' => 'approved', 'reviewer_notes' => 'Enjoy'])->assertSessionHasNoErrors();
    expect($request->fresh()->only(['status', 'days_requested', 'reviewer_notes']))->toEqual(['status' => LeaveStatus::Approved, 'days_requested' => '1.0', 'reviewer_notes' => 'Enjoy']);
});

it('shows the request in two sections with the demo\'s placeholders, Approve and Reject in the header only while pending', function () {
    $request = LeaveRequest::factory()->create(['employee_id' => Employee::factory()->create(['name' => 'Grace'])->id, 'start_date' => '2027-01-04', 'end_date' => '2027-01-08', 'days_requested' => 5]);

    $schema = shopProps("/hr/leave-requests/{$request->id}")['envelope']['schema'];
    $sections = array_map(fn (array $section): string => $section['props']['heading'], array_values(array_filter($schema['children'][1]['children'] ?? [], fn (array $node): bool => $node['type'] === 'section')));

    expect($sections)->toBe(['Leave Details', 'Review'])
        ->and(json_encode($schema, JSON_UNESCAPED_SLASHES))->toContain('Grace')->toContain('"value":"5.0","suffix":" days"')->toContain('N/A')->toContain('Not yet assigned')->toContain('Not yet reviewed')->toContain('No notes')
        ->and(hrLabels(shopHeaderActions("/hr/leave-requests/{$request->id}")))->toBe(['Approve', 'Reject', 'Edit']);

    $request->update(['status' => LeaveStatus::Approved]);

    expect(hrLabels(shopHeaderActions("/hr/leave-requests/{$request->id}")))->toBe(['Edit']);
});
