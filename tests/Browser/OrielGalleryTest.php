<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;

// The whole file upload in a real browser (ADR-0127). Two things this harness cannot do shape the
// layering. It cannot attach a local file (the Playwright client is not local), so each file is
// made IN the page: a canvas for an image, a Blob for a PDF, put on the input through a
// DataTransfer, which is what a reader's pick delivers. And its in-process server does not parse a
// multipart body (an upload reaches the route with no `field`, measured), so the transport is
// replaced in the page by a recorder that answers the way the route does. What these tests assert
// is therefore the REQUEST the client makes (rule 9): which route, which field, and the bytes' type,
// size and decoded dimensions, which is exactly what the edited file must be for the route's own
// rules to pass. The route's refusals are pinned by tests/Feature/GalleryUploadTest.php, and the
// real multipart, CSRF and disk round trip is read live (rule 6).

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
                createImageBitmap(file).then(function (bitmap) { record.width = bitmap.width; record.height = bitmap.height; }).catch(function () {}).then(function () {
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
    expect($page->script("(async function () { const files = await Promise.all([{$expression}]); const before = window.__gallery.rows(); window.__gallery.pick('{$field}', files); return window.__gallery.settled(before, files.length); })()"))->toBeTrue();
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

    galleryEditorReady($page)->script("document.querySelector('[data-slot=oriel-editor-save]').click(); true");

    // The edited file went to the same route, under the same field, as a new file in the 16:9 the
    // route's dimensions rule demands (and that rule runs again there: T1).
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
    $page->script("(async function () { window.__gallery.pick('avatar', [await window.__gallery.image(300, 300, 'late.png')]); document.querySelector('button[type=submit]').click(); return window.__gallery.until(() => window.__gallery.posted.some((request) => request.url.endsWith('/oriel-gallery'))); })()");

    $posted = $page->script('window.__gallery.posted');
    $save = array_values(array_filter($posted, static fn (array $request): bool => str_ends_with($request['url'], '/oriel-gallery')));

    // Had the save left first it would have carried no avatar.
    expect(gallerySent($page))->toHaveCount(1)
        ->and($save)->not->toBeEmpty()
        ->and($save[0]['body'])->toContain('tok-');
});

it('says so beside a file the route refused, and keeps nothing for it', function () {
    $page = galleryPage();

    galleryPick($page, 'banner', "new File(['x'], 'notes.txt', { type: 'text/plain' })");

    expect(gallerySent($page))->toBeEmpty()
        ->and($page->script("document.querySelectorAll('li[data-state=failed]').length"))->toBe(1);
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
