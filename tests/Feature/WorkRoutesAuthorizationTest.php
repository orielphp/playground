<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;

// Code review P2-06: the Work section's own write routes (cell edits, task reorder, archive, the bulk delete family) answer the refusals the resource's routes and the Shop and HR routes answer: `viewAny` first (ADR-0155), then each write's own ability. Each case checks nothing was written.

/** @return array<string, array{0: string, 1: string, 2: string, 3: Closure(array<string, mixed>): array<string, mixed>}> */
function workRoutes(): array
{
    return [
        'project cell' => ['update', 'patch', '/oriel-projects/{project}/cell', fn (array $r): array => ['key' => (string) $r['project']->id, 'column' => 'status', 'value' => 'active']],
        'task cell' => ['update', 'patch', '/oriel-projects/{project}/tasks/{task}/cell', fn (): array => ['column' => 'done', 'value' => true]],
        'task reorder' => ['reorder', 'patch', '/oriel-projects/{project}/tasks/reorder', fn (array $r): array => ['keys' => [(string) $r['second']->id, (string) $r['task']->id]]],
        'select cell' => ['update', 'patch', '/oriel-select-cells/{project}/cell', fn (array $r): array => ['key' => (string) $r['project']->id, 'column' => 'colour', 'value' => '#16a34a']],
        'pin' => ['update', 'post', '/oriel-call-route/pin/{project}', fn (): array => []],
        'archive' => ['update', 'post', '/oriel-projects/{project}/archive', fn (): array => []],
        'bulk delete' => ['delete', 'delete', '/oriel-projects/bulk-delete', fn (array $r): array => ['mode' => 'explicit', 'records' => [(string) $r['project']->id]]],
        'bulk restore' => ['restore', 'put', '/oriel-projects/bulk-restore?filter[trashed][value]=0', fn (array $r): array => ['mode' => 'explicit', 'records' => [(string) $r['trashed']->id]]],
        'bulk force delete' => ['forceDelete', 'delete', '/oriel-projects/bulk-force-delete?filter[trashed][value]=0', fn (array $r): array => ['mode' => 'explicit', 'records' => [(string) $r['trashed']->id]]],
    ];
}

/** @return array<string, mixed> */
function workRecords(): array
{
    $project = Project::factory()->create(['status' => 'planned', 'colour' => '#2563eb', 'archived_at' => null]);

    return [
        'project' => $project,
        'task' => Task::factory()->create(['project_id' => $project->id, 'done' => false, 'position' => 10]),
        'second' => Task::factory()->create(['project_id' => $project->id, 'done' => false, 'position' => 20]),
        'trashed' => tap(Project::factory()->create(), fn (Project $trashed) => $trashed->delete()),
        'snapshot' => fn (): array => [
            Project::withTrashed()->get(['id', 'status', 'colour', 'archived_at', 'deleted_at'])->toArray(),
            Task::query()->get(['id', 'done', 'position'])->toArray(),
        ],
    ];
}

/** @param  array<string, mixed>  $records */
function workRequest(mixed $test, string $method, string $url, Closure $body, array $records): TestResponse
{
    return $test->json($method, str_replace(['{project}', '{task}'], [(string) $records['project']->id, (string) $records['task']->id], $url), $body($records));
}

it('answers 403 on every Work write route for a reader viewAny refuses, and writes nothing', function (string $ability, string $method, string $url, Closure $body) {
    $records = workRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $check): ?bool => $check === 'viewAny' ? false : null);

    workRequest($this, $method, $url, $body, $records)->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(workRoutes());

it('answers 403 on every Work write route for a reader its own ability refuses, and writes nothing', function (string $ability, string $method, string $url, Closure $body) {
    $records = workRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $check): ?bool => $check === $ability ? false : null);

    $response = workRequest($this, $method, $url, $body, $records);

    // A bulk route counts an unauthorized record as a failure, as v5's authorizeIndividualRecords() does: it answers, and writes nothing.
    in_array($ability, ['delete', 'restore', 'forceDelete'], true) ? expect($response->status())->toBeIn([200, 302]) : $response->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(workRoutes());

it('writes on every Work route for a reader the policies allow, the positive control beside each refusal', function (string $ability, string $method, string $url, Closure $body) {
    $records = workRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (): bool => true);

    expect(workRequest($this, $method, $url, $body, $records)->status())->toBeIn([200, 302])
        ->and(($records['snapshot'])())->not->toBe($before);
})->with(workRoutes());

it('asks the task\'s own update after the project\'s on a task cell edit, and its reorder on a reorder', function (string $route, string $ability) {
    $records = workRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    [, $method, $url, $body] = workRoutes()[$route];
    // Only the task's policy refuses: the project's update is allowed, so the project's own check cannot be what answers.
    Gate::before(function (User $user, string $check, array $arguments) use ($ability): ?bool {
        $subject = $arguments[0] ?? null;

        return $check === $ability && ($subject instanceof Task || $subject === Task::class) ? false : null;
    });

    workRequest($this, $method, $url, $body, $records)->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with([['task cell', 'update'], ['task reorder', 'reorder']]);
