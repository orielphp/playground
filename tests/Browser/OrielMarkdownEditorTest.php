<?php

declare(strict_types=1);

use App\Models\Project;

/**
 * ADR-0056 at the browser layer (ADR-0009 layer 4), where the editor is a real
 * CodeMirror instance and where an XSS would actually fire.
 *
 * THE HOSTILE MATRIX'S OUTERMOST LAYER lives here. The unit layer pins what
 * MarkdownRenderer produces and the Feature layer pins that the endpoint routes
 * through it; neither can see the DOM the reader ends up looking at, and a
 * sanitizer that is correct in isolation still fails if the renderer injects its
 * output somewhere the earlier layers never look. So the assertions below are
 * about the rendered DOM and about whether anything EXECUTED, with a sentinel
 * that a real payload would have set.
 */
const MARKDOWN_FIELD = '.oriel-markdown';
const PREVIEW_PANE = '.oriel-markdown-preview';

/**
 * Scoped in ADR-0057, when the edit page gained a SECOND editor whose toolbar is
 * also named "Formatting". These assertions were never wrong about what they
 * asserted, only about which element they meant, so they were scoped rather than
 * weakened.
 */
const MARKDOWN_TOOLBAR = '.oriel-markdown-field [role="toolbar"]';

function seedMarkdownProject(string $description = ''): Project
{
    return Project::factory()->create([
        'name' => 'Markdown demo',
        'status' => 'active',
        'description' => $description,
    ]);
}

/** The edit screen for a project, which is where the markdown editor lives. */
function editMarkdown(Project $project)
{
    return visit("/oriel-projects/{$project->getKey()}/edit");
}

// ---------------------------------------------------------------------------
// The editor mounts, and it is EasyMDE
// ---------------------------------------------------------------------------

it('mounts the lazily imported editor and renders Oriels own toolbar, axe-clean in light', function () {
    $project = seedMarkdownProject("# Hello\n\nSome **bold** text.");

    $page = editMarkdown($project)->inLightMode();

    // The dynamic import resolved and EasyMDE took the textarea over: the
    // CodeMirror surface is the proof, and it is what makes this a real editor
    // rather than the bare textarea underneath.
    $page->assertPresent('.CodeMirror')
        // Oriel's toolbar, not EasyMDE's (which would have carried `fa` classes).
        ->assertPresent(MARKDOWN_TOOLBAR)
        ->assertAttribute(MARKDOWN_TOOLBAR, 'aria-label', 'Formatting')
        ->assertNoAccessibilityIssues();

    // The reader's stored markdown reached the editor.
    expect($page->script('document.querySelector(".CodeMirror").CodeMirror.getValue()'))
        ->toContain('# Hello');
});

it('is axe-clean in dark mode too', function () {
    editMarkdown(seedMarkdownProject('Some text.'))
        ->inDarkMode()
        ->assertPresent('.CodeMirror')
        ->assertNoAccessibilityIssues();
});

it('gives every icon-only toolbar button an accessible name, and the toolbar ONE tab stop', function () {
    $page = editMarkdown(seedMarkdownProject());

    $names = $page->script(
        'Array.from(document.querySelectorAll(\'.oriel-markdown-field [role="toolbar"] button\')).map(b => b.getAttribute("aria-label"))',
    );

    expect($names)->not->toBeEmpty();

    foreach ($names as $name) {
        expect($name)->toBeString()->not->toBe('');
    }

    // The ARIA toolbar pattern: one tab stop for the whole group, so reaching the
    // editing surface costs one Tab rather than thirteen.
    expect($page->script(
        'document.querySelectorAll(\'.oriel-markdown-field [role="toolbar"] button[tabindex="0"]\').length',
    ))->toBe(1);
});

it('measures every toolbar target against WCAG 2.2 SC 2.5.8, which axe does not check', function () {
    $page = editMarkdown(seedMarkdownProject());

    $sizes = $page->script(
        'Array.from(document.querySelectorAll(\'.oriel-markdown-field [role="toolbar"] button\')).map(b => { const r = b.getBoundingClientRect(); return [r.width, r.height]; })',
    );

    expect($sizes)->not->toBeEmpty();

    foreach ($sizes as [$width, $height]) {
        expect($width)->toBeGreaterThanOrEqual(24)
            ->and($height)->toBeGreaterThanOrEqual(24);
    }
});

