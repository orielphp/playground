<?php

declare(strict_types=1);

use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * ADR-0057 at the Feature layer: the one app-owned endpoint, and the half of the
 * hostile matrix that lives on the server.
 *
 * The unit layer in ../oriel pins what RichContentRenderer produces. What this
 * file pins is that the DISPLAY PATH actually routes through it, that the field's
 * declared constraints are enforced where a request can reach them, and, standing
 * rule 9, that what the form SUBMITS is an HTML string that survives verbatim.
 *
 * The verbatim half matters more here than it did for markdown, and it is worth
 * being blunt about why. Markdown is inert until something converts it. This state
 * already IS markup, so the column genuinely holds live HTML, and the only thing
 * standing between it and a reader is the render path. That is the trade ADR-0057
 * D2 made deliberately, and these tests are what make it checkable rather than
 * merely asserted.
 */
beforeEach(function (): void {
    Storage::fake('public');
});

/** The demo payloads, shared by the store-verbatim and render-inert halves below. */
dataset('hostile rich payloads', [
    'a script block' => '<p>hello</p><script>window.__xss=1</script>',
    'an image handler' => '<img src="https://h.test/x.png" onerror="window.__xss=1" alt="x">',
    'a javascript href' => '<a href="javascript:window.__xss=1">click</a>',
    'an iframe' => '<iframe src="https://evil.test"></iframe>',
    'a fixed-position style' => '<p style="position:fixed;inset:0;background:red">overlay</p>',
    'a host utility class' => '<p class="fixed inset-0 z-50 bg-red-500">overlay</p>',
]);

// ---------------------------------------------------------------------------
// The editor reaches the page
// ---------------------------------------------------------------------------

it('renders the body as a rich editor carrying its attachment endpoint', function () {
    $project = Project::factory()->create();

    $this->get("/oriel-projects/{$project->getKey()}/edit")
        ->assertOk()
        ->assertInertia(function ($page) {
            // UNESCAPED_SLASHES because json_encode escapes them by default, and
            // a URL assertion against the escaped form silently never matches.
            $json = json_encode($page->toArray()['props']['envelope'], JSON_UNESCAPED_SLASHES);

            expect($json)->toContain('"rich-editor"')
                ->and($json)->toContain('/oriel-projects/rich/attachments')
                // The toolbar's accessible names are resolved server-side, so an
                // icon-only control never reaches the client unnamed.
                ->and($json)->toContain('"superscript":"Superscript"')
                // The eleven cell operations ship because the default toolbar
                // carries `table`.
                ->and($json)->toContain('"tableToggleHeaderRow":"Toggle header row"')
                // No preview endpoint exists for this field, and none should:
                // the editing surface already shows the finished document.
                ->and($json)->not->toContain('/oriel-projects/rich/preview');
        });
});

it('carries no toolbar on the wire, because the demo leaves it at the v5 default', function () {
    $project = Project::factory()->create();

    $this->get("/oriel-projects/{$project->getKey()}/edit")
        ->assertOk()
        ->assertInertia(function ($page) {
            $envelope = json_encode($page->toArray()['props']['envelope']);

            // Canonical minimisation over a COMPUTED default: the adapter holds
            // the same six groups, so an untouched toolbar serializes nothing.
            expect($envelope)->not->toContain('"toolbarButtons"');
        });
});

// ---------------------------------------------------------------------------
// STANDING RULE 9: what the client SUBMITS is an HTML string
// ---------------------------------------------------------------------------

it('stores the submitted HTML verbatim, as a string', function () {
    $html = '<h2>Release notes</h2><p class="oriel-align-center">Shipped <strong>rich text</strong>.</p>';

    $this->post('/oriel-projects', [
        'name' => 'Rich demo',
        'status' => 'planned',
        'body' => $html,
    ])->assertRedirect();

    $project = Project::query()->where('name', 'Rich demo')->sole();

    // Byte-for-byte: nothing was sanitized, escaped or normalised on the way in,
    // and the column holds exactly the string the editor emitted.
    expect($project->body)->toBe($html)->toBeString();
});

