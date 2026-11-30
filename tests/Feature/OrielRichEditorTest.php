<?php

declare(strict_types=1);

use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\RichContent\FileAttachmentId;

/**
 * The rich editor's one app-owned endpoint, and the half of the hostile matrix that lives on the
 * server.
 *
 * The unit layer in ../oriel pins what RichContentRenderer produces. What this file pins is that
 * the display path actually routes through it, that the field's declared constraints are enforced
 * where a request can reach them, and that what the form submits is an HTML string that survives
 * verbatim.
 *
 * The verbatim half matters more here than it did for markdown. Markdown is inert until something
 * converts it. This state already is markup, so the column genuinely holds live HTML, and the only
 * thing standing between it and a reader is the render path. That is a deliberate trade, and these
 * tests are what make it checkable rather than merely asserted.
 */
beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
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

    // Stored as-is: sanitizing on the way in is lossy and irreversible, and it would put the
    // security decision somewhere an import or a migration could bypass.
    expect($project->body)->toBe($payload);
})->with('hostile rich payloads');

// The display path is the door, and it is the only one.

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

            // A cell carrying `html` is markup and the renderer treats it as such. There is no
            // `value` beside it.
            expect($json)->toContain('{"html":"<p>Hello<\/p>"}');
        });
});

it('stores a private attachment and answers a signed URL plus the id the image keeps', function () {
    $answer = $this->post(
        '/oriel-projects/rich/attachments',
        ['file' => UploadedFile::fake()->image('diagram.png')],
    )->assertOk()->json();

    $attachment = FileAttachmentId::decode($answer['id']);

    expect($attachment)->toMatchArray(['disk' => 'local', 'visibility' => 'private'])
        ->and($attachment['path'])->toStartWith('rich-attachments/')
        // A temporary URL (the fake disk marks one with its expiry), never the public disk's.
        ->and($answer['url'])->toContain($attachment['path'].'?expiration=')
        ->and($answer['url'])->not->toContain(Storage::disk('public')->url(''));

    Storage::disk('local')->assertExists($attachment['path']);
    Storage::disk('public')->assertMissing($attachment['path']);
});

it('re-signs a stored private image on the edit page and the view page', function () {
    Storage::disk('local')->put('rich-attachments/a.png', 'png');
    $id = FileAttachmentId::encode('local', 'rich-attachments/a.png', 'private');
    $project = Project::factory()->create(['body' => '<p><img src="https://expired.test/a.png" data-id="'.$id.'" alt="a.png"></p>']);

    foreach (["/oriel-projects/{$project->getKey()}/edit", "/oriel-projects/{$project->getKey()}"] as $url) {
        $this->get($url)->assertOk()->assertInertia(function ($page) {
            $json = json_encode($page->toArray()['props']['envelope'], JSON_UNESCAPED_SLASHES);

            expect($json)->not->toContain('expired.test')
                // The display belt writes `=` inside an attribute as `&#61;`.
                ->and($json)->toMatch('~rich-attachments/a\.png\?expiration(=|&#61;)~');
        });
    }
});

it('carries the vocabulary to the editor, labels only', function () {
    $project = Project::factory()->create();

    $this->get("/oriel-projects/{$project->getKey()}/edit")
        ->assertOk()
        ->assertInertia(function ($page) {
            $json = json_encode($page->toArray()['props']['envelope'], JSON_UNESCAPED_SLASHES);

            expect($json)->toContain('"mergeTags":{"name":"Project name","owner":"Owner","status":"Status"}');
        });
});

it('resolves stored tags against the record on the view page, escaping the values', function () {
    $project = Project::factory()->create([
        'name' => 'Apollo <b>11</b>',
        'status' => 'active',
        'body' => '<p>For <span data-type="mergeTag" data-id="name"></span> (<span data-type="mergeTag" data-id="status"></span>)<span data-type="mergeTag" data-id="undeclared"></span></p>',
    ]);

    $this->get("/oriel-projects/{$project->getKey()}")
        ->assertOk()
        ->assertInertia(function ($page) {
            $json = json_encode($page->toArray()['props']['envelope'], JSON_UNESCAPED_SLASHES);

            expect($json)->toContain('{"html":"<p>For Apollo &lt;b&gt;11&lt;/b&gt; (Active)</p>"}')
                ->and($json)->not->toContain('data-type');
        });
});

it('stores a submitted tag verbatim, as the editor emitted it', function () {
    $html = '<p>Dear <span data-type="mergeTag" data-id="owner"></span></p>';

    $this->post('/oriel-projects', ['name' => 'Tagged', 'status' => 'planned', 'body' => $html])->assertRedirect();

    expect(Project::query()->where('name', 'Tagged')->sole()->body)->toBe($html);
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

it('renders the whole demo payload inert on the view page, its benign text and its image kept', function () {
    $project = Project::factory()->create(['body' => '<p>visible text</p>'
        .'<script>window.__xss = true</script>'
        .'<img src=x onerror="window.__xss = true">'
        .'<a href="javascript:window.__xss = true">click me</a>'
        .'<iframe src="https://evil.test"></iframe>'
        .'<p style="position:fixed;inset:0;background:red">overlay</p>'
        .'<p class="fixed inset-0 z-50 bg-red-500">utility overlay</p>']);

    $html = collect(Arr::flatten(shopProps("/oriel-projects/{$project->getKey()}")['envelope']))
        ->first(fn (mixed $value): bool => is_string($value) && str_contains($value, 'visible text'));

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>');
    $xpath = new DOMXPath($dom);
    $count = static fn (string $query): int => $xpath->query($query)->length;

    expect($html)->toBeString()
        ->and($count('//script'))->toBe(0)
        ->and($count('//iframe'))->toBe(0)
        ->and($count('//img'))->toBe(1)
        ->and($count('//@*[starts-with(translate(name(), "ON", "on"), "on")]'))->toBe(0)
        ->and($count('//a[starts-with(translate(@href, "JAVSCRIPT", "javscript"), "javascript:")]'))->toBe(0)
        ->and($count('//*[@style]'))->toBe(0)
        ->and($count('//*[@class and not(starts-with(@class, "oriel-align-"))]'))->toBe(0);
});
