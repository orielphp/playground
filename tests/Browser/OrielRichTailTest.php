<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\RichContent\FileAttachmentId;

/**
 * The rich editor's tail in a real ProseMirror: the colour, columns and image panels, every new
 * tool, the sticky toolbar, the stylesheet's grid and colour rules measured as geometry and
 * paint, and the form's submit as the request it makes. Every assertion that something is
 * absent sits beside one that it appears under the conditions that should produce it.
 */
const TAIL_SURFACE = '.oriel-rich-editor .ProseMirror';

const TAIL_TOOLBAR = '.oriel-rich-field [role="toolbar"][aria-label="Formatting"]';

const TAIL_COLOR_PANEL = '[data-slot="rich-text-color"]';

const TAIL_GRID_PANEL = '[data-slot="rich-grid"]';

const TAIL_IMAGE_PANEL = '[data-slot="rich-image"]';

/** The displayed content, never the editing surface, which carries the same `oriel-prose` class. */
const TAIL_DISPLAY = '.oriel-prose:not(.ProseMirror)';

function tailButton(string $label): string
{
    return TAIL_TOOLBAR.' button[aria-label="'.$label.'"]';
}

function tailPage(string $mode = 'inLightMode')
{
    $page = withoutMotion(visit('/oriel-rich-tail')->{$mode}());
    $page->assertPresent(TAIL_SURFACE);

    return $page;
}

/** The editor instance Tiptap hangs on its own surface element. */
function tailEval($page, string $expression): mixed
{
    return $page->script('(() => { const editor = document.querySelector(\''.TAIL_SURFACE.'\').editor; return '.$expression.'; })()');
}

function tailHtml($page): string
{
    return (string) tailEval($page, 'editor.getHTML()');
}

function tailSet($page, string $html): void
{
    tailEval($page, 'editor.commands.setContent('.json_encode($html, JSON_THROW_ON_ERROR).')');
}

/** Two animation frames, so a transaction's reactive read has painted before an assertion. */
function tailSettle($page): void
{
    $page->script('new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(() => done(true))))');
}

/** The first node of a type, as the document position a command can select. */
function tailPosition($page, string $type): int
{
    return (int) tailEval($page, '(() => { let found = -1; editor.state.doc.descendants((node, pos) => { if (found === -1 && node.type.name === "'.$type.'") { found = pos; } }); return found; })()');
}

/** Sets a control's value the way a reader's input does, so Vue's listener sees it. */
function tailInput($page, string $selector, string $value, string $event = 'input'): void
{
    $page->script('(() => { const el = document.querySelector(\''.$selector.'\'); el.value = '.json_encode($value, JSON_THROW_ON_ERROR).'; el.dispatchEvent(new Event("'.$event.'", { bubbles: true })); return true; })()');
}

function tailSelectImage($page, string $html = '<img src="/favicon.svg" alt="old" width="96" height="96">'): void
{
    tailSet($page, $html);
    tailEval($page, 'editor.commands.setNodeSelection('.tailPosition($page, 'image').')');
    tailSettle($page);
}

it('resizes by dragging a handle, writing rounded attributes and never a style', function () {
    $page = tailPage();

    tailSelectImage($page);
    $page->assertPresent(TAIL_SURFACE.' [data-resize-handle="bottom-right"]');

    $page->script(<<<'JS'
        (() => {
            const handle = document.querySelector('.oriel-rich-editor .ProseMirror [data-resize-handle="bottom-right"]');
            const box = handle.getBoundingClientRect();
            const x = box.left + box.width / 2;
            const y = box.top + box.height / 2;
            handle.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX: x, clientY: y }));
            document.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, clientX: x + 53.4, clientY: y + 53.4 }));
            document.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, clientX: x + 53.4, clientY: y + 53.4 }));
            return true;
        })()
    JS);
    tailSettle($page);

    $html = tailHtml($page);

    expect($html)->toMatch('/<img[^>]* width="\d+"[^>]* height="\d+"/')
        ->and($html)->not->toContain('style=')
        ->and($html)->not->toMatch('/width="\d+\.\d+"/');

    preg_match('/width="(\d+)"/', $html, $width);

    expect((int) $width[1])->not->toBe(96);
});

