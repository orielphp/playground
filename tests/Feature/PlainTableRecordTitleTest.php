<?php

use App\Models\HR\LeaveRequest;
use App\Models\HR\Timesheet;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

// A plain table with a record url names each row's link by its record's title (v5's
// recordTitleAttribute() and recordTitle()), so a link over a blank cell names its own record.

it('names each project row of the responsive tables by its project', function (string $url) {
    Project::factory()->create(['name' => 'Apollo']);
    Project::factory()->create(['name' => 'Gemini']);

    $rows = findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'table')['props']['rows'];

    expect(array_column($rows, '_label'))->toEqualCanonicalizing(['Apollo', 'Gemini']);
})->with(['/oriel-responsive', '/oriel-responsive-cards']);

it('names each user row by the user', function () {
    User::factory()->create(['name' => 'Ada Lovelace']);

    $rows = findFirstNodeOfType(shopProps('/oriel-users')['envelope']['schema'], 'table')['props']['rows'];

    expect(array_column($rows, '_label'))->toContain('Ada Lovelace')->toBe(array_column($rows, 'name'));
});

it('names each row of the lists the resource names no record of by its record', function (string $url, Closure $seed, array $titles) {
    $seed();

    $rows = findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'table')['props']['rows'];

    expect(array_filter(array_column($rows, '_url')))->toHaveCount(count($titles))
        ->and(array_column($rows, '_label'))->toEqualCanonicalizing($titles);
})->with([
    'tasks' => ['/oriel-tasks', fn () => Task::factory()->create(['title' => 'Draft the brief']), ['Draft the brief']],
    'locked tasks' => ['/oriel-tasks-locked', fn () => Task::factory()->create(['title' => 'Draft the brief']), ['Draft the brief']],
    'leave requests' => ['/hr/leave-requests', fn () => LeaveRequest::factory()->create(['start_date' => '2026-03-02', 'end_date' => '2026-03-04'])->employee->update(['name' => 'Bea Moss']), ['Bea Moss, Mar 2, 2026']],
    'timesheets' => ['/timesheets', fn () => Timesheet::factory()->create(['date' => '2026-03-02'])->employee->update(['name' => 'Bea Moss']), ['Bea Moss, Mar 2, 2026']],
]);
