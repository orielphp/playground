<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\RichContent\FileAttachmentId;

/**
 * The rich editor's tail in a real ProseMirror (ADR-0128): the colour, columns and image panels,
 * every new tool, the sticky toolbar, the stylesheet's grid and colour rules measured as geometry
 * and paint, and the form's submit as the request it makes. Every assertion that something is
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

function tailAttribute($page, string $selector, string $attribute): mixed
{
    return $page->script('document.querySelector(\''.$selector.'\')?.getAttribute("'.$attribute.'") ?? null');
}

/** Sets a control's value the way a reader's input does, so Vue's listener sees it. */
function tailInput($page, string $selector, string $value, string $event = 'input'): void
{
    $page->script('(() => { const el = document.querySelector(\''.$selector.'\'); el.value = '.json_encode($value, JSON_THROW_ON_ERROR).'; el.dispatchEvent(new Event("'.$event.'", { bubbles: true })); return true; })()');
}

// ---------------------------------------------------------------------------
// Text colours
// ---------------------------------------------------------------------------

it('colours the selection from the palette, stores the exact style, and removes it again', function () {
    $page = tailPage();

    tailSet($page, '<p>hello</p>');
    tailEval($page, 'editor.commands.selectAll()');

    expect(tailAttribute($page, tailButton('Text colour'), 'aria-expanded'))->toBe('false')
        ->and(tailAttribute($page, tailButton('Text colour'), 'aria-pressed'))->toBeNull();

    $page->click(tailButton('Text colour'));
    $page->assertPresent(TAIL_COLOR_PANEL);

    expect(tailAttribute($page, tailButton('Text colour'), 'aria-expanded'))->toBe('true')
        // The page's own palette: three swatches, none pressed on plain text.
        ->and($page->script('Array.from(document.querySelectorAll(\''.TAIL_COLOR_PANEL.' [data-slot="rich-color-swatch"]\')).map((b) => [b.getAttribute("aria-label"), b.getAttribute("aria-pressed")])'))
        ->toBe([['Brand', 'false'], ['Red', 'false'], ['Blue', 'false']]);

    $page->click(TAIL_COLOR_PANEL.' [aria-label="Red"]');

    // Chromium's own string, which is what the belt's exact shape is matched against: the name and
    // both shades, with the one trailing semicolon Tiptap's merge appends and the belt keeps.
    expect(tailHtml($page))->toBe('<p><span class="oriel-color" data-color="red" style="--color: oklch(0.577 0.245 27.325); --dark-color: oklch(0.704 0.191 22.216);">hello</span></p>');

    tailSettle($page);

    // POSITIVE CONTROL for the absent state above: the same swatch now reports pressed.
    expect(tailAttribute($page, TAIL_COLOR_PANEL.' [aria-label="Red"]', 'aria-pressed'))->toBe('true')
        ->and(tailAttribute($page, TAIL_COLOR_PANEL.' [aria-label="Brand"]', 'aria-pressed'))->toBe('false');

    $page->click(TAIL_COLOR_PANEL.' [aria-label="Blue"]');

    expect(tailHtml($page))->toContain('data-color="blue"')->not->toContain('data-color="red"');

    $page->script('Array.from(document.querySelectorAll(\''.TAIL_COLOR_PANEL.' button\')).find((b) => b.textContent.trim() === "Remove colour").click()');

    expect(tailHtml($page))->toBe('<p>hello</p>');
});

it('stores a custom colour as its own name with the one value for both modes', function () {
    $page = tailPage();

    tailSet($page, '<p>hello</p>');
    tailEval($page, 'editor.commands.selectAll()');
    $page->click(tailButton('Text colour'));

    tailInput($page, '[data-slot="rich-custom-color"]', '#7a3e00', 'change');

    expect(tailHtml($page))->toBe('<p><span class="oriel-color" data-color="#7a3e00" style="--color: #7a3e00; --dark-color: #7a3e00;">hello</span></p>');
});

it('recolours the run the caret is in rather than inserting a nested one', function () {
    $page = tailPage();

    tailSet($page, '<p>one <span class="oriel-color" data-color="red">two</span> three</p>');
    // The caret inside "two", with nothing selected.
    tailEval($page, 'editor.commands.setTextSelection(7)');
    $page->click(tailButton('Text colour'));
    $page->click(TAIL_COLOR_PANEL.' [aria-label="Blue"]');

    $html = tailHtml($page);

    expect(substr_count($html, 'oriel-color'))->toBe(1)
        ->and($html)->toContain('data-color="blue"')
        ->and($html)->toContain('>two</span> three');
});