it('keeps a private attachment\'s signed id through a resize and re-signs it where it is displayed', function () {
    Storage::disk('local')->put('rich-attachments/tail-test.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

    try {
        $id = FileAttachmentId::encode('local', 'rich-attachments/tail-test.png', 'private');
        $page = tailPage();

        tailSelectImage($page, '<img src="https://expired.test/a.png" data-id="'.$id.'" alt="private" width="64" height="64">');
        tailInput($page, TAIL_IMAGE_PANEL.' [data-slot="rich-image-width"]', '120', 'change');

        $html = tailHtml($page);

        // The resize touched the width and nothing else: the id travelled with the image.
        expect($html)->toContain('data-id="'.$id.'"')->toContain('width="120"');

        // Saved, then displayed: the door re-signs the id, and its belt then drops the id itself.
        $page->script('document.querySelector(\'form button[type="submit"]\').click()');
        $page->assertPresent(TAIL_DISPLAY.' img[alt="private"]');

        $image = TAIL_DISPLAY.' img[alt="private"]';

        // The signed url has to load before naturalWidth says anything.
        eventually(fn () => expect($page->script('document.querySelector(\''.$image.'\').getAttribute("src")'))->toContain('signature=')
            ->and($page->script('document.querySelector(\''.$image.'\').hasAttribute("data-id")'))->toBeFalse()
            ->and($page->script('document.querySelector(\''.$image.'\').naturalWidth'))->toBeGreaterThan(0)
            ->and($page->script('document.querySelector(\''.$image.'\').getAttribute("width")'))->toBe('120'));
    } finally {
        Storage::disk('local')->delete('rich-attachments/tail-test.png');
    }
});

function tailTall($page, string $selector): void
{
    $page->script('(() => { const editor = document.querySelector(\''.$selector.'\').editor; editor.commands.setContent(Array.from({ length: 80 }, (_, i) => "<p>Line " + i + "</p>").join("")); return true; })()');
}

function tailTop($page, string $selector): float
{
    return (float) $page->script('document.querySelector(\''.$selector.'\').getBoundingClientRect().top');
}

it('holds the toolbar under the offset while the document scrolls, and the open panel beneath it', function () {
    $page = resizeAndSettle(tailPage(), 1280, 700);

    tailTall($page, TAIL_SURFACE);
    $page->click(tailButton('Text colour'));
    tailSettle($page);

    $page->script('(() => { const field = document.querySelector(".oriel-rich-field"); window.scrollTo(0, field.getBoundingClientRect().top + window.scrollY + 600); return true; })()');
    tailSettle($page);

    // 1rem is 16px: the offset the server named, held under, and the dock directly beneath it.
    eventually(function () use ($page): void {
        $toolbar = tailTop($page, '[data-slot="rich-toolbar-wrap"]');
        $toolbarHeight = (float) $page->script('document.querySelector(\'[data-slot="rich-toolbar-wrap"]\').getBoundingClientRect().height');
        $panel = tailTop($page, '[data-slot="rich-panels"]');

        expect($toolbar)->toBe(16.0)
            ->and(abs($panel - ($toolbar + $toolbarHeight)))->toBeLessThan(1.5);
    });
});

it('lets the toolbar of a field that did not ask for sticky scroll away, which is the control', function () {
    $page = resizeAndSettle(withoutMotion(visit('/oriel-projects/create')->inLightMode()), 1280, 700);
    $page->assertPresent('.oriel-rich-field .ProseMirror');

    tailTall($page, '.oriel-rich-field .ProseMirror');
    $page->script('(() => { const field = document.querySelector(".oriel-rich-field"); window.scrollTo(0, field.getBoundingClientRect().top + window.scrollY + 600); return true; })()');
    tailSettle($page);

    eventually(fn () => expect(tailTop($page, '.oriel-rich-field [role="toolbar"]'))->toBeLessThan(0.0));
});

it('paints a stored colour in each mode from the two custom properties', function () {
    $light = tailPage();

    expect($light->script('getComputedStyle(document.querySelector(".oriel-prose:not(.ProseMirror) span.oriel-color[data-color=brand]")).color'))->toBe('rgb(11, 92, 173)');

    $dark = tailPage('inDarkMode');

    expect($dark->script('getComputedStyle(document.querySelector(".oriel-prose:not(.ProseMirror) span.oriel-color[data-color=brand]")).color'))->toBe('rgb(122, 184, 255)');
});

it('sizes the lead and the headings, and paints highlight and small', function () {
    $page = tailPage();

    expect($page->script('getComputedStyle(document.querySelector(".oriel-prose:not(.ProseMirror) .oriel-lead")).fontSize'))->toBe('18px')
        ->and($page->script('getComputedStyle(document.querySelector(".oriel-prose:not(.ProseMirror) h4")).fontSize'))->toBe('16px')
        ->and($page->script('getComputedStyle(document.querySelector(".oriel-prose:not(.ProseMirror) h6")).fontSize'))->toBe('14px')
        ->and($page->script('getComputedStyle(document.querySelector(".oriel-prose:not(.ProseMirror) mark")).backgroundColor'))->not->toBe('rgba(0, 0, 0, 0)')
        ->and($page->script('parseFloat(getComputedStyle(document.querySelector(".oriel-prose:not(.ProseMirror) small")).fontSize) < parseFloat(getComputedStyle(document.querySelector(".oriel-prose:not(.ProseMirror) p")).fontSize)'))->toBeTrue();
});

it('lays the displayed grid out in columns from its breakpoint and stacks it below', function () {
    $page = resizeAndSettle(tailPage(), 1280, 900);

    $tracks = fn (): int => count(array_filter(explode(' ', (string) $page->script('getComputedStyle(document.querySelector(".oriel-prose:not(.ProseMirror) .oriel-grid")).gridTemplateColumns'))));

    // md is 768px: three tracks at 1280, one at 600, which is the comparison that proves the rule.
    expect($tracks())->toBe(3);

    // The second column spans two tracks, so it is twice the first plus the gap between them.
    $widths = $page->script('Array.from(document.querySelectorAll(".oriel-prose:not(.ProseMirror) .oriel-grid > .oriel-grid-col")).map((c) => c.getBoundingClientRect().width)');

    expect(round($widths[1] / $widths[0], 1))->toBeGreaterThan(1.9)->toBeLessThan(2.3);

    resizeAndSettle($page, 600);

    expect($tracks())->toBe(1);

    $stacked = $page->script('Array.from(document.querySelectorAll(".oriel-prose:not(.ProseMirror) .oriel-grid > .oriel-grid-col")).map((c) => c.getBoundingClientRect().width)');

    expect(abs($stacked[0] - $stacked[1]))->toBeLessThan(1.0);
});

it('applies every breakpoint at its own width, and `default` at every width', function () {
    $page = resizeAndSettle(tailPage(), 1280, 900);

    $page->script(<<<'JS'
        (() => {
            const host = document.querySelector('.oriel-prose:not(.ProseMirror)');
            for (const breakpoint of ['default', 'sm', 'md', 'lg', 'xl', '2xl']) {
                const grid = document.createElement('div');
                grid.className = 'oriel-grid';
                grid.dataset.probe = breakpoint;
                grid.setAttribute('data-cols', '4');
                grid.setAttribute('data-from-breakpoint', breakpoint);
                for (let i = 0; i < 4; i++) {
                    const column = document.createElement('div');
                    column.className = 'oriel-grid-col';
                    column.setAttribute('data-col-span', '1');
                    column.textContent = 'c';
                    grid.appendChild(column);
                }
                host.appendChild(grid);
            }
            return true;
        })()
    JS);

    $tracksAt = function (int $width) use ($page): array {
        resizeAndSettle($page, $width);

        return $page->script('Object.fromEntries(Array.from(document.querySelectorAll("[data-probe]")).map((g) => [g.dataset.probe, getComputedStyle(g).gridTemplateColumns.split(" ").filter(Boolean).length]))');
    };

    // One pixel under and one over each of Tailwind's widths, in rem at a 16px root.
    expect($tracksAt(639))->toBe(['default' => 4, 'sm' => 1, 'md' => 1, 'lg' => 1, 'xl' => 1, '2xl' => 1])
        ->and($tracksAt(641))->toBe(['default' => 4, 'sm' => 4, 'md' => 1, 'lg' => 1, 'xl' => 1, '2xl' => 1])
        ->and($tracksAt(769))->toBe(['default' => 4, 'sm' => 4, 'md' => 4, 'lg' => 1, 'xl' => 1, '2xl' => 1])
        ->and($tracksAt(1025))->toBe(['default' => 4, 'sm' => 4, 'md' => 4, 'lg' => 4, 'xl' => 1, '2xl' => 1])
        ->and($tracksAt(1281))->toBe(['default' => 4, 'sm' => 4, 'md' => 4, 'lg' => 4, 'xl' => 4, '2xl' => 1])
        ->and($tracksAt(1537))->toBe(['default' => 4, 'sm' => 4, 'md' => 4, 'lg' => 4, 'xl' => 4, '2xl' => 4]);
});

it('submits exactly the HTML the editor holds, through the CSRF-bearing request the framework makes', function () {
    $page = tailPage();

    // A recorder under both transports Inertia may use, installed before the click.
    $page->script(<<<'JS'
        (() => {
            window.__sent = [];
            const send = XMLHttpRequest.prototype.send;
            const setRequestHeader = XMLHttpRequest.prototype.setRequestHeader;
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                (this.__headers ??= {})[name.toLowerCase()] = value;
                return setRequestHeader.call(this, name, value);
            };
            XMLHttpRequest.prototype.send = function (body) {
                window.__sent.push({ headers: this.__headers ?? {}, body: typeof body === 'string' ? body : '' });
                return send.call(this, body);
            };
            const realFetch = window.fetch;
            window.fetch = function (input, init) {
                const headers = {};
                new Headers(init?.headers ?? {}).forEach((value, name) => { headers[name.toLowerCase()] = value; });
                window.__sent.push({ headers, body: typeof init?.body === 'string' ? init.body : '' });
                return realFetch.call(this, input, init);
            };
            return true;
        })()
    JS);

    tailSet($page, '<p>sent <span class="oriel-color" data-color="red">red</span></p>');
    $held = tailHtml($page);

    $page->script('document.querySelector(\'form button[type="submit"]\').click()');

    $sent = eventually(function () use ($page): array {
        $sent = (array) $page->script('window.__sent.filter((r) => r.body.includes("oriel-color"))');

        expect($sent)->toHaveCount(1);

        return $sent;
    });

    $body = json_decode((string) $sent[0]['body'], true, flags: JSON_THROW_ON_ERROR);

    expect($body['body'])->toBe($held)
        ->and($sent[0]['headers'])->toHaveKey('x-xsrf-token')
        ->and($sent[0]['headers']['x-xsrf-token'])->not->toBe('');
});

