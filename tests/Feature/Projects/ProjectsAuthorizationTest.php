<?php

use App\Enums\HR\ProjectStatus;
use App\Enums\HR\TaskStatus;
use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Models\HR\Timesheet;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

// The Projects group's routes answer the refusals ADR-0155 gives the routes `routes()` registers: `viewAny` first, then each write's own ability. Each case checks nothing was written.

/** @return array<string, array{0: string, 1: string, 2: Closure(): array<string, mixed>}> */
function projectsTableRoutes(): array
{
    return [
        'project status' => ['post', '/projects/_oriel/call/change_status/{active}', fn (): array => ['status' => 'cancelled']],
        'project hold' => ['post', '/projects/_oriel/call/put_on_hold/{active}', fn (): array => []],
        'project resume' => ['post', '/projects/_oriel/call/resume/{held}', fn (): array => []],
        'project complete' => ['post', '/projects/_oriel/call/complete/{active}', fn (): array => []],
        'project view status' => ['post', '/projects/{active}/_oriel/call/change_status', fn (): array => ['status' => 'cancelled']],
        'project view hold' => ['post', '/projects/{active}/_oriel/call/put_on_hold', fn (): array => []],
        'project delete' => ['post', '/projects/_oriel/call/delete/{active}', fn (): array => []],
        'project bulk delete' => ['post', '/projects/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'task start' => ['post', '/tasks/_oriel/call/start/{backlog}', fn (): array => []],
        'task review' => ['post', '/tasks/_oriel/call/send_to_review/{started}', fn (): array => []],
        'task complete' => ['post', '/tasks/_oriel/call/complete/{started}', fn (): array => ['actual_hours' => '1']],
        'task assign' => ['post', '/tasks/_oriel/call/assign/{backlog}', fn (): array => ['assigned_to' => '{employee}']],
        'task priority' => ['post', '/tasks/_oriel/call/set_priority/{backlog}', fn (): array => ['priority' => 'critical']],
        'task bulk status' => ['post', '/tasks/_oriel/call/set_status?bulk=1', fn (): array => ['mode' => 'all', 'status' => 'cancelled']],
        'task bulk assign' => ['post', '/tasks/_oriel/call/assign?bulk=1', fn (): array => ['mode' => 'all', 'assigned_to' => '{employee}']],
        'project tasks start' => ['post', '/projects/{active}/edit/_oriel/call/start/{backlog}?region=tasks', fn (): array => []],
        'project tasks bulk status' => ['post', '/projects/{active}/edit/_oriel/call/set_status?bulk=1&region=tasks', fn (): array => ['mode' => 'all', 'status' => 'cancelled']],
        'project tasks bulk assign' => ['post', '/projects/{active}/edit/_oriel/call/assign?bulk=1&region=tasks', fn (): array => ['mode' => 'all', 'assigned_to' => '{employee}']],
        'project view tasks bulk status' => ['post', '/projects/{active}/_oriel/call/set_status?bulk=1&region=tasks', fn (): array => ['mode' => 'all', 'status' => 'cancelled']],
        'timesheet billable' => ['post', '/timesheets/_oriel/call/toggle_billable/{timesheet}', fn (): array => []],
        'timesheet bulk billable' => ['post', '/timesheets/_oriel/call/mark_billable?bulk=1', fn (): array => ['mode' => 'all']],
        'timesheet bulk non billable' => ['post', '/timesheets/_oriel/call/mark_non_billable?bulk=1', fn (): array => ['mode' => 'all']],
        'task replicate' => ['post', '/tasks/_oriel/call/replicate/{backlog}', fn (): array => []],
        'task delete' => ['post', '/tasks/_oriel/call/delete/{backlog}', fn (): array => []],
        'task bulk delete' => ['post', '/tasks/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'timesheet bulk delete' => ['post', '/timesheets/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
    ];
}

/** @return array<string, mixed> */
function projectsAuthorizationRecords(): array
{
    $active = Project::factory()->create(['status' => ProjectStatus::Active]);

    return [
        'active' => $active,
        'held' => Project::factory()->create(['status' => ProjectStatus::OnHold]),
        'backlog' => Task::factory()->create(['project_id' => $active->id, 'status' => TaskStatus::Backlog]),
        'started' => Task::factory()->create(['project_id' => $active->id, 'status' => TaskStatus::InProgress]),
        'employee' => Employee::factory()->create(),
        'timesheet' => Timesheet::factory()->create(['project_id' => $active->id, 'date' => now()->toDateString()]),
        'snapshot' => fn (): array => [
            Project::withTrashed()->get(['id', 'name', 'status', 'deleted_at'])->toArray(),
            Task::query()->get(['id', 'title', 'status', 'priority', 'assigned_to', 'project_id'])->toArray(),
            Timesheet::query()->get(['id', 'is_billable', 'hours'])->toArray(),
        ],
    ];
}

/** @param  array<string, mixed>  $records */
function projectsRouteUrl(string $url, array $records): string
{
    return preg_replace_callback('/\{(\w+)\}/', fn (array $match): string => (string) $records[$match[1]]->id, $url);
}

/**
 * @param  array<string, mixed>  $body
 * @param  array<string, mixed>  $records
 * @return array<string, mixed>
 */
function projectsBody(array $body, array $records): array
{
    return array_map(fn (mixed $value): mixed => is_string($value) ? projectsRouteUrl($value, $records) : $value, $body);
}

it('answers 403 on every Projects route for a reader viewAny refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = projectsAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);

    $this->json($method, projectsRouteUrl($url, $records), projectsBody($body(), $records))->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(projectsTableRoutes());

it('answers every Projects route for a reader the policies allow, the positive control beside each refusal', function (string $method, string $url, Closure $body) {
    $records = projectsAuthorizationRecords();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (): bool => true);

    expect($this->json($method, projectsRouteUrl($url, $records), projectsBody($body(), $records))->status())->toBeIn([200, 302]);
})->with(projectsTableRoutes());

it('answers 403 on each row write for a reader update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = projectsAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->json($method, projectsRouteUrl($url, $records), projectsBody($body(), $records))->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_diff_key(projectsTableRoutes(), array_flip(['task bulk status', 'task bulk assign', 'project view tasks bulk status', 'timesheet bulk billable', 'timesheet bulk non billable', 'project view status', 'project view hold', 'project delete', 'project bulk delete', 'task replicate', 'task delete', 'task bulk delete', 'timesheet bulk delete'])));

// Code review P1-06: a bulk write asks update of each selected record through authorizeIndividualRecords(), as v5 does, so a refused record is left out of the write rather than the whole request answering 403.
it('leaves out of a bulk write every record update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = projectsAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->json($method, projectsRouteUrl($url, $records), projectsBody($body(), $records))
        ->assertRedirect();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_intersect_key(projectsTableRoutes(), array_flip(['task bulk status', 'task bulk assign', 'project view tasks bulk status', 'timesheet bulk billable', 'timesheet bulk non billable'])));

// Code review P1-06: authorize() hides a view page header write from a reader update refuses, so its call finds no drawn action and answers 404, writing nothing.
it('answers 404 on each view page header write update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = projectsAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->json($method, projectsRouteUrl($url, $records), projectsBody($body(), $records))->assertNotFound();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_intersect_key(projectsTableRoutes(), array_flip(['project view status', 'project view hold'])));

it('answers 403 on the write each other ability guards, and writes nothing', function (string $ability, string $route) {
    $records = projectsAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === $ability ? false : null);
    [$method, $url, $body] = projectsTableRoutes()[$route];

    $this->json($method, projectsRouteUrl($url, $records), projectsBody($body(), $records))->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with([
    'project delete' => ['delete', 'project delete'],
    'project bulk delete' => ['deleteAny', 'project bulk delete'],
    'task delete' => ['delete', 'task delete'],
    'task bulk delete' => ['deleteAny', 'task bulk delete'],
    'timesheet bulk delete' => ['deleteAny', 'timesheet bulk delete'],
]);

it('answers 403 on the resource and manager routes for the ability each asks, and writes nothing', function (string $ability, string $method, string $url) {
    $records = projectsAuthorizationRecords();
    $records['held']->delete();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === $ability ? false : null);

    $this->json($method, projectsRouteUrl($url, $records), ['name' => 'Refused', 'title' => 'Refused', 'status' => 'backlog', 'priority' => 'low'])->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with([
    'projects list' => ['viewAny', 'get', '/projects'],
    'project view' => ['view', 'get', '/projects/{active}'],
    'project create' => ['create', 'post', '/projects'],
    'project update' => ['update', 'put', '/projects/{active}'],
    'project delete' => ['delete', 'delete', '/projects/{active}'],
    'project restore' => ['restore', 'put', '/projects/{held}/restore'],
    'project force delete' => ['forceDelete', 'delete', '/projects/{held}/force'],
    'project task create' => ['update', 'post', '/projects/{active}/tasks'],
    'project task update' => ['update', 'put', '/projects/{active}/tasks/{backlog}'],
    'project task delete' => ['update', 'delete', '/projects/{active}/tasks/{backlog}'],
    'project task bulk delete' => ['update', 'post', '/projects/{active}/tasks/bulk-destroy'],
    'project task options' => ['viewAny', 'get', '/projects/{active}/tasks/options/assigned_to'],
    'tasks list' => ['viewAny', 'get', '/tasks'],
    'task create' => ['create', 'post', '/tasks'],
    'task update' => ['update', 'put', '/tasks/{backlog}'],
    'task delete' => ['delete', 'delete', '/tasks/{backlog}'],
    'timesheets list' => ['viewAny', 'get', '/timesheets'],
    'timesheet create' => ['create', 'post', '/timesheets'],
    'timesheet update' => ['update', 'put', '/timesheets/{timesheet}'],
    'timesheet delete' => ['delete', 'delete', '/timesheets/{timesheet}'],
]);

it('hides the task Replicate preset from a reader replicate refuses, as v5 does, and refuses its call with 403, copying nothing', function () {
    $records = projectsAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === 'replicate' ? false : null);

    $rows = findFirstNodeOfType(shopProps('/tasks')['envelope']['schema'], 'table')['props']['rows'];

    expect(collect($rows)->every(fn (array $row): bool => in_array('replicate', $row['_hiddenActions'] ?? [], true)))->toBeTrue();

    $this->postJson(projectsRouteUrl('/tasks/_oriel/call/replicate/{backlog}', $records))->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
});
