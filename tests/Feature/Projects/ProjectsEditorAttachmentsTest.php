<?php

use App\Models\HR\Task;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

// The demo's Tasks and Projects descriptions keep v5's default toolbar, Attach files in it; here both store through the
// Projects group's one attachments route, asked viewAny of the projects as its Shop neighbour asks it of the products.

beforeEach(function (): void {
    Storage::fake('public');
});

it('gives the task and project descriptions Attach files through the Projects attachments route', function (string $url) {
    $url = str_replace('{task}', (string) Task::factory()->create()->id, $url);
    $editor = findFirstNodeNamed(shopProps($url)['envelope']['schema'], 'rich-editor', 'description');

    expect($editor['props'])->not->toHaveKey('toolbarButtons')
        ->and($editor['props']['fileAttachmentsUrl'])->toBe('/projects/attachments');
})->with([
    'task create' => ['/tasks/create'],
    'task edit' => ['/tasks/{task}/edit'],
    'project create' => ['/projects/create'],
]);

it('stores an image attachment on the public disk and refuses a file the editor does not accept', function () {
    $answer = $this->post('/projects/attachments', ['file' => UploadedFile::fake()->image('diagram.png')])->assertOk()->json();

    expect($answer['url'])->toContain('/storage/hr/attachments/');
    Storage::disk('public')->assertExists('hr/attachments/'.basename((string) parse_url($answer['url'], PHP_URL_PATH)));

    $this->post('/projects/attachments', ['file' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain')])->assertSessionHasErrors('file');
    expect(Storage::disk('public')->allFiles())->toHaveCount(1);
});

it('answers 403 for a reader viewAny of the projects refuses, and stores nothing', function () {
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);

    $this->post('/projects/attachments', ['file' => UploadedFile::fake()->image('diagram.png')])->assertForbidden();

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('refuses an attachment without a CSRF token once the middleware is really running', function () {
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    $this->post('/projects/attachments', ['file' => UploadedFile::fake()->image('diagram.png')])->assertStatus(419);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});