it('is axe-clean with each panel open, in light and in dark', function () {
    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = tailPage($mode);

        $page->assertNoAccessibilityIssues();

        tailSet($page, '<p>hello</p>');
        tailEval($page, 'editor.commands.selectAll()');
        $page->click(tailButton('Text colour'));
        $page->assertPresent(TAIL_COLOR_PANEL)->assertNoAccessibilityIssues();

        $page->click(tailButton('Columns'));
        $page->assertPresent(TAIL_GRID_PANEL)->assertNoAccessibilityIssues();

        tailSelectImage($page);
        $page->assertPresent(TAIL_IMAGE_PANEL)->assertNoAccessibilityIssues();

        // The content the tools write, as the editing surface draws it: a colour in each mode, a
        // layout, details with Tiptap's toggle, a lead and the marks.
        tailSet($page, '<div class="oriel-lead"><p>Lead <span class="oriel-color" data-color="brand">brand</span> <mark>marked</mark> <small>small</small></p></div>'
            .'<div class="oriel-grid" data-cols="2" data-from-breakpoint="md"><div class="oriel-grid-col" data-col-span="1"><p>a</p></div><div class="oriel-grid-col" data-col-span="1"><p>b</p></div></div>'
            .'<details><summary>More</summary><div data-type="detailsContent"><p>inside</p></div></details><h4>Four</h4>');
        $page->assertPresent(TAIL_SURFACE.' [data-type="details"]')->assertNoAccessibilityIssues();

        // The mode is read, not assumed: a dark capture that is really light would pass the scan.
        $background = $page->script('getComputedStyle(document.body).backgroundColor');

        expect($mode === 'inDarkMode' ? $background !== 'rgb(255, 255, 255)' : $background === 'rgb(255, 255, 255)')->toBeTrue($mode.' painted '.$background);
    }
});
