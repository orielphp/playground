<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;

/**
 * The rich editor in a browser, where the editor is a real ProseMirror instance and where an XSS
 * would actually fire.
 *
 * The hostile matrix's outermost layer lives here, and it has two surfaces where reader text
 * becomes markup: the view page, where stored markup renders to other readers, and the edit page,
 * where the same stored markup is loaded back into the editing surface. The second is easy to
 * forget: the server sanitizer never touches the value on that path, and what makes it inert there
 * is Tiptap's own schema dropping nodes it has no rule for.
 *
 * Both are asserted below, each with a `window.__xss` sentinel that a real payload would have set,
 * and each beside a positive control.
 */
const RICH_SURFACE = '.oriel-rich-editor';

/**
 * Every toolbar selector is scoped to the rich field, because the edit page also
 * carries the MARKDOWN editor and both toolbars are named "Formatting". That is
 * the correct name for both, so the scoping belongs in the selector rather than
 * in a renamed control.
 */
const RICH_TOOLBAR = '.oriel-rich-field [role="toolbar"]';

function seedRichProject(string $body = ''): Project
{
    return Project::factory()->create([
        'name' => 'Rich demo',
        'status' => 'active',
        'body' => $body,
    ]);
}

/** The edit screen, which is where the rich editor lives. */
function editRich(Project $project)
{
    return visit("/oriel-projects/{$project->getKey()}/edit");
}

/** The view screen, which is where stored content renders read-only. */
function viewRich(Project $project)
{
    return visit("/oriel-projects/{$project->getKey()}");
}

/** The payload used by both hostile assertions, so the two surfaces face the same input. */
const HOSTILE_BODY = '<p>visible text</p>'
    .'<script>window.__xss = true</script>'
    .'<img src=x onerror="window.__xss = true">'
    .'<a href="javascript:window.__xss = true">click me</a>'
    .'<iframe src="https://evil.test"></iframe>'
    .'<p style="position:fixed;inset:0;background:red">overlay</p>'
    .'<p class="fixed inset-0 z-50 bg-red-500">utility overlay</p>';

it('mounts the lazily imported editor and renders Oriels own toolbar, axe-clean in light', function () {
    $project = seedRichProject('<h2>Hello</h2><p>Some <strong>bold</strong> text.</p>');

    $page = editRich($project)->inLightMode();

    // The dynamic import resolved and Tiptap took the div over. The ProseMirror
    // class is the proof, and it is what makes this a real editor rather than an
    // empty box with a toolbar above it.
    $page->assertPresent(RICH_SURFACE.' .ProseMirror')
        // The stored content parsed back into the document.
        ->assertSee('Hello')
        ->assertPresent(RICH_TOOLBAR)
        ->assertNoAccessibilityIssues();
});

it('is axe-clean in dark mode too', function () {
    $page = editRich(seedRichProject('<p>Some text.</p>'))->inDarkMode();

    $page->assertPresent(RICH_SURFACE.' .ProseMirror')
        ->assertNoAccessibilityIssues();
});

it('names every toolbar control and keeps the toolbar to ONE tab stop', function () {
    $page = editRich(seedRichProject());

    $page->assertPresent(RICH_SURFACE.' .ProseMirror');

    $toolbar = $page->script(<<<'JS'
        (() => {
            const bar = document.querySelector('.oriel-rich-field [role="toolbar"]');
            const buttons = Array.from(bar.querySelectorAll('button'));
            return {
                total: buttons.length,
                named: buttons.filter((b) => (b.getAttribute('aria-label') ?? '').length > 0).length,
                tabbable: buttons.filter((b) => b.getAttribute('tabindex') === '0').length,
                label: bar.getAttribute('aria-label'),
            };
        })()
    JS);

    // v5 gives every one of these tabindex="-1" with no arrow-key handler, so its
    // toolbar has ZERO tab stops and cannot be reached by Tab at all. This has
    // exactly one, and the arrows rove within it.
    expect($toolbar['total'])->toBeGreaterThan(0)
        ->and($toolbar['named'])->toBe($toolbar['total'])
        ->and($toolbar['tabbable'])->toBe(1)
        ->and($toolbar['label'])->toBe('Formatting');
});

