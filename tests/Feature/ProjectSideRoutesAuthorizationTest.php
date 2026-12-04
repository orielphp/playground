<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// The routes the app registers beside ProjectResource without the resource's routes() ask the resource's `viewAny` first, as ADR-0155 asks it of the ones routes() registers: a reader the policy refuses answers 403, and nothing is written. The positive control beside each refusal is the same request for a reader the policy allows, which passes the gate.

/** @return array<string, array{0: string, 1: string, 2: Closure(array<string, mixed>): array<string, mixed>}> */
function projectSideRoutes(): array
{
    return [
        'reviewer options' => ['get', '/oriel-projects/{project}/reviewer-options', fn (): array => []],
        'reviewer create' => ['post', '/oriel-projects/{project}/reviewers', fn (): array => ['name' => 'Rae Reviewer', 'email' => 'rae.reviewer@example.com']],
        'task reminder' => ['post', '/oriel-projects/{project}/tasks/{task}/remind', fn (): array => []],
        'pitch check' => ['post', '/oriel-projects/{project}/pitch', fn (): array => []],
        'bulk archive' => ['post', '/oriel-projects/bulk-archive', fn (): array => ['mode' => 'all']],
        'stack options' => ['get', '/oriel-projects-stack-options', fn (): array => []],
        'owner create' => ['post', '/oriel-projects-owners', fn (): array => ['name' => 'Olive Owner', 'email' => 'olive.owner@example.com']],
        'owner prefill' => ['get', '/oriel-projects-owners/{user}', fn (): array => []],
        'owner rename' => ['post', '/oriel-projects-owners/{user}', fn (): array => ['name' => 'Renamed Person', 'email' => 'renamed.person@example.com']],
        'markdown preview' => ['post', '/oriel-projects/markdown/preview', fn (): array => ['markdown' => '**hi**']],
        'markdown attachment' => ['post', '/oriel-projects/markdown/attachments', fn (): array => ['file' => UploadedFile::fake()->image('inline.png')]],
        'rich attachment' => ['post', '/oriel-projects/rich/attachments', fn (): array => ['file' => UploadedFile::fake()->image('inline.png')]],
        'upload' => ['post', '/oriel-projects/upload', fn (): array => ['field' => 'attachments', 'file' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')]],
    ];
}

/** @return array{project: Project, task: Task, owner: User, snapshot: Closure(): array<string, mixed>} */
function projectSideRecords(): array
{
    $project = Project::factory()->create();
    $owner = User::factory()->create(['demo' => true]);

    return [
        'project' => $project,
        'task' => Task::factory()->create(['project_id' => $project->id, 'due_date' => '2030-01-01']),
        'owner' => $owner,
        'snapshot' => fn (): array => [
            User::query()->orderBy('id')->get(['id', 'name', 'email'])->toArray(),
            Project::withTrashed()->orderBy('id')->get(['id', 'name', 'status'])->toArray(),
            Storage::disk('public')->allFiles(),
        ],
    ];
}

/** @param  array<string, mixed>  $records */
function projectSideRequest(mixed $test, string $method, string $url, Closure $body, array $records): TestResponse
{
    $url = str_replace(['{project}', '{task}', '{user}'], [(string) $records['project']->id, (string) $records['task']->id, (string) $records['owner']->id], $url);

    return $test->json($method, $url, $body($records));
}

it('answers 403 on every route beside the project resource for a reader viewAny refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());
    $records = projectSideRecords();
    $before = ($records['snapshot'])();
    Gate::before(fn (User $user, string $check): ?bool => $check === 'viewAny' ? false : null);

    projectSideRequest($this, $method, $url, $body, $records)->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(projectSideRoutes());

it('lets a reader the policies allow through the gate on every route beside the project resource, the positive control', function (string $method, string $url, Closure $body) {
    Storage::fake('public');
    $records = projectSideRecords();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (): bool => true);

    expect(projectSideRequest($this, $method, $url, $body, $records)->status())->not->toBe(403);
})->with(projectSideRoutes());