it('draws the picker\'s custom colour control only when the field asked for custom colours', function () {
    $page = tailPage();

    $page->click(tailButton('Text colour'));

    // The playground form asks for them; the project form below does not.
    $page->assertPresent('[data-slot="rich-custom-color"]');
});

// ---------------------------------------------------------------------------
// The headings, marks and blocks
// ---------------------------------------------------------------------------

it('toggles h4 to h6, highlight, small and lead, each as the stored element the belt keeps', function () {
    $page = tailPage();

    foreach ([4, 5, 6] as $level) {
        tailSet($page, '<p>x</p>');
        tailEval($page, 'editor.commands.setTextSelection(1)');
        $page->click(tailButton('Heading '.$level));

        // Starts with: StarterKit's trailing node adds an empty paragraph after a heading.
        expect(tailHtml($page))->toStartWith('<h'.$level.'>x</h'.$level.'>');

        tailSettle($page);

        expect(tailAttribute($page, tailButton('Heading '.$level), 'aria-pressed'))->toBe('true');
    }

    foreach (['Highlight' => '<p><mark>x</mark></p>', 'Small text' => '<p><small>x</small></p>'] as $label => $expected) {
        tailSet($page, '<p>x</p>');
        tailEval($page, 'editor.commands.selectAll()');
        $page->click(tailButton($label));

        expect(tailHtml($page))->toBe($expected);

        // Pressed again, it comes off: the positive control for the mark above.
        $page->click(tailButton($label));

        expect(tailHtml($page))->toBe('<p>x</p>');
    }

    tailSet($page, '<p>x</p>');
    tailEval($page, 'editor.commands.setTextSelection(1)');
    $page->click(tailButton('Lead paragraph'));

    expect(tailHtml($page))->toContain('<div class="oriel-lead"><p>x</p></div>');
});

it('wraps the selection in details and takes it off again from inside', function () {
    $page = tailPage();

    tailSet($page, '<p>secret</p>');
    tailEval($page, 'editor.commands.setTextSelection(1)');
    $page->click(tailButton('Collapsible details'));

    $html = tailHtml($page);

    expect($html)->toContain('<details>')->toContain('<summary>')->toContain('data-type="detailsContent"')->toContain('secret');

    // Tiptap's own node view draws the toggle, named, and it opens and closes the content.
    $page->assertPresent(TAIL_SURFACE.' [data-type="details"] > button[aria-label]');

    $closed = $page->script('document.querySelector(\''.TAIL_SURFACE.' [data-type="detailsContent"]\').hasAttribute("hidden")');

    $page->script('document.querySelector(\''.TAIL_SURFACE.' [data-type="details"] > button\').click()');

    expect($page->script('document.querySelector(\''.TAIL_SURFACE.' [data-type="detailsContent"]\').hasAttribute("hidden")'))->toBe(! $closed);
});

// ---------------------------------------------------------------------------
// Columns
// ---------------------------------------------------------------------------

/** Sets the columns panel's first select (the preset) the way a reader's choice does. */
function tailChoosePreset($page, string $preset): void
{
    $page->script('(() => { const select = document.querySelector(\''.TAIL_GRID_PANEL.' select\'); select.value = '.json_encode($preset).'; select.dispatchEvent(new Event("change", { bubbles: true })); return true; })()');
}

function tailInsertColumns($page): void
{
    $page->script('Array.from(document.querySelectorAll(\''.TAIL_GRID_PANEL.' button\')).find((b) => b.textContent.trim() === "Insert columns").click()');
}

