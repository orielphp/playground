<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\ExpectationFailedException;

// The whole file upload in a real browser. Each file is made IN the page (a canvas for an image, a
// Blob for a PDF) and put on the input through a DataTransfer, which is what a reader's pick
// delivers, and the transport is replaced in the page by a recorder that answers the way the route
// does. What these tests assert is the REQUEST the client makes: which route, which field, and the
// bytes' type, size and decoded dimensions, which is exactly what the edited file must be for the
// route's own rules to pass. The route's refusals are pinned by the Feature suite, and the real
// multipart and disk round trip by ShopProductImagesTest. The CSRF check cannot be proven by either
// Pest layer, so it is clicked live.

beforeEach(function (): void {
    Storage::fake('local', ['serve' => true]);
    Storage::fake('public');
    config()->set('oriel.uploads', ['disk' => 'local', 'directory' => 'oriel-tmp', 'ttl' => 60]);
});

/** Helpers injected into the page once, then called by name. */
const GALLERY_JS = <<<'JS'
    window.__gallery = {
        image: async function (width, height, name, color) {
            var canvas = document.createElement('canvas');
            canvas.width = width; canvas.height = height;
            var context = canvas.getContext('2d');
            context.fillStyle = color || '#2563eb'; context.fillRect(0, 0, width, height);
            context.fillStyle = '#ffffff'; context.fillRect(width / 4, height / 4, width / 2, height / 2);
            var blob = await new Promise(function (resolve) { canvas.toBlob(resolve, 'image/png'); });
            return new File([blob], name, { type: 'image/png' });
        },
        pdf: function (name) {
            return new File([new Blob(['%PDF-1.4\n%%EOF'], { type: 'application/pdf' })], name, { type: 'application/pdf' });
        },
        pick: function (field, files) {
            var input = document.querySelector('input[type=file][name="' + field + '"]');
            var transfer = new DataTransfer();
            files.forEach(function (file) { transfer.items.add(file); });
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },
        /** Resolves true once the predicate holds, polled each frame, or false after 10s. */
        until: function (predicate) {
            var started = Date.now();
            return new Promise(function (resolve) {
                (function poll() {
                    if (predicate()) { resolve(true); return; }
                    if (Date.now() - started > 10000) { resolve(false); return; }
                    requestAnimationFrame(poll);
                })();
            });
        },
        rows: function () { return document.querySelectorAll('li[data-state=settled], li[data-state=failed]').length; },
        /** `count` more rows have settled or failed with none uploading, or the editor holds the pick. */
        settled: function (before, count) {
            return this.until(function () {
                return document.querySelector('[data-slot=oriel-image-editor]') !== null
                    || (window.__gallery.rows() >= before + count && document.querySelector('li[data-state=uploading]') === null);
            });
        },
        sent: [],
        posted: [],
        /** Answers the upload route in the page, after delay ms, and records what the client sent. */
        fakeUploads: function (delay) {
            var self = this, counter = 0;
            var open = XMLHttpRequest.prototype.open, send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__url = String(url); return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function (body) {
                var xhr = this;
                if (!xhr.__url.includes('/oriel-gallery') || xhr.__url.includes('_oriel')) { return send.apply(this, arguments); }
                if (!xhr.__url.endsWith('/oriel-gallery/upload')) {
                    self.posted.push({ url: xhr.__url, body: typeof body === 'string' ? body : '' });
                    return send.apply(this, arguments);
                }
                var file = body.get('file');
                var record = { url: xhr.__url, field: body.get('field'), name: file.name, type: file.type, size: file.size };
                createImageBitmap(file).then(function (bitmap) {
                    record.width = bitmap.width; record.height = bitmap.height;
                    var canvas = document.createElement('canvas');
                    canvas.width = bitmap.width; canvas.height = bitmap.height;
                    var context = canvas.getContext('2d');
                    context.drawImage(bitmap, 0, 0);
                    /** The RGBA of the pixel at a fraction of the width and height. */
                    record.pixel = function (fx, fy) { return Array.from(context.getImageData(Math.floor(fx * (bitmap.width - 1)), Math.floor(fy * (bitmap.height - 1)), 1, 1).data); };
                    record.pixels = { corner: record.pixel(0, 0), top: record.pixel(0.5, 0.15), bottom: record.pixel(0.5, 0.85) };
                }).catch(function () {}).then(function () {
                    return new Promise(function (resolve) { setTimeout(resolve, delay || 0); });
                }).then(function () {
                    self.sent.push(record);
                    var payload = JSON.stringify({ value: 'tok-' + (++counter), name: file.name, size: file.size, mime: file.type });
                    var values = { readyState: 4, status: 200, statusText: 'OK', responseText: payload, response: payload, responseURL: xhr.__url };
                    Object.keys(values).forEach(function (key) { Object.defineProperty(xhr, key, { value: values[key], configurable: true }); });
                    xhr.getAllResponseHeaders = function () { return 'content-type: application/json\r\n'; };
                    xhr.getResponseHeader = function (name) { return name.toLowerCase() === 'content-type' ? 'application/json' : null; };
                    ['readystatechange', 'load', 'loadend'].forEach(function (type) {
                        var event = new ProgressEvent(type);
                        xhr.dispatchEvent(event);
                        if (typeof xhr['on' + type] === 'function') { xhr['on' + type].call(xhr, event); }
                    });
                });
            };
            return true;
        }
    };
    window.__gallery.fakeUploads(0);
    true
    JS;

