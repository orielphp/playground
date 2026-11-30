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

it('paints the " days" suffix right after the value on the view page, not at the far edge of the box', function () {
    $request = LeaveRequest::factory()->create(['employee_id' => Employee::factory()->create(['name' => 'Grace Hopper'])->id, 'days_requested' => 3]);

    $page = resizeAndSettle(awaitMounted(visit("/hr/leave-requests/{$request->id}")), 1280)->assertSee('Days requested');

    $geometry = $page->script(<<<'JS'
        (() => {
            const suffix = [...document.querySelectorAll('[data-slot="affix-suffix"]')].find((element) => element.textContent.trim() === 'days');
            const affixes = suffix.closest('[data-slot="affixes"]');
            // The value is the affix row's own text, the suffix sits in its region after it.
            const text = affixes.querySelector('[data-slot="table-cell-text"]');
            const range = document.createRange();
            range.selectNodeContents(text);
            const value = range.getBoundingClientRect();
            const box = affixes.parentElement.getBoundingClientRect();
            const drawn = suffix.getBoundingClientRect();
            return { value: text.textContent.trim(), gap: Math.round(drawn.left - value.right), room: Math.round(box.right - drawn.right) };
        })()
    JS);

    // gap-2 between the value and its suffix, and the rest of the box left empty after them.
    expect($geometry['value'])->toBe('3.0')
        ->and($geometry['gap'])->toBeLessThanOrEqual(8)
        ->and($geometry['room'])->toBeGreaterThan(100);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('draws a row Delete confirmation with its trash icon and scans it clean, open and settled', function () {
    LeaveRequest::factory()->create(['employee_id' => Employee::factory()->create(['name' => 'Grace Hopper'])->id]);

    $page = withoutMotion(visit('/hr/leave-requests'))
        ->click('[data-slot="table-body"] tr:has-text("Grace Hopper") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Delete');

    awaitDialogOpen($page)
        ->assertVisible('[role="alertdialog"] [data-slot="modal-icon"] .lucide-trash-2')
        ->assertSee('Are you sure you would like to do this?')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