// ---------------------------------------------------------------------------
// The toolbar drives the editor
// ---------------------------------------------------------------------------

it('wraps the selection when a toolbar button is pressed', function () {
    $page = editMarkdown(seedMarkdownProject('plain words here'));

    $page->assertPresent('.CodeMirror');

    // Select "words" (characters 6..11) and press Bold.
    $page->script('(() => { const cm = document.querySelector(".CodeMirror").CodeMirror; cm.setSelection({line:0,ch:6},{line:0,ch:11}); })()');
    $page->click(MARKDOWN_TOOLBAR.' button[aria-label="Bold"]');

    expect($page->script('document.querySelector(".CodeMirror").CodeMirror.getValue()'))
        ->toBe('plain **words** here');
});

// ---------------------------------------------------------------------------
// THE SECURITY INTERLOCK (ADR-0056 D1): EasyMDE's own preview stays unbound
// ---------------------------------------------------------------------------

it('renders NOTHING when EasyMDEs own preview shortcut is pressed', function () {
    // This is the interlock, asserted rather than argued. Installed from npm,
    // EasyMDE's Cmd-P works and renders through `marked`, which does not
    // sanitize. Filament v5 ships that path live and is saved only by `marked`
    // being undeclared there. Oriel unbinds it, so a press must produce no
    // client-rendered markup at all.
    $project = seedMarkdownProject('<script>window.__xss = true</script>');

    $page = editMarkdown($project);
    $page->assertPresent('.CodeMirror');

    $page->keys(MARKDOWN_FIELD.' .CodeMirror textarea', ['Meta', 'p'])
        ->keys(MARKDOWN_FIELD.' .CodeMirror textarea', ['F9']);

    // ASSERTED ON ACTIVATION, NOT ON EXISTENCE. The first draft of this test
    // asserted that no `.editor-preview-side` element existed and failed against
    // correct code: EasyMDE builds that element in its CONSTRUCTOR
    // (`this.gui.sideBySide = this.createSideBySide()`), so it is present from
    // mount whether the shortcut is bound or not. Its presence proves nothing.
    // What the interlock actually claims is that no client-side render HAPPENED,
    // and EasyMDE marks a live preview with an `-active` class, so that is the
    // property measured here.
    $state = $page->script(<<<'JS'
        (() => {
            const active = document.querySelectorAll('.editor-preview-active, .editor-preview-active-side').length;
            const panes = Array.from(document.querySelectorAll('.editor-preview, .editor-preview-side'));
            return {
                active,
                // A rendered preview would have put markup here. Empty means the
                // client-side renderer never ran.
                rendered: panes.map((pane) => pane.innerHTML.trim()).join(''),
                executed: window.__xss === true,
            };
        })()
    JS);

    expect($state['active'])->toBe(0)
        ->and($state['rendered'])->toBe('')
        // The property that actually matters: nothing ran.
        ->and($state['executed'])->toBeFalse();
});

// ---------------------------------------------------------------------------
// The server-rendered preview, and the hostile matrix on the DOM
// ---------------------------------------------------------------------------

it('renders benign markdown through the server preview, formatted', function () {
    // THE POSITIVE CONTROL for the suppression assertions below: if the preview
    // silently rendered nothing, every "no script ran" test would still pass.
    $page = editMarkdown(seedMarkdownProject("# Title\n\n**bold** words"));

    $page->assertPresent('.CodeMirror')
        ->click('button:has-text("Preview")')
        ->assertPresent(PREVIEW_PANE.' h1');

    expect($page->script('document.querySelector("'.PREVIEW_PANE.'").innerHTML'))
        ->toContain('<h1>Title</h1>')
        ->toContain('<strong>bold</strong>');
});

