<?php

declare(strict_types=1);

use App\Enums\HR\LeaveStatus;
use App\Models\HR\Employee;
use App\Models\HR\LeaveRequest;
use App\Support\AxeGateRecorder;
use Tests\Support\AxeIncompleteGate;

// The needs-review gate sees only the scans the page-side recorder in `app.blade.php` posts, and a gate that sees none passes everything. So every scan the suite's two accessibility assertions run must reach the ledger, whenever and however the browser plugin loads axe-core.
it('records every scan the accessibility assertions run', function () {
    LeaveRequest::factory()->create(['employee_id' => Employee::factory()->create(['name' => 'Grace Hopper'])->id, 'status' => LeaveStatus::Pending]);

    // The overlay scan first, on a page no assertion has loaded axe into yet.
    $page = withoutMotion(visit('/hr/leave-requests'))->assertSee('Grace Hopper');
    $page->click('[data-slot="table-edit-select"][aria-label="Status for Grace Hopper"]')->assertVisible('[role="listbox"]');
    assertOpenOverlayAccessible($page);

    visit('/hr/leave-requests')->assertSee('Grace Hopper')->assertNoAccessibilityIssues();

    expect(AxeIncompleteGate::read(AxeGateRecorder::path(), AxeGateRecorder::cursor()))->toHaveCount(2);
});
