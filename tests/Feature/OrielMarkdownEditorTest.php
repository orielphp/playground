<?php

declare(strict_types=1);

use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * ADR-0056 at the Feature layer: the two app-owned endpoints, and the half of the
 * hostile matrix (D6) that lives on the server.
 *
 * The unit layer in ../oriel pins what MarkdownRenderer produces. What this file
 * pins is that the ENDPOINT actually routes through it, that the field's declared
 * constraints are enforced where a request can reach them, and — standing rule 9 —
 * that what the form SUBMITS is a markdown string that survives verbatim.
 */
beforeEach(function (): void {
    Storage::fake('public');
});

// ---------------------------------------------------------------------------
// The editor reaches the page
// ---------------------------------------------------------------------------

it('renders the description as a markdown editor carrying both endpoints', function () {
    $project = Project::factory()->create();

    $this->get("/oriel-projects/{$project->getKey()}/edit")
        ->assertOk()
        ->assertInertia(function ($page) {
            // UNESCAPED_SLASHES because json_encode escapes them by default, and
            // a URL assertion against the escaped form silently never matches.
            $json = json_encode($page->toArray()['props']['envelope'], JSON_UNESCAPED_SLASHES);

            expect($json)->toContain('"markdown-editor"')
                ->and($json)->toContain('/oriel-projects/markdown/preview')
                ->and($json)->toContain('/oriel-projects/markdown/attachments')
                // The toolbar's accessible names are resolved server-side, so an
                // icon-only control never reaches the client unnamed.
                ->and($json)->toContain('"attachFiles":"Attach a file"');
        });
});

// ---------------------------------------------------------------------------
// The preview endpoint, and the hostile matrix on it
// ---------------------------------------------------------------------------

it('renders benign markdown to formatted HTML', function () {
    // THE POSITIVE CONTROL for every suppression assertion below.
    $this->postJson('/oriel-projects/markdown/preview', [
        'markdown' => "# Title\n\n**bold** and [link](https://example.test)",
    ])
        ->assertOk()
        ->assertJson(fn ($json) => $json->where('html', fn (string $html): bool => str_contains($html, '<h1>Title</h1>')
            && str_contains($html, '<strong>bold</strong>')
            && str_contains($html, 'href="https://example.test"')
        ));
});

it('treats an empty editor as an empty preview', function () {
    $this->postJson('/oriel-projects/markdown/preview', ['markdown' => ''])
        ->assertOk()
        ->assertJson(['html' => '']);
});

dataset('hostile previews', [
    'a script block' => ["<script>alert('xss')</script>", ['<script']],
    'an image error handler' => ['<img src=x onerror="alert(1)">', ['<img src=x']],
    'an iframe' => ['<iframe src="https://evil.test"></iframe>', ['<iframe']],
    'a javascript link' => ['[click](javascript:alert(1))', ['javascript:']],
    'a data uri link' => ['[click](data:text/html;base64,PHNjcmlwdD4=)', ['data:text/html']],
    'a javascript image' => ['![x](javascript:alert(1))', ['javascript:']],
    'a form' => ['<form action="https://evil.test"></form>', ['<form']],
]);

it('never returns executable markup from the preview endpoint', function (string $markdown, array $forbidden) {
    $html = $this->postJson('/oriel-projects/markdown/preview', ['markdown' => $markdown])
        ->assertOk()
        ->json('html');

    foreach ($forbidden as $needle) {
        expect($html)->not->toContain($needle);
    }
})->with('hostile previews');

// ---------------------------------------------------------------------------
// STANDING RULE 9: what the client SUBMITS is a markdown string
// ---------------------------------------------------------------------------

it('stores the submitted markdown verbatim, as a string', function () {
    $markdown = "# Release notes\n\n- shipped **markdown**\n- see [docs](https://example.test)";

    $this->post('/oriel-projects', [
        'name' => 'Markdown demo',
        'status' => 'planned',
        'description' => $markdown,
    ])->assertRedirect();

    $project = Project::query()->where('name', 'Markdown demo')->sole();

    // Byte-for-byte: no HTML was stored, nothing was escaped on the way in, and
    // the column holds exactly what the reader typed.
    expect($project->description)->toBe($markdown);
});

it('ROUND-TRIPS A HOSTILE PAYLOAD AS TEXT, storing it unexecuted and unmangled', function () {
    // The payload is stored as-is. That is correct and deliberate: markdown is
    // text, and sanitizing on the way IN would corrupt a document that legitimately
    // discusses script tags. Safety is owed at the moment it becomes HTML, which
    // is the preview endpoint, asserted above and in the browser layer.
    $payload = "<script>alert('xss')</script>\n\n[click](javascript:alert(1))";

    $this->post('/oriel-projects', [
        'name' => 'Hostile markdown',
        'status' => 'planned',
        'description' => $payload,
    ])->assertRedirect();

    $project = Project::query()->where('name', 'Hostile markdown')->sole();

    expect($project->description)->toBe($payload);

    // ...and the SAME stored payload, previewed, comes back inert.
    $html = $this->postJson('/oriel-projects/markdown/preview', ['markdown' => $project->description])
        ->assertOk()
        ->json('html');

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('javascript:');
});

// ---------------------------------------------------------------------------
// The attachment endpoint
// ---------------------------------------------------------------------------

it('stores an attachment and answers with a URL the markdown can embed', function () {
    $url = $this->post(
        '/oriel-projects/markdown/attachments',
        ['file' => UploadedFile::fake()->image('diagram.png')],
        ['Accept' => 'application/json'],
    )->assertOk()->json('url');

    expect($url)->toBeString()->toContain('markdown-attachments');

    expect(Storage::disk('public')->allFiles('markdown-attachments'))->toHaveCount(1);
});

it('refuses an attachment whose type the field never declared', function () {
    $this->post(
        '/oriel-projects/markdown/attachments',
        ['file' => UploadedFile::fake()->create('payload.html', 8, 'text/html')],
        ['Accept' => 'application/json'],
    )->assertStatus(422);

    // Nothing was written: the boundary refuses BEFORE the controller stores.
    expect(Storage::disk('public')->allFiles('markdown-attachments'))->toBeEmpty();
});

it('refuses an attachment past the declared size ceiling', function () {
    // The field declares 2048KB; this is 4MB.
    $this->post(
        '/oriel-projects/markdown/attachments',
        ['file' => UploadedFile::fake()->create('huge.png', 4096, 'image/png')],
        ['Accept' => 'application/json'],
    )->assertStatus(422);

    expect(Storage::disk('public')->allFiles('markdown-attachments'))->toBeEmpty();
});

it('refuses a request carrying no file', function () {
    $this->post('/oriel-projects/markdown/attachments', [], ['Accept' => 'application/json'])
        ->assertStatus(422);
});
