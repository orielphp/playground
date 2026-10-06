<?php

use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * A relation manager on a nested child: the labels of a work item, under the project the work item
 * belongs to. Each refusal sits beside the request that is allowed. Helpers carry a wl prefix
 * because Pest loads test files into one process.
 */
function wlSeed(): array
{
    $a = Project::factory()->create(['name' => 'Apollo']);
    $b = Project::factory()->create(['name' => 'Zephyr']);
    $task = Task::factory()->create(['project_id' => $a->id, 'title' => 'Calibrate', 'done' => false, 'due_date' => null]);
    $label = Label::create(['name' => 'Backend']);

    return [$a, $b, $task, $label];
}

it('attaches under the owner\'s own project and 404s under another project, writing nothing', function (): void {
    [$a, $b, $task, $label] = wlSeed();

    $this->post("/oriel-projects/{$b->id}/work-items/{$task->id}/labels/attach", ['recordId' => $label->id, 'note' => 'x'])->assertNotFound();

    expect($task->labels()->count())->toBe(0);

    $this->post("/oriel-projects/{$a->id}/work-items/{$task->id}/labels/attach", ['recordId' => $label->id, 'note' => 'x'])->assertRedirect();

    expect($task->labels()->count())->toBe(1);
});

it('refuses an attach without a token as 419 and accepts it with one, under the nested owner', function (): void {
    [$a, , $task, $label] = wlSeed();

    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    $url = "/oriel-projects/{$a->id}/work-items/{$task->id}/labels/attach";

    $this->post($url, ['recordId' => $label->id, 'note' => 'x'])->assertStatus(419);

    expect($task->labels()->count())->toBe(0);

    $this->startSession();
    $encrypter = app('encrypter');

    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false))
        ->post($url, ['recordId' => $label->id, 'note' => 'x'])->assertRedirect();

    expect($task->labels()->count())->toBe(1);
});