it('measures every toolbar target against WCAG 2.2 SC 2.5.8, which axe does not check', function () {
    $page = editRich(seedRichProject());

    $page->assertPresent(RICH_SURFACE.' .ProseMirror');

    $sizes = $page->script(
        'Array.from(document.querySelectorAll(\'.oriel-rich-field [role="toolbar"] button\')).map(b => { const r = b.getBoundingClientRect(); return [r.width, r.height]; })',
    );

    expect($sizes)->not->toBeEmpty();

    foreach ($sizes as [$width, $height]) {
        expect($width)->toBeGreaterThanOrEqual(24)
            ->and($height)->toBeGreaterThanOrEqual(24);
    }
});

it('marks the selection bold and reports the button as pressed', function () {
    $page = editRich(seedRichProject('<p>plain words here</p>'));

    $page->assertPresent(RICH_SURFACE.' .ProseMirror');

    // Select through the editor rather than by building a Range by hand: a Range
    // applied over a live ProseMirror document raises "Applying a mismatched
    // transaction", because the editor's own state has not been told about it.
    // keys(), not press(): press() in this plugin presses a BUTTON by its label,
    // so a key combination handed to it is looked up as a control and times out.
    $page->click(RICH_SURFACE.' .ProseMirror p')
        ->keys(RICH_SURFACE.' .ProseMirror', 'ControlOrMeta+a')
        ->click(RICH_TOOLBAR.' button[aria-label="Bold"]');

    $state = $page->script(<<<'JS'
        (() => ({
            markup: document.querySelector('.oriel-rich-editor .ProseMirror').innerHTML,
            pressed: document.querySelector('.oriel-rich-field [role="toolbar"] button[aria-label="Bold"]').getAttribute('aria-pressed'),
        }))()
    JS);

    expect($state['markup'])->toContain('<strong>')
        // aria-pressed is what a screen reader hears, so it is asserted rather
        // than only the visual class.
        ->and($state['pressed'])->toBe('true');
});

it('shows the cell operations only while the caret is inside a table', function () {
    $page = editRich(seedRichProject('<p>no table yet</p>'));

    $page->assertPresent(RICH_SURFACE.' .ProseMirror');

    // One toolbar to start with: the docked table toolbar is not an always-present
    // row of controls that do nothing.
    expect($page->script('document.querySelectorAll(\'.oriel-rich-field [role="toolbar"]\').length'))->toBe(1);

    $page->click(RICH_SURFACE.' .ProseMirror p')
        ->click(RICH_TOOLBAR.' button[aria-label="Table"]');

    $after = $page->script(<<<'JS'
        (() => {
            const bars = Array.from(document.querySelectorAll('.oriel-rich-field [role="toolbar"]'));
            const table = bars.find((b) => b.getAttribute('aria-label') === 'Table');
            return {
                bars: bars.length,
                cells: document.querySelectorAll('.oriel-rich-editor .ProseMirror table td, .oriel-rich-editor .ProseMirror table th').length,
                tools: table ? table.querySelectorAll('button').length : 0,
                named: table
                    ? Array.from(table.querySelectorAll('button')).filter((b) => (b.getAttribute('aria-label') ?? '').length > 0).length
                    : 0,
            };
        })()
    JS);

    // A 3x3 table with a header row, and the eleven cell operations beside it.
    expect($after['bars'])->toBe(2)
        ->and($after['cells'])->toBe(9)
        ->and($after['tools'])->toBe(11)
        ->and($after['named'])->toBe(11);
});

it('is axe-clean with the table toolbar showing, in both modes', function () {
    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = editRich(seedRichProject('<table><tbody><tr><th>H</th></tr><tr><td>c</td></tr></tbody></table>'))->{$mode}();

        $page->assertPresent(RICH_SURFACE.' .ProseMirror');

        // Put the caret in a cell so the docked toolbar renders, then scan the
        // settled state rather than a transition.
        $page->click('.oriel-rich-editor .ProseMirror table td');
        $page->assertPresent('.oriel-rich-field [role="toolbar"][aria-label="Table"]');

        $page->assertNoAccessibilityIssues();
    }
});