it('RENDERS A HOSTILE PAYLOAD INERT, and nothing executes', function () {
    $payload = <<<'MD'
        <script>window.__xss = true</script>

        <img src=x onerror="window.__xss = true">

        [click me](javascript:window.__xss = true)

        <iframe src="https://evil.test"></iframe>
        MD;

    $page = editMarkdown(seedMarkdownProject($payload));

    $page->assertPresent('.CodeMirror')
        ->click('button:has-text("Preview")')
        ->assertPresent(PREVIEW_PANE);

    // Wait for the round trip to land by asserting the pane stopped saying it was
    // loading; the payload's own text is what proves the response arrived.
    $page->assertSee('click me');

    $inspection = $page->script(<<<'JS'
        (() => {
            const pane = document.querySelector('.oriel-markdown-preview');
            return {
                scripts: pane.querySelectorAll('script').length,
                iframes: pane.querySelectorAll('iframe').length,
                images: pane.querySelectorAll('img').length,
                handlers: Array.from(pane.querySelectorAll('*')).filter(
                    (el) => Array.from(el.attributes).some((a) => a.name.toLowerCase().startsWith('on')),
                ).length,
                unsafeHrefs: Array.from(pane.querySelectorAll('a')).filter(
                    (a) => (a.getAttribute('href') ?? '').toLowerCase().startsWith('javascript:'),
                ).length,
                executed: window.__xss === true,
            };
        })()
    JS);

    // No element of any dangerous kind survived into the DOM the reader sees...
    expect($inspection['scripts'])->toBe(0)
        ->and($inspection['iframes'])->toBe(0)
        // The onerror image is escaped to text, so no <img> element exists either.
        ->and($inspection['images'])->toBe(0)
        ->and($inspection['handlers'])->toBe(0)
        ->and($inspection['unsafeHrefs'])->toBe(0)
        // ...and, the property that actually matters, nothing ran.
        ->and($inspection['executed'])->toBeFalse();
});

it('is axe-clean with the preview open, in both modes', function () {
    $project = seedMarkdownProject("# Heading\n\nSome text with a [link](https://example.test).");

    editMarkdown($project)->inLightMode()
        ->click('button:has-text("Preview")')
        ->assertPresent(PREVIEW_PANE.' h1')
        ->assertNoAccessibilityIssues();

    editMarkdown($project)->inDarkMode()
        ->click('button:has-text("Preview")')
        ->assertPresent(PREVIEW_PANE.' h1')
        ->assertNoAccessibilityIssues();
});

// ---------------------------------------------------------------------------
// STANDING RULE 9: the REQUEST the client makes
// ---------------------------------------------------------------------------

it('posts the markdown STRING to the preview endpoint', function () {
    $page = editMarkdown(seedMarkdownProject('# Recorded'));

    $page->assertPresent('.CodeMirror');

    // Record the request rather than infer it from the DOM: the server would
    // produce identical HTML whether the client sent the right body or not.
    $page->script(<<<'JS'
        (() => {
            window.__requests = [];
            const original = window.XMLHttpRequest.prototype.open;
            window.XMLHttpRequest.prototype.open = function (method, url) {
                window.__requests.push({ method, url });
                return original.apply(this, arguments);
            };
            const send = window.XMLHttpRequest.prototype.send;
            window.XMLHttpRequest.prototype.send = function (body) {
                if (window.__requests.length) {
                    window.__requests[window.__requests.length - 1].body = body;
                }
                return send.apply(this, arguments);
            };
        })()
    JS);

    $page->click('button:has-text("Preview")')
        ->assertPresent(PREVIEW_PANE.' h1');

    $requests = $page->script('window.__requests.filter(r => r.url.includes("markdown/preview"))');

    expect($requests)->toHaveCount(1);

    $request = $requests[0];

    expect(strtolower((string) $request['method']))->toBe('post')
        ->and($request['url'])->toContain('/oriel-projects/markdown/preview');

    // The body carries the markdown as a STRING under the documented key.
    $body = json_decode((string) $request['body'], true);

    expect($body)->toHaveKey('markdown')
        ->and($body['markdown'])->toBeString()
        ->and($body['markdown'])->toContain('# Recorded');
});

it('submits the markdown as a plain string, hostile payload and all', function () {
    $project = seedMarkdownProject('start');

    $page = editMarkdown($project);
    $page->assertPresent('.CodeMirror');

    $page->script('(() => { document.querySelector(".CodeMirror").CodeMirror.setValue("<script>alert(1)<\/script> and **bold**"); })()');

    $page->click('button[type="submit"]')
        ->assertPathIs('/oriel-projects');

    // Stored verbatim as text: the payload round-tripped through a real form
    // submit without being escaped, mangled, or executed anywhere.
    expect($project->fresh()->description)->toBe('<script>alert(1)</script> and **bold**');
});
