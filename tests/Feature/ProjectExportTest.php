<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Oriel\Oriel\Exports\Jobs\ExportCompletion;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Exports\OrielExports;

// The projects list's export, through the route ProjectResource::routes() registers, as the `?as=`
// demo reader. The testing queue is synchronous, so the whole batch runs inside the submit.

/** @return array<string, mixed> */
function projectExportColumns(): array
{
    return ['columnMap' => [
        'name' => ['isEnabled' => true, 'label' => 'Project'],
        'status' => ['isEnabled' => true, 'label' => 'Status'],
        'owner' => ['name' => ['isEnabled' => true, 'label' => 'Owner']],
        'tasks_count' => ['isEnabled' => false],
        'due_date' => ['isEnabled' => false],
        'description' => ['isEnabled' => false],
    ]];
}

function projectExportCsv(Export $export): string
{
    $disk = $export->getFileDisk();
    $files = array_filter($disk->files($export->getFileDirectory()), static fn (string $file): bool => str_ends_with($file, '.csv') && ! str_ends_with($file, 'headers.csv'));
    sort($files);

    return implode('', array_map(static fn (string $file): string => (string) $disk->get($file), [$export->getFileDirectory().'/headers.csv', ...$files]));
}

beforeEach(function (): void {
    Storage::fake('local');

    $this->reader = User::factory()->create(['email' => 'ada@example.com', 'name' => 'Ada']);
    $owner = User::factory()->create(['name' => 'Grace']);

    Project::factory()->create(['name' => 'Wire protocol', 'status' => 'active', 'owner_id' => $owner->id]);
    Project::factory()->create(['name' => 'Renderer', 'status' => 'planned', 'owner_id' => null]);
});

it('exports the rows the reader sees through the resource\'s own route, as the demo reader', function (): void {
    $this->get('/oriel-projects?as=ada@example.com')->assertOk();

    $this->post(route('projects.export', ['action' => 'export']).'?search=wire', projectExportColumns())->assertRedirect();

    $export = Export::query()->sole();

    expect($export->user_id)->toBe($this->reader->id)
        ->and(projectExportCsv($export))->toBe("\u{FEFF}Project,Status,Owner\n\"Wire protocol\",Active,Grace\n");
});

it('stores a queued export\'s download links as data, and the notification page draws them', function (): void {
    $this->get('/oriel-projects?as=ada@example.com')->assertOk();
    $this->post(route('projects.export', ['action' => 'export']), projectExportColumns())->assertRedirect();

    $export = Export::query()->sole();

    (new ExportCompletion($export, ['name' => 'Project'], $export->getExporter([], [])->getFormats(), [], 'web'))->onConnection('database')->handle();

    $notification = $this->reader->notifications()->sole();

    expect($notification->data['downloads'][0]['label'])->toBe('Download .csv')
        ->and($notification->data['actions'][0]['props'])->toMatchArray(['label' => 'Download .csv', 'url' => $notification->data['downloads'][0]['url'], 'urlInNewTab' => true, 'markAsRead' => true]);

    $this->get(route('oriel-notifications.show', $notification))
        ->assertOk()
        ->assertSee('Download .csv')
        ->assertSee('signature=', escape: false);

    $this->get($notification->data['downloads'][0]['url'])->assertOk();
});

it('downloads only for the export\'s own reader', function (): void {
    $this->get('/oriel-projects?as=ada@example.com')->assertOk();
    $this->post(route('projects.export', ['action' => 'export']), projectExportColumns());

    $link = URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'web', 'export' => Export::query()->value('id'), 'format' => 'csv'], absolute: false);

    $this->get($link)->assertOk();

    // Another signed-in reader, holding the same signed link.
    $this->actingAs(User::query()->where('name', 'Grace')->sole())->get($link)->assertForbidden();
});