it('RENDERS A HOSTILE PAYLOAD INERT on the view page, and nothing executes', function () {
    $page = viewRich(seedRichProject(HOSTILE_BODY));

    // The benign part of the same payload arrived, which is what proves the entry
    // rendered at all rather than failing closed.
    $page->assertSee('visible text');

    $inspection = $page->script(<<<'JS'
        (() => {
            const prose = document.querySelector('.oriel-prose');
            return {
                found: prose !== null,
                scripts: prose.querySelectorAll('script').length,
                iframes: prose.querySelectorAll('iframe').length,
                images: prose.querySelectorAll('img').length,
                handlers: Array.from(prose.querySelectorAll('*')).filter(
                    (el) => Array.from(el.attributes).some((a) => a.name.toLowerCase().startsWith('on')),
                ).length,
                unsafeHrefs: Array.from(prose.querySelectorAll('a')).filter(
                    (a) => (a.getAttribute('href') ?? '').toLowerCase().startsWith('javascript:'),
                ).length,
                styled: prose.querySelectorAll('[style]').length,
                hostClasses: Array.from(prose.querySelectorAll('[class]')).filter(
                    (el) => Array.from(el.classList).some((c) => !c.startsWith('oriel-align-')),
                ).length,
                executed: window.__xss === true,
            };
        })()
    JS);

    expect($inspection['found'])->toBeTrue()
        ->and($inspection['scripts'])->toBe(0)
        ->and($inspection['iframes'])->toBe(0)
        // Not zero, and this is where rich content differs from markdown, whose preview escapes
        // the same payload to text. Here the state is markup, so the element survives with its
        // handler stripped and its relative src left inert. What matters is that nothing on it can
        // run, not that the tag is gone.
        ->and($inspection['images'])->toBe(1)
        ->and($inspection['handlers'])->toBe(0)
        ->and($inspection['unsafeHrefs'])->toBe(0)
        // Belt one has no objection to either of these two, which is the whole
        // reason belt two exists: neither executes anything, and both paint over
        // the page using the host's own compiled CSS.
        ->and($inspection['styled'])->toBe(0)
        ->and($inspection['hostClasses'])->toBe(0)
        // ...and, the property that actually matters, nothing ran.
        ->and($inspection['executed'])->toBeFalse();
});

it('renders benign stored content as real markup on the view page, which is the positive control', function () {
    $page = viewRich(seedRichProject(
        '<h2>Kickoff</h2><p class="oriel-align-center">Ship <strong>early</strong>.</p>'
        .'<table><tbody><tr><th>Phase</th></tr><tr><td>One</td></tr></tbody></table>',
    ));
    awaitMounted($page);

    $rendered = $page->script(<<<'JS'
        (() => {
            const prose = document.querySelector('.oriel-prose');
            return {
                headings: prose.querySelectorAll('h2').length,
                strong: prose.querySelectorAll('strong').length,
                cells: prose.querySelectorAll('td, th').length,
                aligned: prose.querySelectorAll('.oriel-align-center').length,
                centred: getComputedStyle(prose.querySelector('.oriel-align-center')).textAlign,
            };
        })()
    JS);

    // Every suppression assertion above would pass on a page that rendered
    // nothing at all; these are what distinguish "the belts held" from "the
    // entry is broken".
    expect($rendered['headings'])->toBe(1)
        ->and($rendered['strong'])->toBe(1)
        ->and($rendered['cells'])->toBe(2)
        ->and($rendered['aligned'])->toBe(1)
        // And the class is not merely present: the stylesheet defines it, which
        // is the other half of choosing a class over an inline style.
        ->and($rendered['centred'])->toBe('center');
});

it('is axe-clean on the view page with rich content rendered, in both modes', function () {
    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        viewRich(seedRichProject('<h2>Heading</h2><p>Text with a <a href="https://example.test">link</a>.</p>'))
            ->{$mode}()
            ->assertNoAccessibilityIssues();
    }
});

it('LOADS A HOSTILE PAYLOAD BACK INTO THE EDITOR INERT, where no server sanitizer runs', function () {
    // This is the path verbatim storage creates and the one the server never sees
    // again: the raw column value is prefilled into the form and handed to Tiptap.
    // What makes it inert here is the editor's own schema refusing nodes it has no
    // parse rule for, which is a different belt from the one the view page uses.
    $page = editRich(seedRichProject(HOSTILE_BODY));

    $page->assertPresent(RICH_SURFACE.' .ProseMirror')
        ->assertSee('visible text');

    $inspection = $page->script(<<<'JS'
        (() => {
            const surface = document.querySelector('.oriel-rich-editor .ProseMirror');
            return {
                scripts: surface.querySelectorAll('script').length,
                iframes: surface.querySelectorAll('iframe').length,
                handlers: Array.from(surface.querySelectorAll('*')).filter(
                    (el) => Array.from(el.attributes).some((a) => a.name.toLowerCase().startsWith('on')),
                ).length,
                unsafeHrefs: Array.from(surface.querySelectorAll('a')).filter(
                    (a) => (a.getAttribute('href') ?? '').toLowerCase().startsWith('javascript:'),
                ).length,
                executed: window.__xss === true,
            };
        })()
    JS);

    expect($inspection['scripts'])->toBe(0)
        ->and($inspection['iframes'])->toBe(0)
        ->and($inspection['handlers'])->toBe(0)
        ->and($inspection['unsafeHrefs'])->toBe(0)
        ->and($inspection['executed'])->toBeFalse();
});