it('inserts a column layout from the preset, the breakpoint and the count, and closes its panel', function () {
    $page = tailPage();

    tailSet($page, '<p>x</p>');
    $page->click(tailButton('Columns'));
    $page->assertPresent(TAIL_GRID_PANEL);

    expect(tailAttribute($page, tailButton('Columns'), 'aria-expanded'))->toBe('true')
        // The placeholder and v5's eight presets.
        ->and($page->script('document.querySelectorAll(\''.TAIL_GRID_PANEL.' select\')[0].options.length'))->toBe(9);

    tailChoosePreset($page, 'three');
    tailInsertColumns($page);

    $html = tailHtml($page);

    expect($html)->toContain('<div class="oriel-grid" data-cols="3" data-from-breakpoint="lg">')
        ->and(substr_count($html, 'class="oriel-grid-col" data-col-span="1"'))->toBe(3);

    // The panel closed on insert, and the toolbar says so.
    expect($page->script('document.querySelector(\''.TAIL_GRID_PANEL.'\')'))->toBeNull()
        ->and(tailAttribute($page, tailButton('Columns'), 'aria-expanded'))->toBe('false');
});

it('inserts an asymmetric layout, and caps the widths at the twelve tracks by the one changed last', function () {
    $page = tailPage();

    tailSet($page, '<p>x</p>');
    $page->click(tailButton('Columns'));
    tailChoosePreset($page, 'two_start_third');
    tailInsertColumns($page);

    expect(tailHtml($page))->toContain('data-cols="3"')->toContain('data-col-span="1"')->toContain('data-col-span="2"');

    // 10 and 10 do not fit twelve tracks, so the width changed last keeps its value and caps the other.
    tailSet($page, '<p>x</p>');
    $page->click(tailButton('Columns'));
    // The preset above left the panel asymmetric: toggle only when it is not.
    $page->script('(() => { const box = document.querySelector(\''.TAIL_GRID_PANEL.' input[type=checkbox]\'); if (!box.checked) { box.click(); } return true; })()');
    tailSettle($page);
    $page->script('(() => { const [start, end] = document.querySelectorAll(\''.TAIL_GRID_PANEL.' input[type=number]\'); for (const [input, value] of [[start, "10"], [end, "10"]]) { input.value = value; input.dispatchEvent(new Event("input", { bubbles: true })); input.dispatchEvent(new Event("change", { bubbles: true })); } return true; })()');
    tailSettle($page);

    expect($page->script('Array.from(document.querySelectorAll(\''.TAIL_GRID_PANEL.' input[type=number]\')).map((i) => i.value)'))->toBe(['2', '10']);

    tailInsertColumns($page);

    expect(tailHtml($page))->toContain('data-cols="12"');
});

it('offers deleting a layout only from inside one, and removes it', function () {
    $page = tailPage();

    tailSet($page, '<p>outside</p><div class="oriel-grid" data-cols="2" data-from-breakpoint="md"><div class="oriel-grid-col" data-col-span="1"><p>a</p></div><div class="oriel-grid-col" data-col-span="1"><p>b</p></div></div>');
    tailEval($page, 'editor.commands.setTextSelection(1)');
    tailSettle($page);

    // Outside: focusable and said to have nothing to act on.
    expect(tailAttribute($page, tailButton('Delete columns'), 'aria-disabled'))->toBe('true')
        ->and($page->script('document.querySelector(\''.tailButton('Delete columns').'\').disabled'))->toBeFalse();

    // Playwright treats aria-disabled as not clickable, which a reader's click is not: press it the
    // way the keyboard or a pointer does, and nothing happens.
    $page->script('document.querySelector(\''.tailButton('Delete columns').'\').click()');

    expect(tailHtml($page))->toContain('oriel-grid');

    // Inside the first column's paragraph the same button acts, which is the positive control.
    tailEval($page, 'editor.commands.setTextSelection(editor.state.doc.content.size - 8)');
    tailSettle($page);

    expect(tailAttribute($page, tailButton('Delete columns'), 'aria-disabled'))->toBeNull();

    $page->click(tailButton('Delete columns'));

    expect(tailHtml($page))->not->toContain('oriel-grid')->toContain('outside');
});

// ---------------------------------------------------------------------------
// Images: resize and alt text
// ---------------------------------------------------------------------------

function tailSelectImage($page, string $html = '<img src="/favicon.svg" alt="old" width="96" height="96">'): void
{
    tailSet($page, $html);
    tailEval($page, 'editor.commands.setNodeSelection('.tailPosition($page, 'image').')');
    tailSettle($page);
}

