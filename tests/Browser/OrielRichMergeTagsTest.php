<?php

declare(strict_types=1);

use App\Models\Project;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\RichContent\FileAttachmentId;

/**
 * Merge tags in a real ProseMirror (the panel, the `{{` list and the drop) and private attachments
 * served through the local disk's signed route.
 */
const MERGE_SURFACE = '.oriel-rich-editor .ProseMirror';

const MERGE_TOGGLE = '.oriel-rich-field [role="toolbar"] button[aria-label="Merge tags"]';

const MERGE_PANEL = '[data-slot="rich-merge-tags"]';

function mergeProject(string $body = '<p>Hello</p>'): Project
{
    return Project::factory()->create(['name' => 'Apollo', 'status' => 'active', 'body' => $body]);
}

function editMerge(Project $project)
{
    $page = visit("/oriel-projects/{$project->getKey()}/edit");
    $page->assertPresent(MERGE_SURFACE);

    return $page;
}

/**
 * The caret at the end of the document, placed through Tiptap's own command: a click and End race
 * ProseMirror's read of the selection, and Chrome cannot put a caret after a trailing non-editable
 * tag at all. Tiptap's focus() lands a frame later.
 */
function caretAtEnd($page): void
{
    $page->script('(() => { document.querySelector(\''.MERGE_SURFACE.'\').editor.commands.focus("end"); return true; })()');
    $page->script('new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(() => done(true))))');
}

/** The list's state and the ARIA the textbox carries for it. */
function suggestionState($page): array
{
    return $page->script(<<<'JS'
        (() => {
            const surface = document.querySelector('.oriel-rich-editor .ProseMirror');
            const controls = surface.getAttribute('aria-controls');
            const popup = controls ? document.getElementById(controls) : null;
            return {
                open: popup !== null,
                options: popup ? Array.from(popup.querySelectorAll('[role="option"]')).map((o) => o.textContent.trim()) : [],
                listbox: popup ? popup.querySelector('[role="listbox"]') !== null : false,
                message: popup ? popup.textContent.trim() : '',
                autocomplete: surface.getAttribute('aria-autocomplete'),
                active: surface.getAttribute('aria-activedescendant'),
                activeExists: surface.getAttribute('aria-activedescendant') ? document.getElementById(surface.getAttribute('aria-activedescendant')) !== null : false,
                live: document.querySelector('.oriel-rich-field [aria-live="polite"]')?.textContent.trim() ?? null,
            };
        })()
    JS);
}

function chips($page): array
{
    return $page->script('Array.from(document.querySelectorAll(\'.oriel-rich-editor .ProseMirror span[data-type="mergeTag"]\')).map((c) => [c.getAttribute("data-id"), c.textContent])');
}

// ---------------------------------------------------------------------------
// The panel
// ---------------------------------------------------------------------------

it('opens the panel from the toolbar and inserts a tag at the caret, storing the span without its label', function () {
    $project = mergeProject();
    $page = editMerge($project);

    expect($page->script('document.querySelector(\''.MERGE_TOGGLE.'\').getAttribute("aria-expanded")'))->toBe('false');

    $page->click(MERGE_TOGGLE);

    expect($page->script('document.querySelector(\''.MERGE_TOGGLE.'\').getAttribute("aria-expanded")'))->toBe('true')
        ->and($page->script('Array.from(document.querySelectorAll(\''.MERGE_PANEL.' li button\')).map((b) => b.textContent.trim())'))
        ->toBe(['Project name', 'Owner', 'Status']);

    caretAtEnd($page);
    $page->keys(MERGE_SURFACE, ' ')->click(MERGE_PANEL.' li:nth-child(1) button');

    expect(chips($page))->toBe([['name', '{{ Project name }}']]);

    $page->click('button[type="submit"]');
    $page->assertPathIs('/oriel-projects');

    // What the browser sent, read where it landed verbatim: the id, never the label.
    $body = $project->fresh()->body;

    expect($body)->toContain('<span data-type="mergeTag" data-id="name"></span>')
        ->and($body)->not->toContain('Project name');

    // And the view page resolves it against the record.
    visit("/oriel-projects/{$project->getKey()}")->assertSee('Hello Apollo');
});