it('drops a stored link whose scheme the DISPLAY belt would strip, and keeps one it renders', function () {
    // The editor's Link allow-list is narrowed to the display belt's three schemes (http, https
    // and mailto), so one stored value renders one way: a stored `tel:` link that survived an edit
    // round trip and then vanished on display would be two renderings of one value. This is what
    // that narrowing looks like on stored data.
    $project = seedRichProject(
        '<p>Call <a href="tel:+15551234567">the office</a> or read the '
        .'<a href="https://example.test/handbook">handbook</a>.</p>',
    );

    $page = editRich($project);

    $page->assertPresent(RICH_SURFACE.' .ProseMirror')
        ->assertSee('the office');

    $anchors = $page->script(<<<'JS'
        (() => {
            const surface = document.querySelector('.oriel-rich-editor .ProseMirror');
            const hrefs = Array.from(surface.querySelectorAll('a')).map((a) => a.getAttribute('href') ?? '');

            return {
                tel: hrefs.filter((href) => href.toLowerCase().startsWith('tel:')).length,
                https: hrefs.filter((href) => href.toLowerCase().startsWith('https:')).length,
                total: hrefs.length,
            };
        })()
    JS);

    // The narrowing: no anchor survives for the refused scheme.
    expect($anchors['tel'])->toBe(0)
        // THE POSITIVE CONTROL, and it is the assertion that makes the one above
        // mean anything: a scheme both belts accept still arrives as a link, so
        // "no tel: anchor" is the narrowing rather than a broken editor that
        // dropped every link, or a payload that never loaded.
        ->and($anchors['https'])->toBe(1)
        ->and($anchors['total'])->toBe(1);

    // The text is not lost with the anchor: Tiptap drops the mark, not the node.
    $page->assertSee('the office')->assertNoJavaScriptErrors();
});

it('submits an HTML STRING, not a document, and the alignment travels as a class', function () {
    $project = seedRichProject('<p>starting text</p>');

    $page = editRich($project);

    $page->assertPresent(RICH_SURFACE.' .ProseMirror');

    // Put the caret in the paragraph and centre it, so the submitted value
    // contains something only the class-rendering extension could have produced.
    $page->click('.oriel-rich-editor .ProseMirror p');
    $page->click(RICH_TOOLBAR.' button[aria-label="Align centre"]');

    $submitted = $page->script('document.querySelector(\'.oriel-rich-editor .ProseMirror\').innerHTML');

    // The class, never a style attribute: this is the divergence from v5 asserted
    // at the point where it actually matters, on what leaves the browser.
    expect($submitted)->toContain('oriel-align-center')
        ->and($submitted)->not->toContain('text-align')
        ->and($submitted)->not->toContain('style=');
});

// A document v5 wrote.

