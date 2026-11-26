<?php

declare(strict_types=1);

use App\Enums\HR\LeaveStatus;
use App\Models\HR\Employee;
use App\Models\HR\LeaveRequest;

// The leave requests' cell edit end to end: picking a status in the cell sends the edit the client owns and writes it. What the route accepts and refuses is tests/Feature/HR/HrLeaveRequestsTest.php.

/** Records each string body the client sends over XHR and counts the answered ones. */
const HR_LEAVE_CELL_RECORDER = <<<'JS'
    (() => {
        window.__leaveBodies = [];
        window.__leaveAnswered = 0;
        if (window.__leaveProbe) return;
        window.__leaveProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__leaveBodies.push(body);
                this.addEventListener('loadend', () => { window.__leaveAnswered++; });
            }
            return window.__leaveProbe.call(this, body);
        };
    })()
JS;

it('writes a status picked in its cell, sending the row key, the column and the value', function () {
    $request = LeaveRequest::factory()->create(['employee_id' => Employee::factory()->create(['name' => 'Grace Hopper'])->id, 'status' => LeaveStatus::Pending]);

    $page = withoutMotion(visit('/hr/leave-requests'))->assertSee('Grace Hopper')->assertNoAccessibilityIssues();
    $page->script(HR_LEAVE_CELL_RECORDER);

    $page->click('[data-slot="table-edit-select"][aria-label="Status for Grace Hopper"]')->assertVisible('[role="listbox"]');
    assertOpenOverlayAccessible($page);

    $page->click('[role="option"]:has-text("Taken")')
        ->assertSeeIn('[data-slot="table-edit-select"][aria-label="Status for Grace Hopper"]', 'Taken')
        ->assertScript('window.__leaveAnswered > 0', true)
        ->assertNoJavaScriptErrors();

    expect(json_decode((string) $page->script('window.__leaveBodies[0]'), true))->toBe(['key' => (string) $request->id, 'column' => 'status', 'value' => 'taken'])
        ->and($request->fresh()->status)->toBe(LeaveStatus::Taken);
});