function galleryPage(int $width = 1400, string $mode = 'light', string $query = '')
{
    $page = withoutMotion(visit('/oriel-gallery'.$query)->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
    resizeAndSettle($page, $width, 1000);
    $page->script(GALLERY_JS);

    return $page;
}

/** Picks files in the page and waits for their rows to settle, or for the editor to take them. */
function galleryPick($page, string $field, string $expression): void
{
    // The page's own wait gives up after ten seconds, so this one does too.
    expect(settledScript($page, "(async function () { const files = await Promise.all([{$expression}]); const before = window.__gallery.rows(); window.__gallery.pick('{$field}', files); return window.__gallery.settled(before, files.length); })()", 10_000))->toBeTrue();
}

/** What the client has sent to the upload route so far, in order. */
/**
 * Waits until the editor's cropper is ready: it fills the crop box's numeric fields on its first
 * crop, and its save does nothing before then.
 */
function galleryEditorReady($page)
{
    return $page->assertScript("(() => { const width = document.querySelector('[data-slot=oriel-image-editor] input[data-field=width]'); return width !== null && Number(width.value) > 0; })()", true);
}

/**
 * Records, in the page, each link of the editor's save as it happens: the click, the crop's canvas,
 * its encoding, and the dialog leaving the DOM. CI failed this test twice with a save that never
 * finished and no way to see where it stopped, and the failure prints this record.
 */
function gallerySaveTrace($page): void
{
    $page->script(<<<'JS'
        (() => {
            const trace = window.__gallery.saveTrace = [];
            const note = (step) => trace.push([step, Math.round(performance.now())]);
            const selection = customElements.get('cropper-selection').prototype;
            const toCanvas = selection.$toCanvas;
            const toDataURL = HTMLCanvasElement.prototype.toDataURL;

            selection.$toCanvas = function (...args) {
                note('toCanvas called');

                return toCanvas.apply(this, args).finally(() => note('toCanvas settled'));
            };
            HTMLCanvasElement.prototype.toDataURL = function (...args) {
                note('toDataURL called');

                return toDataURL.apply(this, args);
            };
            document.querySelector('[data-slot=oriel-editor-save]').addEventListener('click', () => note('save clicked'), true);
            new MutationObserver(() => {
                if (document.querySelector('[data-slot=oriel-image-editor]') === null && !trace.some(([step]) => step === 'dialog removed')) {
                    note('dialog removed');
                }
            }).observe(document.body, { childList: true, subtree: true });
        })()
        JS);
}

/** What a save that never closed the dialog left behind: the trace, the scan state's two halves, the dialogs still mounted and the chrome the scan counts as hidden. */
function gallerySaveDiagnosis($page): array
{
    return $page->script(<<<'JS'
        ({
            trace: window.__gallery.saveTrace,
            scan: window.__orielScanState(),
            dialogs: [...document.querySelectorAll('[role=dialog], [role=alertdialog], [aria-modal=true], dialog[open]')].map((dialog) => dialog.tagName + ' ' + (dialog.dataset.slot ?? '') + ' ' + (dialog.dataset.state ?? '')),
            hidden: [...document.querySelectorAll('[aria-hidden=true], [inert]')]
                .filter((element) => element.closest('[role=dialog]') === null && element.querySelector('a[href], button, input, select, textarea, [tabindex]') !== null)
                .map((element) => element.tagName + ' ' + (element.getAttribute('class') ?? '').slice(0, 60)),
            focus: document.activeElement === null ? null : document.activeElement.tagName + ' ' + (document.activeElement.dataset.slot ?? ''),
            rows: [...document.querySelectorAll('li[data-state]')].map((row) => row.dataset.state),
            sent: window.__gallery.sent.length,
        })
        JS);
}

function gallerySent($page): array
{
    return $page->script('window.__gallery.sent');
}

it('sends a picked image to the gallery route under its field, and draws the row from the descriptor', function () {
    $page = galleryPage();

    galleryPick($page, 'photos', "window.__gallery.image(300, 300, 'a.png')");

    $sent = gallerySent($page);

    expect($sent)->toHaveCount(1)
        ->and($sent[0]['url'])->toEndWith('/oriel-gallery/upload')
        ->and($sent[0]['field'])->toBe('photos')
        ->and($sent[0]['name'])->toBe('a.png')
        ->and($sent[0]['type'])->toBe('image/png')
        ->and($page->script("document.querySelectorAll('[data-slot=\"oriel-file-panel\"]')[1].querySelectorAll('li[data-state=settled]').length"))->toBe(1)
        ->and($page->script("document.querySelectorAll('[data-slot=\"oriel-file-panel\"]')[1].querySelector('[data-slot=oriel-file-thumbnail]') !== null"))->toBeTrue();
});

it('crops the avatar to a 500 pixel square before the route ever sees it', function () {
    $page = galleryPage();

    // 800 by 600 centre cropped to 1:1, resized to 500 cover: the route receives the client's work.
    galleryPick($page, 'avatar', "window.__gallery.image(800, 600, 'wide.png')");

    $sent = gallerySent($page);

    expect($sent)->toHaveCount(1)
        ->and([$sent[0]['width'], $sent[0]['height']])->toBe([500, 500]);

    // POSITIVE CONTROL for the "never enlarged" rule, on a fresh page since a filled single field
    // takes no second file: a 300 square stays 300.
    $small = galleryPage();

    galleryPick($small, 'avatar', "window.__gallery.image(300, 300, 'small.png')");

    expect([gallerySent($small)[0]['width'], gallerySent($small)[0]['height']])->toBe([300, 300]);
});

it('opens the editor for a banner that is not 16:9 and sends only what the editor saves, at the shape the route requires', function () {
    $page = galleryPage();

    galleryPick($page, 'banner', "window.__gallery.image(400, 400, 'square.png')");

    // Held for the editor: nothing has left the page, and the dialog is open.
    expect(gallerySent($page))->toBeEmpty()
        ->and($page->script("document.querySelector('[data-slot=oriel-image-editor]') !== null"))->toBeTrue();

    // Opened only for the aspect ratio, the editor is crop only, as v5 draws it: no tools, ratios, inputs or Reset.
    eventually(fn () => expect($page->script("(document.querySelector('[data-slot=oriel-image-editor] cropper-selection')?.width ?? 0) > 0"))->toBeTrue());
    expect($page->script("document.querySelectorAll('[data-slot=oriel-image-editor] :is([data-slot=oriel-editor-action], [data-slot=oriel-editor-ratio], [data-slot=oriel-editor-reset], input[data-field])').length"))->toBe(0);
    $page->assertNoAccessibilityIssues();
    $page->script("document.querySelector('[data-slot=oriel-editor-save]').click(); true");

    // The edited file went to the same route, under the same field, as a new file in the 16:9 the
    // route's dimensions rule demands (and that rule runs again there).
    eventually(function () use ($page): void {
        $sent = gallerySent($page);

        expect($sent)->toHaveCount(1)
            ->and($sent[0]['field'])->toBe('banner')
            ->and($sent[0]['name'])->toBe('square-v1.png')
            ->and($sent[0]['type'])->toBe('image/png')
            ->and(abs($sent[0]['width'] / $sent[0]['height'] - 16 / 9))->toBeLessThan(0.02)
            ->and($page->script("document.querySelector('[data-slot=oriel-image-editor]') === null"))->toBeTrue();
    });

    // POSITIVE CONTROL: on a fresh page a 16:9 image goes straight through, no editor, resized down
    // to 1280 wide.
    $fresh = galleryPage();

    galleryPick($fresh, 'banner', "window.__gallery.image(1920, 1080, 'wide.png')");

    $after = gallerySent($fresh);

    expect($fresh->script("document.querySelector('[data-slot=oriel-image-editor]') === null"))->toBeTrue()
        ->and($after)->toHaveCount(1)
        ->and([$after[0]['width'], $after[0]['height']])->toBe([1280, 720]);
});

it('edits a picked image in the dialog and sends the result as a new upload, the original\'s token gone', function () {
    $page = galleryPage();

    galleryPick($page, 'photos', "window.__gallery.image(800, 600, 'a.png'), window.__gallery.image(300, 300, 'b.png')");

    expect(gallerySent($page))->toHaveCount(2);

    $page->script("document.querySelector('[data-slot=oriel-file-edit]').click(); true");
    galleryEditorReady($page);

    $page->script("document.querySelector('[data-action=rotate-right]').click(); document.querySelector('[data-slot=oriel-editor-save]').click(); true");

    // Three uploads in all, the third the edited one under a new name; two rows remain, not three.
    eventually(function () use ($page): void {
        $sent = gallerySent($page);
        $names = $page->script("Array.from(document.querySelectorAll('[data-slot=oriel-file-panel]')[1].querySelectorAll('li')).map(function (li) { return li.textContent.trim(); })");

        expect($sent)->toHaveCount(3)
            ->and($sent[2]['name'])->toEndWith('-v1.png')
            ->and($names)->toHaveCount(2)
            ->and(implode('|', $names))->toContain('-v1.png');
    });
});

it('keeps the save waiting for an upload in flight, so the token it carries is the new file\'s', function () {
    $page = galleryPage();

    // The upload answers after 1.5 seconds; the save is pressed at once.
    $page->script('window.__gallery.fakeUploads(1500); true');
    // Not awaited inside script(): since Playwright 1.62 an evaluate past the plugin's 1s attempt times out and is run again, picking and saving again.
    $page->script("(async function () { window.__gallery.pick('avatar', [await window.__gallery.image(300, 300, 'late.png')]); document.querySelector('button[type=submit]').click(); })(); true");
    eventually(fn () => expect($page->script("window.__gallery.posted.some((request) => request.url.endsWith('/oriel-gallery'))"))->toBeTrue());

    $posted = $page->script('window.__gallery.posted');
    $save = array_values(array_filter($posted, static fn (array $request): bool => str_ends_with($request['url'], '/oriel-gallery')));

    // Had the save left first it would have carried no avatar.
    expect(gallerySent($page))->toHaveCount(1)
        ->and($save)->not->toBeEmpty()
        ->and($save[0]['body'])->toContain('tok-');
});

it('lays the panels out: a circle for the avatar, a grid that changes tracks, square tiles', function (int $width, int $tracks) {
    $page = galleryPage($width);

    galleryPick($page, 'photos', "window.__gallery.image(300, 300, 'a.png'), window.__gallery.image(300, 300, 'b.png'), window.__gallery.image(300, 300, 'c.png')");
    galleryPick($page, 'avatar', "window.__gallery.image(300, 300, 'me.png')");

    $geometry = $page->script(<<<'JS'
        (function () {
            var panels = document.querySelectorAll('[data-slot=oriel-file-panel]');
            var grid = panels[1].querySelector('[data-slot=oriel-file-list]');
            var tile = grid.querySelector('[data-slot=oriel-file-thumbnail]').getBoundingClientRect();
            var avatar = panels[0].querySelector('[data-slot=oriel-file-thumbnail]');
            var box = avatar.getBoundingClientRect();
            return {
                tracks: getComputedStyle(grid).gridTemplateColumns.split(' ').length,
                square: Math.abs(tile.width - tile.height) < 2,
                circle: getComputedStyle(avatar).borderTopLeftRadius,
                avatarSize: Math.round(box.width) + 'x' + Math.round(box.height),
                pageFits: document.documentElement.scrollWidth <= window.innerWidth,
                controlsInside: Array.from(panels[1].querySelectorAll('li')).every(function (li) {
                    var card = li.getBoundingClientRect();
                    return Array.from(li.querySelectorAll('[data-slot=oriel-file-actions] button, [data-slot=oriel-file-actions] a')).every(function (control) {
                        var box = control.getBoundingClientRect();
                        return box.left >= card.left - 0.5 && box.right <= card.right + 0.5;
                    });
                }),
                avatarRowInside: panels[0].querySelector('li').getBoundingClientRect().right <= window.innerWidth
            };
        })()
        JS);

    expect($geometry['controlsInside'])->toBeTrue()
        ->and($geometry['avatarRowInside'])->toBeTrue()
        ->and($geometry['tracks'])->toBe($tracks)
        ->and($geometry['square'])->toBeTrue()
        ->and($geometry['avatarSize'])->toBe('128x128')
        ->and(floatval($geometry['circle']))->toBeGreaterThanOrEqual(64)
        ->and($geometry['pageFits'])->toBeTrue();
})->with([[1400, 4], [390, 2]]);

it('passes axe in both modes in every state, at both widths', function (string $mode, int $width) {
    $page = galleryPage($width, $mode);

    // Empty.
    $page->assertNoAccessibilityIssues();

    // Previewed: the grid, the circle and the private row.
    galleryPick($page, 'photos', "window.__gallery.image(300, 300, 'a.png'), window.__gallery.image(300, 300, 'b.png')");
    galleryPick($page, 'avatar', "window.__gallery.image(300, 300, 'me.png')");
    galleryPick($page, 'contract', "window.__gallery.pdf('contract.pdf')");
    $page->assertNoAccessibilityIssues();

    // An error beside a file.
    galleryPick($page, 'banner', "new File(['x'], 'notes.txt', { type: 'text/plain' })");
    $page->assertNoAccessibilityIssues();

    // The editor, open and settled.
    $page->script("document.querySelector('[data-slot=oriel-file-edit]').click(); true");
    awaitDialogOpen(galleryEditorReady($page))->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light', 'dark'])->with([1400, 390]);

it('crops, rotates and saves from the keyboard alone, keeping focus in the dialog, and sends a circle of the rotated pixels', function (string $mode) {
    $page = galleryPage(mode: $mode);

    // Red on the left half, blue on the right: a quarter turn clockwise puts red on top.
    galleryPick($page, 'avatar', "(async function () { const canvas = document.createElement('canvas'); canvas.width = 300; canvas.height = 300; const context = canvas.getContext('2d'); context.fillStyle = '#ff0000'; context.fillRect(0, 0, 150, 300); context.fillStyle = '#0000ff'; context.fillRect(150, 0, 150, 300); const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png')); return new File([blob], 'halves.png', { type: 'image/png' }); })()");

    $page->keys('[data-slot=oriel-file-panel] [data-slot=oriel-file-edit]', 'Enter');
    galleryEditorReady($page);

    $page->keys('[data-slot=oriel-image-editor] [data-action=rotate-right]', 'Enter')
        ->assertValue('[data-slot=oriel-image-editor] input[data-field=rotate]', '90');

    // Tab past the last control and Shift+Tab before the first: focus stays inside the dialog.
    $inside = "document.activeElement !== null && document.activeElement.closest('[role=dialog]') !== null";
    $page->keys('[data-slot=oriel-editor-save]', 'Tab')->assertScript($inside, true)
        ->keys('[data-slot=oriel-image-editor] [data-action=drag-move]', 'Shift+Tab')->assertScript($inside, true);

    gallerySaveTrace($page);
    $page->keys('[data-slot=oriel-editor-save]', 'Enter');

    // Save is a chain of waits (the crop's canvas, the panel's ratio check and resize, the upload's own decode),
    // so each link is waited on by what it leaves behind: the dialog closes over the saved file, then the
    // route receives it. One wait for the whole chain asks the slowest link to fit in what is left of a window.
    try {
        awaitDialogClosed($page);
    } catch (ExpectationFailedException $failure) {
        throw new ExpectationFailedException($failure->getMessage().PHP_EOL.'Save diagnosis: '.json_encode(gallerySaveDiagnosis($page)), previous: $failure);
    }

    eventually(function () use ($page): void {
        $sent = gallerySent($page);

        expect($sent)->toHaveCount(2)
            ->and($sent[1]['name'])->toEndWith('-v1.png')
            ->and($sent[1]['type'])->toBe('image/png')
            ->and($sent[1]['width'])->toBe($sent[1]['height'])
            // The circle cropper's mask leaves the corner transparent.
            ->and($sent[1]['pixels']['corner'][3])->toBe(0)
            // Rotated clockwise: red above the middle, blue below, both opaque.
            ->and(array_slice($sent[1]['pixels']['top'], 0, 4))->toBe([255, 0, 0, 255])
            ->and(array_slice($sent[1]['pixels']['bottom'], 0, 4))->toBe([0, 0, 255, 255]);
    });

    // POSITIVE CONTROL: the first upload, cropped on pick with no turn and no mask, keeps red on the left.
    expect(array_slice(gallerySent($page)[0]['pixels']['corner'], 0, 4))->toBe([255, 0, 0, 255]);
})->with(['light', 'dark']);

it('saves the edited crop without waiting on canvas.toBlob, which Chromium leaves to idle tasks a busy page can starve for seven seconds', function () {
    $page = galleryPage();

    galleryPick($page, 'avatar', "window.__gallery.image(300, 300, 'a.png')");
    $page->script("document.querySelector('[data-slot=oriel-file-edit]').click(); true");
    galleryEditorReady($page);

    // A toBlob that never answers stands for that worst case: the save must not depend on it.
    $page->script("HTMLCanvasElement.prototype.toBlob = function () {}; document.querySelector('[data-action=rotate-right]').click(); document.querySelector('[data-slot=oriel-editor-save]').click(); true");

    awaitDialogClosed($page);
    eventually(function () use ($page): void {
        $sent = gallerySent($page);

        expect($sent)->toHaveCount(2)
            ->and($sent[1]['name'])->toEndWith('-v1.png');
    });
});

it('draws the circle cropper round, puts zoom, turn and move back with Reset, and refits the image to a resized window on the same pixels', function (string $mode) {
    $page = galleryPage(mode: $mode);
    galleryPick($page, 'avatar', "window.__gallery.image(600, 400, 'wide.png')");
    $page->keys('[data-slot=oriel-file-panel] [data-slot=oriel-file-edit]', 'Enter');
    galleryEditorReady($page);

    // v5 rounds a circle cropper's selection; the saved file's mask is pinned by the keyboard test above.
    expect($page->script("getComputedStyle(document.querySelector('[data-slot=oriel-image-editor] cropper-selection')).borderTopLeftRadius"))->toBe('50%');

    $state = <<<'JS'
        (() => {
            const editor = document.querySelector('[data-slot=oriel-image-editor]');
            const selection = editor.querySelector('cropper-selection');
            const field = (key) => Number(editor.querySelector('input[data-field=' + key + ']').value);
            return {
                transform: Array.from(editor.querySelector('cropper-image').$getTransform()).map((value) => Math.round(value * 1000) / 1000),
                selection: ((rect) => [rect.x, rect.y, rect.width, rect.height].map(Math.round))(selection.getBoundingClientRect()),
                fields: ['x', 'y', 'width', 'height', 'rotate'].map(field),
                share: editor.querySelector('cropper-image').getBoundingClientRect().width / editor.querySelector('cropper-canvas').getBoundingClientRect().width,
                canvas: Math.round(editor.querySelector('cropper-canvas').getBoundingClientRect().width),
            };
        })()
        JS;
    $opened = $page->script($state);

    foreach (['zoom-in', 'rotate-right', 'move-left'] as $action) {
        $page->click("[data-slot=oriel-image-editor] [data-action={$action}]");
    }
    $page->script("(() => { const input = document.querySelector('[data-slot=oriel-image-editor] input[data-field=width]'); input.value = '120'; input.dispatchEvent(new Event('change', { bubbles: true })); })()");
    eventually(fn () => expect($page->script($state))->fields->{4}->toBe(90)->fields->{2}->toBe(120)->fields->{3}->toBe(120));
    $moved = $page->script($state);
    expect($moved['transform'])->not->toBe($opened['transform'])
        ->and($moved['selection'])->not->toBe($opened['selection']);

    $page->click('[data-slot=oriel-editor-reset]');
    eventually(fn () => expect($page->script($state))
        ->transform->toBe($opened['transform'])
        ->selection->toBe($opened['selection'])
        ->fields->toBe($opened['fields']));

    // cropperjs 1's refit: the image keeps its share of the narrower canvas and the selection the same image pixels.
    resizeAndSettle($page, 700, 1000);
    eventually(fn () => expect($page->script($state)['canvas'])->toBeLessThan($opened['canvas']));
    $resized = $page->script($state);
    expect($resized['share'])->toEqualWithDelta($opened['share'], 0.02);
    foreach ([0, 1, 2, 3] as $index) {
        expect($resized['fields'][$index])->toEqualWithDelta($opened['fields'][$index], 1);
    }

    // Reset after the resize puts the selection back on the image pixels it opened on, not on stale canvas pixels.
    $page->click('[data-slot=oriel-image-editor] [data-action=move-left]');
    $page->script("(() => { const input = document.querySelector('[data-slot=oriel-image-editor] input[data-field=width]'); input.value = '100'; input.dispatchEvent(new Event('change', { bubbles: true })); })()");
    eventually(fn () => expect($page->script($state)['fields'][2])->toBe(100));
    $page->click('[data-slot=oriel-editor-reset]');
    eventually(function () use ($page, $state, $opened): void {
        $reset = $page->script($state);
        foreach ([0, 1, 2, 3, 4] as $index) {
            expect($reset['fields'][$index])->toEqualWithDelta($opened['fields'][$index], 1);
        }
    });
    $page->assertNoJavaScriptErrors();
})->with(['light', 'dark']);