it('docks the panel between the toolbar and the editing surface, at the surface width', function () {
    $page = editMerge(mergeProject());
    $page->click(MERGE_TOGGLE);

    $box = $page->script(<<<'JS'
        (() => {
            const rect = (s) => document.querySelector(s).getBoundingClientRect();
            const bar = rect('.oriel-rich-field [role="toolbar"]');
            const panel = rect('[data-slot="rich-merge-tags"]');
            const surface = rect('.oriel-rich-editor');
            return { barBottom: bar.bottom, panelTop: panel.top, panelBottom: panel.bottom, surfaceTop: surface.top, panelWidth: panel.width, surfaceWidth: surface.width };
        })()
    JS);

    expect(abs($box['panelTop'] - $box['barBottom']))->toBeLessThan(1.5)
        ->and(abs($box['surfaceTop'] - $box['panelBottom']))->toBeLessThan(1.5)
        ->and(abs($box['panelWidth'] - $box['surfaceWidth']))->toBeLessThan(1.5);
});

it('closes the panel from its own button and hands focus back to the editor', function () {
    $page = editMerge(mergeProject());
    $page->click(MERGE_TOGGLE)->click(MERGE_PANEL.' button[aria-label="Close panel"]');

    // Tiptap's focus() lands a frame later.
    expect($page->script('document.querySelector(\''.MERGE_PANEL.'\')'))->toBeNull()
        ->and($page->script('new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(() => done(document.activeElement.classList.contains("ProseMirror")))))'))->toBeTrue();
});

it('inserts a tag dropped from the panel, and refuses a drop naming an undeclared tag', function () {
    $page = editMerge(mergeProject());

    $drop = fn (string $id): mixed => $page->script(<<<JS
        (() => {
            const target = document.querySelector('.oriel-rich-editor .ProseMirror p');
            const rect = target.getBoundingClientRect();
            const data = new DataTransfer();
            data.setData('application/x-oriel-merge-tag', '{$id}');
            target.dispatchEvent(new DragEvent('drop', { dataTransfer: data, clientX: rect.right - 2, clientY: rect.top + rect.height / 2, bubbles: true, cancelable: true }));
            return true;
        })()
    JS);

    $drop('undeclared');
    expect(chips($page))->toBe([]);

    $drop('status');
    expect(chips($page))->toBe([['status', '{{ Status }}']]);
});

// ---------------------------------------------------------------------------
// The {{ list
// ---------------------------------------------------------------------------

it('opens the {{ list after a space, as v5 does, filters it, and inserts from the keyboard, announcing through the textbox', function () {
    $page = editMerge(mergeProject());
    caretAtEnd($page);

    $page->keys(MERGE_SURFACE, [' ', '{', '{']);

    $open = suggestionState($page);

    expect($open['options'])->toBe(['Project name', 'Owner', 'Status'])
        ->and($open['autocomplete'])->toBe('list')
        ->and($open['activeExists'])->toBeTrue()
        ->and($open['live'])->toBe('Project name, 1 / 3');

    $page->keys(MERGE_SURFACE, ['o', 'w', 'n']);
    expect(suggestionState($page)['options'])->toBe(['Owner']);

    $page->keys(MERGE_SURFACE, 'Enter');

    $closed = suggestionState($page);

    expect(chips($page))->toBe([['owner', '{{ Owner }}']])
        // At the caret, after the existing text.
        ->and($page->script('document.querySelector(\''.MERGE_SURFACE.' p\').textContent'))->toStartWith('Hello {{ Owner }}')
        ->and($closed['open'])->toBeFalse()
        ->and($closed['autocomplete'])->toBeNull()
        ->and($closed['active'])->toBeNull()
        // The trigger and the query were replaced, not left beside the tag.
        ->and($page->script('document.querySelector(\''.MERGE_SURFACE.' p\').textContent'))->not->toContain('{{own');
});