it('ROUND-TRIPS A HOSTILE PAYLOAD, storing it unexecuted and unmangled', function (string $payload) {
    $this->post('/oriel-projects', [
        'name' => 'Hostile rich',
        'status' => 'planned',
        'body' => $payload,
    ])->assertRedirect();

    $project = Project::query()->where('name', 'Hostile rich')->sole();

    // Stored as-is, which is the D2 posture: sanitizing on the way in is lossy
    // and irreversible, and it would put the security decision somewhere an
    // import or a migration could bypass.
    expect($project->body)->toBe($payload);
})->with('hostile rich payloads');

// ---------------------------------------------------------------------------
// The display path is the door, and it is the only one
// ---------------------------------------------------------------------------

it('renders a stored hostile payload inert on the view page', function (string $payload) {
    $project = Project::factory()->create(['body' => $payload]);

    $this->get("/oriel-projects/{$project->getKey()}")
        ->assertOk()
        ->assertInertia(function ($page) {
            $json = json_encode($page->toArray()['props']['envelope']);

            expect($json)->not->toContain('<script')
                ->and($json)->not->toContain('onerror')
                ->and($json)->not->toContain('javascript:')
                ->and($json)->not->toContain('<iframe')
                // v5 allows `style` on every element and documents the CSS attack
                // that survives it; nothing here allows it.
                ->and($json)->not->toContain('position:fixed')
                // And the class filter, which no allow-list would have objected
                // to, because `fixed inset-0` executes nothing.
                ->and($json)->not->toContain('inset-0');
        });
})->with('hostile rich payloads');

it('renders benign stored content as markup, which is the positive control', function () {
    // Every assertion above passes just as happily on a page that renders NOTHING.
    $project = Project::factory()->create([
        'body' => '<h2>Kickoff</h2><p class="oriel-align-center">Ship <strong>early</strong>.</p>',
    ]);

    $this->get("/oriel-projects/{$project->getKey()}")
        ->assertOk()
        ->assertInertia(function ($page) {
            $json = json_encode($page->toArray()['props']['envelope']);

            expect($json)->toContain('<h2>Kickoff<\/h2>')
                ->and($json)->toContain('<strong>early<\/strong>')
                // The one class the stylesheet defines survived the same filter
                // that dropped the host utilities above.
                ->and($json)->toContain('oriel-align-center');
        });
});

it('renders the cell under the markup key rather than as a value', function () {
    $project = Project::factory()->create(['body' => '<p>Hello</p>']);

    $this->get("/oriel-projects/{$project->getKey()}")
        ->assertOk()
        ->assertInertia(function ($page) {
            $json = json_encode($page->toArray()['props']['envelope']);

            // The ADR-0053 bounding pattern: a cell carrying `html` is markup and
            // the renderer treats it as such. There is no `value` beside it.
            expect($json)->toContain('{"html":"<p>Hello<\/p>"}');
        });
});

// ---------------------------------------------------------------------------
// The attachment endpoint
// ---------------------------------------------------------------------------

it('stores an attachment and answers with a URL the document can embed', function () {
    $url = $this->post(
        '/oriel-projects/rich/attachments',
        ['file' => UploadedFile::fake()->image('diagram.png')],
    )->assertOk()->json('url');

    expect($url)->toBeString()->toContain('rich-attachments/');

    Storage::disk('public')->assertExists(
        str_replace(Storage::disk('public')->url(''), '', $url),
    );
});

it('refuses an attachment whose type the field did not accept', function () {
    $this->post(
        '/oriel-projects/rich/attachments',
        ['file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
    )->assertStatus(302);
});

it('refuses an attachment over the declared ceiling, re-checked on the server', function () {
    // 2048 KB is what the field declares; the wire copy was only an affordance.
    $this->post(
        '/oriel-projects/rich/attachments',
        ['file' => UploadedFile::fake()->create('huge.png', 4096, 'image/png')],
    )->assertStatus(302);
});

it('refuses a request carrying no file at all', function () {
    $this->post('/oriel-projects/rich/attachments', [])->assertStatus(302);
});