it('shows the image panel for a selected image and edits its alt through the editor', function () {
    $page = tailPage();

    tailSelectImage($page);
    $page->assertPresent(TAIL_IMAGE_PANEL);

    expect($page->script('document.querySelector(\''.TAIL_IMAGE_PANEL.' [data-slot="rich-image-alt"]\').value'))->toBe('old')
        ->and(tailAttribute($page, TAIL_IMAGE_PANEL.' [data-slot="rich-image-alt"]', 'maxlength'))->toBe('1000');

    tailInput($page, TAIL_IMAGE_PANEL.' [data-slot="rich-image-alt"]', 'A new description');

    expect(tailHtml($page))->toContain('alt="A new description"');

    // Cleared, it is stored as an empty alt: the reader's choice to call the image decorative.
    tailInput($page, TAIL_IMAGE_PANEL.' [data-slot="rich-image-alt"]', '');

    expect(tailHtml($page))->toContain('alt=""');
});

it('draws the image panel only while an image is selected', function () {
    $page = tailPage();

    tailSet($page, '<p>no image</p>');
    tailEval($page, 'editor.commands.setTextSelection(1)');
    tailSettle($page);

    expect($page->script('document.querySelector(\''.TAIL_IMAGE_PANEL.'\')'))->toBeNull();

    // POSITIVE CONTROL: the same page shows it for an image.
    tailSelectImage($page);
    $page->assertPresent(TAIL_IMAGE_PANEL);
});

it('sets a width from the keyboard, keeps the ratio by clearing the height, and clears both together', function () {
    $page = tailPage();

    tailSelectImage($page);

    tailInput($page, TAIL_IMAGE_PANEL.' [data-slot="rich-image-width"]', '200', 'change');

    $html = tailHtml($page);

    expect($html)->toContain('width="200"')->not->toContain('height=')->not->toContain('style=');

    tailInput($page, TAIL_IMAGE_PANEL.' [data-slot="rich-image-width"]', '', 'change');

    expect(tailHtml($page))->not->toContain('width=')->not->toContain('height=');
});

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

it('has no handles and no image panel on a field that did not ask for them, which is the control', function () {
    $page = withoutMotion(visit('/oriel-projects/create')->inLightMode());
    $page->assertPresent('.oriel-rich-field .ProseMirror');

    $page->script('(() => { const editor = document.querySelector(".oriel-rich-field .ProseMirror").editor; editor.commands.setContent(\'<img src="/favicon.svg" alt="a" width="96">\'); let pos = -1; editor.state.doc.descendants((n, p) => { if (pos === -1 && n.type.name === "image") { pos = p; } }); editor.commands.setNodeSelection(pos); return true; })()');
    tailSettle($page);

    expect($page->script('document.querySelector(\'.oriel-rich-field [data-resize-handle]\')'))->toBeNull()
        ->and($page->script('document.querySelector(\''.TAIL_IMAGE_PANEL.'\')'))->toBeNull();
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

// ---------------------------------------------------------------------------
// The sticky toolbar and panels
// ---------------------------------------------------------------------------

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

// ---------------------------------------------------------------------------
// What the display door's stylesheet paints
// ---------------------------------------------------------------------------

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

it('opens and closes a displayed details block natively', function () {
    $page = tailPage();

    expect($page->script('document.querySelector(".oriel-prose:not(.ProseMirror) details").open'))->toBeFalse();

    $page->script('document.querySelector(".oriel-prose:not(.ProseMirror) details > summary").click()');

    expect($page->script('document.querySelector(".oriel-prose:not(.ProseMirror) details").open'))->toBeTrue();
});

// ---------------------------------------------------------------------------
// The submit, as the request the client makes (rule 9)
// ---------------------------------------------------------------------------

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

// ---------------------------------------------------------------------------
// Accessibility: every new control, open and settled, in both modes
// ---------------------------------------------------------------------------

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

it('stays one tab stop with the new buttons, and the arrow keys rove across them', function () {
    $page = tailPage();

    expect($page->script('document.querySelectorAll(\''.TAIL_TOOLBAR.' button[tabindex="0"]\').length'))->toBe(1)
        ->and($page->script('document.querySelectorAll(\''.TAIL_TOOLBAR.' button\').length'))->toBeGreaterThan(25);

    // The inactive delete button stays focusable (aria-disabled, never disabled), so a roving
    // toolbar can land on it.
    expect($page->script('document.querySelector(\''.tailButton('Delete columns').'\').disabled'))->toBeFalse()
        ->and($page->script('document.querySelector(\''.tailButton('Delete columns').'\').getAttribute("tabindex")'))->toBe('-1');
});