it('moves the highlight with the arrows and names it in the live region', function () {
    $page = editMerge(mergeProject());
    caretAtEnd($page);
    $page->keys(MERGE_SURFACE, [' ', '{', '{'])->keys(MERGE_SURFACE, 'ArrowDown');

    $state = suggestionState($page);

    expect($state['live'])->toBe('Owner, 2 / 3')
        ->and($page->script('document.getElementById(document.querySelector(\''.MERGE_SURFACE.'\').getAttribute("aria-activedescendant")).textContent.trim()'))->toBe('Owner');
});

it('shows a message rather than an empty listbox, and Escape closes the list', function () {
    $page = editMerge(mergeProject());
    caretAtEnd($page);
    $page->keys(MERGE_SURFACE, [' ', '{', '{', 'z', 'z', 'z']);

    $empty = suggestionState($page);

    expect($empty['open'])->toBeTrue()
        ->and($empty['listbox'])->toBeFalse()
        ->and($empty['message'])->toBe('No merge tag results.')
        ->and($empty['active'])->toBeNull();

    $page->keys(MERGE_SURFACE, 'Escape');

    expect(suggestionState($page)['open'])->toBeFalse();
});

it('turns a backspaced tag back into {{, reopening the list', function () {
    $page = editMerge(mergeProject('<p>Hi <span data-type="mergeTag" data-id="name"></span></p>'));
    caretAtEnd($page);
    $page->keys(MERGE_SURFACE, 'Backspace');

    expect(chips($page))->toBe([])
        ->and(suggestionState($page)['options'])->toBe(['Project name', 'Owner', 'Status']);
});

it('is axe-clean with the panel open and with the list open, in both modes', function () {
    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = visit('/oriel-projects/'.mergeProject('<p>Hi <span data-type="mergeTag" data-id="name"></span></p>')->getKey().'/edit')->{$mode}();
        $page->assertPresent(MERGE_SURFACE);

        $page->click(MERGE_TOGGLE);
        $page->assertPresent(MERGE_PANEL)->assertNoAccessibilityIssues();

        caretAtEnd($page);
        $page->keys(MERGE_SURFACE, [' ', '{', '{']);
        $page->assertPresent('[role="listbox"]')->assertNoAccessibilityIssues();
    }
});

// ---------------------------------------------------------------------------
// Private attachments
// ---------------------------------------------------------------------------

it('serves a private attachment through a freshly signed URL on the view and edit pages, and not a forged one', function () {
    $path = 'rich-attachments/browser-probe.png';
    Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

    try {
        $project = mergeProject(
            '<p><img src="/expired/probe.png" data-id="'.FileAttachmentId::encode('local', $path, 'private').'" alt="probe"></p>'
            .'<p><img src="/expired/forged.png" data-id="'.base64_encode('{"d":"local","p":"'.$path.'","v":"private"}').'" alt="forged"></p>',
        );

        $read = <<<'JS'
            (async () => {
                const images = Array.from(document.querySelectorAll('img[alt="probe"], img[alt="forged"]'));
                await Promise.all(images.map((image) => image.complete ? null : new Promise((done) => { image.onload = image.onerror = done; })));
                return Object.fromEntries(images.map((image) => [image.alt, { src: image.getAttribute('src'), width: image.naturalWidth }]));
            })()
        JS;

        foreach (["/oriel-projects/{$project->getKey()}", "/oriel-projects/{$project->getKey()}/edit"] as $url) {
            $page = visit($url);
            $page->assertPresent('img[alt="probe"]');

            $images = $page->script($read);

            expect($images['probe']['src'])->toContain('signature=')
                ->and($images['probe']['width'])->toBe(1)
                // An id this application did not issue keeps its stored src and gets no signature.
                ->and($images['forged']['src'])->toBe('/expired/forged.png')
                ->and($images['forged']['width'])->toBe(0);
        }
    } finally {
        Storage::disk('local')->delete($path);
    }
});
