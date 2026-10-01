<?php

declare(strict_types=1);

use App\Imports\ProjectImporter;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Imports\Models\FailedImportRow;
use Oriel\Oriel\Imports\Models\Import;
use Oriel\Oriel\Uploads\Upload;

/**
 * The projects list's import: the upload, v5's mapper over the file's headers, and the queued rows,
 * run synchronously by the testing queue. Playwright's setInputFiles is refused by this harness (see
 * OrielUploadTest), so the file is handed to the input through a DataTransfer, a real change event
 * on the real input. The in-process server drops multipart files (the browser plugin's own
 * "@TODO files"), so the upload's answer is the token the endpoint mints for the same file, minted
 * here and handed back at the transport; the endpoint itself is Feature-tested with a real file.
 * Everything after the upload is real. The upload, submit and download routes carry CSRF, which
 * neither Pest layer can see, so they are also clicked live.
 */
const IMPORT_PROBE_JS = <<<'JS'
(function () {
    if (window.__importProbe) { return; }
    window.__importProbe = true;
    window.__importCalls = [];

    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this.__call = { method: method, url: String(url), body: null };
        window.__importCalls.push(this.__call);
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        if (this.__call && typeof body === 'string') { this.__call.body = body; }
        return send.apply(this, arguments);
    };
    var fetchOriginal = window.fetch;
    window.fetch = function (input, init) {
        window.__importCalls.push({ method: 'FETCH ' + ((init && init.method) || 'GET'), url: String(input && input.url ? input.url : input) });
        return fetchOriginal.apply(this, arguments);
    };
})();
JS;

/** Answers the upload request with the descriptor the endpoint mints, recording the body sent. */
function importUploadAnswer(string $csv): string
{
    $descriptor = Upload::receive(UploadedFile::fake()->createWithContent('projects.csv', $csv), 'oriel-import:'.ProjectImporter::class.':import:/oriel-projects/import/import')->toArray();

    return sprintf(<<<'JS'
        (() => {
            window.__uploadBodies = [];
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) {
                this.__url = String(url);
                return open.apply(this, arguments);
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (!this.__url.includes('/import/import/upload')) {
                    return send.apply(this, arguments);
                }
                window.__uploadBodies.push(body instanceof FormData ? [...body.keys()] : null);
                Object.defineProperty(this, 'status', { value: 200 });
                Object.defineProperty(this, 'responseText', { value: %s });
                this.getAllResponseHeaders = () => 'content-type: application/json';
                setTimeout(() => this.onload(), 0);
            };
            return true;
        })()
    JS, json_encode(json_encode($descriptor)));
}

function importFile(string $csv, string $name = 'projects.csv'): string
{
    return sprintf(<<<'JS'
        (() => {
            const input = document.querySelector('[data-slot="dialog-content"] input[type=file]');
            const transfer = new DataTransfer();
            transfer.items.add(new File([%s], %s, { type: 'text/csv' }));
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            return input.files.length;
        })()
    JS, json_encode($csv), json_encode($name));
}

function importFixture(): void
{
    // The server runs in-process, so the fake disk keeps the uploads out of the working tree.
    Storage::fake('local');

    User::factory()->create(['email' => 'ada@example.com', 'name' => 'Ada']);
    User::factory()->create(['email' => 'grace@example.com', 'name' => 'Grace']);
}

function openProjectImport(string $mode = 'light'): mixed
{
    $page = withoutMotion(visit('/oriel-projects?as=ada@example.com')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
    $page->script(IMPORT_PROBE_JS);

    return $page->click('button:has-text("Import projects")')
        ->assertVisible('[data-slot="dialog-content"] >> text="Download example CSV file"');
}

const IMPORT_CSV = "Project name,Status,Due,Budget,Owner email\nAtlas,active,2026-12-01,1e2,grace@example.com\nBeacon,paused,,5,\n";

it('draws the mapper from the uploaded file, started on the guesses', function () {
    importFixture();

    $page = openProjectImport();
    $page->script(importUploadAnswer(IMPORT_CSV));

    expect($page->script(importFile(IMPORT_CSV)))->toBe(1);

    $page->assertVisible('[data-slot="dialog-content"] >> text="Columns"')
        ->assertSeeIn('[data-slot="dialog-content"]', 'Owner email')
        ->assertNoJavaScriptErrors();

    // The client sent the file to the import's own upload route, as a multipart body.
    expect($page->script('window.__uploadBodies'))->toBe([['file', 'field']]);
});

it('imports the rows under the reader\'s mapping and offers the failed rows', function () {
    importFixture();

    $page = openProjectImport();
    $page->script(importUploadAnswer(IMPORT_CSV));
    $page->script(importFile(IMPORT_CSV));
    $page->assertVisible('[data-slot="dialog-content"] >> text="Columns"');

    // "Project name" is no guess for the name column, so the reader maps it.
    $page->click('[data-slot="dialog-content"] button[role=combobox]:near(:text("Name"))')
        ->click('[role=option]:has-text("Project name")')
        ->click('[data-slot="dialog-content"] >> text="Import"')
        ->assertSee('Import completed')
        ->assertNoJavaScriptErrors();

    $atlas = Project::query()->where('name', 'Atlas')->sole();

    expect(Import::query()->sole()->only(['total_rows', 'successful_rows']))->toBe(['total_rows' => 2, 'successful_rows' => 1])
        // "1e2" is the number it spells.
        ->and($atlas->budget)->toBe(100)
        ->and($atlas->owner?->email)->toBe('grace@example.com')
        ->and(FailedImportRow::query()->sole()->data['Project name'])->toBe('Beacon');

    $submits = array_values(array_filter((array) $page->script('window.__importCalls'), static fn (array $call): bool => $call['method'] === 'POST' && str_ends_with(parse_url($call['url'], PHP_URL_PATH) ?: '', '/oriel-projects/import/import')));

    // The reader's pick rides the submit, beside the guesses the upload's round trip set.
    expect($submits)->toHaveCount(1)
        ->and(json_decode((string) $submits[0]['body'], true)['columnMap'] ?? null)->toMatchArray(['name' => 'Project name', 'due_date' => 'Due', 'owner' => 'Owner email']);
});

it('passes accessibility with the mapper open, in both modes', function (string $mode) {
    importFixture();

    $page = openProjectImport($mode);
    $page->script(importUploadAnswer(IMPORT_CSV));
    $page->script(importFile(IMPORT_CSV));

    $page->assertVisible('[data-slot="dialog-content"] >> text="Columns"')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

it('passes accessibility with the empty modal open, in both modes', function (string $mode) {
    importFixture();

    openProjectImport($mode)->assertNoAccessibilityIssues();
})->with(['light', 'dark']);
