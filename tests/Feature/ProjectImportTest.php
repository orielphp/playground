<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Oriel\Oriel\Imports\Jobs\ImportCompletion;
use Oriel\Oriel\Imports\Models\FailedImportRow;
use Oriel\Oriel\Imports\Models\Import;
use Oriel\Oriel\Imports\OrielImports;

// The projects list's import, through the routes ProjectResource::routes() registers, as the `?as=`
// demo reader. The testing queue is synchronous, so the whole batch runs inside the submit.

const PROJECT_IMPORT_CSV = "name,status,due,budget,owner email\nAtlas,active,2026-12-01,1e2,grace@example.com\nBeacon,paused,,5,\n";

function uploadProjectImport(mixed $test, string $csv = PROJECT_IMPORT_CSV): string
{
    return $test->post(route('projects.import-upload', ['action' => 'import']), ['file' => UploadedFile::fake()->createWithContent('projects.csv', $csv)])
        ->assertOk()
        ->json('value');
}

beforeEach(function (): void {
    Storage::fake('local');

    $this->reader = User::factory()->create(['email' => 'ada@example.com', 'name' => 'Ada']);
    $this->owner = User::factory()->create(['email' => 'grace@example.com', 'name' => 'Grace']);
});

it('imports through the resource\'s own routes, casting 1e2 to 100 and relating the owner by email', function (): void {
    $this->get('/oriel-projects?as=ada@example.com')->assertOk();

    $this->post(route('projects.import', ['action' => 'import']), ['file' => uploadProjectImport($this)])->assertRedirect();

    $import = Import::query()->sole();
    $atlas = Project::query()->where('name', 'Atlas')->sole();

    expect($import->user_id)->toBe($this->reader->id)
        ->and($import->only(['total_rows', 'successful_rows']))->toBe(['total_rows' => 2, 'successful_rows' => 1])
        ->and($atlas->budget)->toBe(100)
        ->and($atlas->owner_id)->toBe($this->owner->id)
        ->and($atlas->due_date?->toDateString() ?? $atlas->getRawOriginal('due_date'))->toContain('2026-12-01')
        ->and(FailedImportRow::query()->sole()->validation_error)->toBe('The selected status is invalid.');
});

it('serves the example file with the importer\'s headers and examples', function (): void {
    $this->get('/oriel-projects?as=ada@example.com')->assertOk();

    expect($this->get(route('projects.import-example', ['action' => 'import']))->assertOk()->streamedContent())
        ->toBe("\u{FEFF}name,status,due_date,budget,owner\n\"Website refresh\",planned,2026-12-01,1200,ada@example.com\n,active,,,\n,done,,,\n");
});

it('stores a queued import\'s failed rows link as data, and the notification page draws it', function (): void {
    $this->get('/oriel-projects?as=ada@example.com')->assertOk();
    $this->post(route('projects.import', ['action' => 'import']), ['file' => uploadProjectImport($this)])->assertRedirect();

    $import = Import::query()->sole();

    new ImportCompletion($import, [], [], 'web')->onConnection('database')->handle();

    $notification = $this->reader->notifications()->sole();

    expect($notification->data['downloads'][0]['label'])->toBe('Download information about the failed row')
        ->and($notification->data['actions'][0]['props'])->toMatchArray(['label' => 'Download information about the failed row', 'url' => $notification->data['downloads'][0]['url'], 'urlInNewTab' => true, 'markAsRead' => true]);

    $this->get('/oriel-projects?as=ada@example.com');
    $this->get(route('oriel-notifications.show', $notification))
        ->assertOk()
        ->assertSee('Download information about the failed row')
        ->assertSee('signature=', escape: false);

    expect($this->get($notification->data['downloads'][0]['url'])->assertOk()->streamedContent())
        ->toBe("\u{FEFF}name,status,due,budget,\"owner email\",error\nBeacon,paused,,5,,\"The selected status is invalid.\"\n");
});

it('downloads the failed rows only for the import\'s own reader', function (): void {
    $this->get('/oriel-projects?as=ada@example.com')->assertOk();
    $this->post(route('projects.import', ['action' => 'import']), ['file' => uploadProjectImport($this)]);

    $url = URL::signedRoute(OrielImports::FAILED_ROWS_ROUTE, ['authGuard' => 'web', 'import' => Import::query()->sole()->id], absolute: false);

    // The demo reader is set on the guard, which outlives a request inside one test, so the owner
    // goes first.
    $this->get('/oriel-projects?as=ada@example.com');
    $this->get($url)->assertOk();

    auth()->forgetGuards();
    $this->get('/oriel-projects?as=grace@example.com');
    $this->get($url)->assertForbidden();
});
