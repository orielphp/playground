<?php

declare(strict_types=1);

use App\Models\HR\LeaveRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Gate;

// The answers of the write routes that navigate nowhere (a cell edit, a reorder), asserted as the
// reader's request receives them (ADR-0033 amendment of 2026-12-02): the settled cell, the toast
// and the effect ride the JSON, never the session. Each route is one `respondToEdit()` or
// `respondToReorder()` call; the CSRF half is verified live, which Pest cannot see (rule 6).

/** @param  array<string, mixed>  $answer */
function writeAnswerToast(array $answer): array
{
    return $answer['oriel']['notifications'][0];
}

it('answers a select cell edit with the settled cell, and a refused one with the errors and the toast', function (): void {
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $unfunded = Project::factory()->create(['status' => 'planned', 'budget' => null, 'owner_id' => null]);

    $refused = $this->patchJson("/oriel-select-cells/{$unfunded->id}/cell", ['column' => 'status', 'value' => 'done'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('status')
        ->json();

    expect(writeAnswerToast($refused))->toMatchArray(['title' => 'Could not save', 'status' => 'danger', 'body' => $refused['errors']['status'][0]])
        ->and($unfunded->fresh()->status)->toBe('planned');

    $accepted = $this->patchJson("/oriel-select-cells/{$unfunded->id}/cell", ['column' => 'owner_id', 'value' => $ada->id])
        ->assertOk()
        ->json();

    expect($accepted['cell']['selectedOptions'])->toBe([['value' => $ada->id, 'label' => 'Ada Lovelace']])
        ->and($accepted)->not->toHaveKey('oriel');
});

it('answers the project cell edit with the cell, and the three refusals with the errors and the toast', function (): void {
    $project = Project::factory()->create(['name' => 'Apollo', 'status' => 'planned']);

    $this->patchJson("/oriel-projects/{$project->id}/cell", ['column' => 'status', 'value' => 'active'])
        ->assertOk()
        ->assertJsonPath('cell.value', 'active');

    foreach ([['status', 'lost'], ['name', 'Renamed'], ['nothing', 'x']] as [$column, $value]) {
        $answer = $this->patchJson("/oriel-projects/{$project->id}/cell", ['column' => $column, 'value' => $value])
            ->assertStatus(422)
            ->json();

        expect($answer['errors'])->not->toBe([])
            ->and(writeAnswerToast($answer))->toMatchArray(['title' => 'Could not save', 'status' => 'danger']);
    }

    expect($project->fresh()->only(['name', 'status']))->toBe(['name' => 'Apollo', 'status' => 'active']);
});

it('answers a cell edit the policy refuses with a 403 and writes nothing', function (): void {
    $request = LeaveRequest::factory()->create(['status' => 'pending']);
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->patchJson("/hr/leave-requests/{$request->id}/cell", ['column' => 'status', 'value' => 'approved'])->assertForbidden();

    expect($request->fresh()->status->value)->toBe('pending');
});

it('answers the task cell edit with the cell and the refresh of the tasks region', function (): void {
    $project = Project::factory()->create();
    $task = Task::factory()->create(['project_id' => $project->id, 'done' => false]);

    $answer = $this->patchJson("/oriel-projects/{$project->id}/tasks/{$task->id}/cell", ['column' => 'done', 'value' => true])
        ->assertOk()
        ->json();

    expect($answer['cell']['value'])->toBeTrue()
        ->and($answer['oriel']['effects'][0])->toMatchArray(['type' => 'refresh'])
        ->and($task->fresh()->done)->toBeTrue();
});

it('answers a reorder with the refresh effect, and a refused one with the errors under keys and the toast', function (): void {
    $project = Project::factory()->create();
    $tasks = Task::factory()->count(3)->sequence(['position' => 10], ['position' => 20], ['position' => 30])->create(['project_id' => $project->id]);
    $keys = $tasks->pluck('id')->map(strval(...))->reverse()->values()->all();

    $accepted = $this->patchJson("/oriel-projects/{$project->id}/tasks/reorder", ['keys' => $keys])->assertOk()->json();

    expect($accepted['oriel']['effects'][0])->toMatchArray(['type' => 'refresh'])
        ->and($tasks->first()->fresh()->position)->toBe(30);

    $refused = $this->patchJson("/oriel-projects/{$project->id}/tasks/reorder", ['keys' => ['999999']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('keys')
        ->json();

    expect(writeAnswerToast($refused))->toMatchArray(['title' => 'Could not save the new order', 'status' => 'danger', 'body' => $refused['errors']['keys'][0]]);
});

it('refuses each cell edit and reorder route without a CSRF token once the middleware is really running, and accepts the token', function (string $url, array $body): void {
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $this->startSession();
    $project = Project::factory()->create(['status' => 'planned']);
    $task = Task::factory()->create(['project_id' => $project->id, 'position' => 10]);
    $fill = ['{project}' => $project->id, '{task}' => $task->id];
    $url = strtr($url, $fill);
    $body = json_decode(strtr(json_encode($body, JSON_THROW_ON_ERROR), $fill), true, flags: JSON_THROW_ON_ERROR);

    $this->patchJson($url, $body)->assertStatus(419);

    $encrypter = app('encrypter');
    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));

    $this->patchJson($url, $body)->assertOk();
})->with([
    'project cell' => ['/oriel-projects/{project}/cell', ['column' => 'status', 'value' => 'active']],
    'select cell' => ['/oriel-select-cells/{project}/cell', ['column' => 'status', 'value' => 'active']],
    'task cell' => ['/oriel-projects/{project}/tasks/{task}/cell', ['column' => 'done', 'value' => true]],
    'task reorder' => ['/oriel-projects/{project}/tasks/reorder', ['keys' => ['{task}']]],
]);