it('migrates v5 class names to the oriel ones in the request the editor sends on the first edit', function () {
    $v5 = '<div class="lead"><p>intro</p></div>'
        .'<p><span class="color" data-color="red" style="--color: red; --dark-color: red">hot</span></p>'
        .'<div class="grid-layout" data-cols="3" data-from-breakpoint="md" style="grid-template-columns: repeat(3, 1fr)">'
        .'<div class="grid-layout-col" data-col-span="1" style="grid-column: span 1;"><p>a</p></div>'
        .'<div class="grid-layout-col" data-col-span="2" style="grid-column: span 2;"><p>b</p></div></div>'
        .'<p class="lead">not a block, stays plain</p>';

    $project = seedRichProject($v5);

    $page = withoutMotion(editRich($project));
    $page->assertPresent(RICH_SURFACE.' .ProseMirror');

    $page->script(<<<'JS'
        window.__richBodies = [];
        window.__richSend = window.__richSend || XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') { window.__richBodies.push(body); }
            else if (body instanceof FormData) { window.__richBodies.push(JSON.stringify(Object.fromEntries(body.entries()))); }
            return window.__richSend.call(this, body);
        };
        null;
    JS);

    // The editor parses on load but only writes on an edit, so an untouched save sends the stored
    // string as it was; the first edit is what serialises the document.
    $loaded = $page->script('document.querySelector(\'.oriel-rich-editor .ProseMirror\').innerHTML');

    expect($loaded)->toContain('class="oriel-lead"')->and($loaded)->not->toContain('class="lead"');

    $page->click('.oriel-rich-editor .ProseMirror .oriel-lead p');
    $page->click(RICH_TOOLBAR.' button[aria-label="Align centre"]');

    $page->click('form >> text="Save changes"')->assertVisible('[data-sonner-toast][data-type="success"]');

    $sent = collect($page->script('window.__richBodies'))->first(fn ($body) => str_contains($body, 'intro'));

    expect($sent)->not->toBeNull();

    $body = json_decode($sent, true)['body'] ?? $sent;
    $body = is_string($body) ? $body : json_encode($body);

    expect($body)->toContain('oriel-align-center')
        ->and($body)->toContain('oriel-lead')
        ->and($body)->toContain('oriel-color')
        ->and($body)->toContain('oriel-grid')
        ->and($body)->toContain('oriel-grid-col')
        ->and($body)->toContain('data-col-span')
        ->and($body)->toContain('not a block, stays plain')
        ->and($body)->not->toMatch('/class=\\\\?"(lead|color|grid-layout|grid-layout-col)\\\\?"/')
        ->and($body)->not->toContain('grid-layout')
        ->and($body)->not->toContain('grid-template-columns');

    expect($project->fresh()->body)->toContain('oriel-lead')->and($project->fresh()->body)->not->toContain('grid-layout');
});

/** The production build's chunks that carry Tiptap, read off the manifest the test server serves. */
function tiptapChunks(): array
{
    $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);

    return array_values(array_filter(
        array_unique(array_column($manifest, 'file')),
        static fn (string $file): bool => str_ends_with($file, '.js') && str_contains((string) file_get_contents(public_path('build/'.$file)), 'tiptap'),
    ));
}

/** How many times the page has fetched each of the given build files, from its own resource timing. */
function fetchedBuildFiles($page, array $files): array
{
    return (array) $page->script('((files) => Object.fromEntries(files.map((file) => [file, performance.getEntriesByType("resource").filter((entry) => new URL(entry.name).pathname === "/build/" + file).length])))('.json_encode($files).')');
}

it('ships Tiptap in one chunk, which an order\'s edit page fetches once for its notes', function () {
    $order = Order::factory()->create();
    [$chunk] = tiptapChunks();

    expect(tiptapChunks())->toHaveCount(1);

    $page = withoutMotion(visit("/shop/orders/{$order->id}/edit"))->assertPresent('.ProseMirror');

    expect(fetchedBuildFiles($page, [$chunk]))->toBe([$chunk => 1]);
});

it('fetches no Tiptap on a page without an editor', function () {
    Order::factory()->count(2)->create();
    $chunks = tiptapChunks();

    $page = withoutMotion(visit('/shop/orders'))->assertPresent('[data-slot="table-body"] tr [data-slot="table-row-link"]');
    // Settled: every request the page made has ended, the lazy reads included.
    eventually(fn () => expect($page->script('performance.getEntriesByType("resource").every((entry) => entry.responseEnd > 0)'))->toBeTrue());

    // Positive control: the page's own entry chunk is counted by the same read.
    $entry = json_decode((string) file_get_contents(public_path('build/manifest.json')), true)['resources/js/app.ts']['file'];

    expect(fetchedBuildFiles($page, [...$chunks, $entry]))->toBe([...array_fill_keys($chunks, 0), $entry => 1]);
});

it('fetches the editor for a modal nobody opened only when it opens', function () {
    Customer::factory()->create();
    [$chunk] = tiptapChunks();

    $page = withoutMotion(visit('/shop/customers'))->assertPresent('[data-slot="table-body"] tr');
    eventually(fn () => expect($page->script('performance.getEntriesByType("resource").every((entry) => entry.responseEnd > 0)'))->toBeTrue());

    expect(fetchedBuildFiles($page, [$chunk]))->toBe([$chunk => 0]);

    $page->click('[data-slot="table-body"] tr:first-child button:has-text("Send email")');
    awaitDialogOpen($page)->assertPresent('[role="dialog"] .ProseMirror');

    expect(fetchedBuildFiles($page, [$chunk]))->toBe([$chunk => 1]);
});
