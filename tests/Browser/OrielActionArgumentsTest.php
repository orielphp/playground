<?php

use Oriel\Oriel\Actions\SealedArguments;

/*
 * ADR-0117: v5's arguments on /oriel-actions. The seal rides the action's own request, which is
 * something the client does, so the pins read the request bodies (rule 9) beside what the reader
 * sees: the handler's notification naming the channel, and the note modal staying open for the
 * next entry only after its second submit.
 */

const ARGUMENTS_PROBE_JS = <<<'JS'
(function () {
    if (window.__argumentsProbe) { return; }
    window.__argumentsProbe = true;
    window.__argumentsCalls = [];

    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this.__argumentsCall = { method: method, url: String(url), body: null };
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        if (this.__argumentsCall) {
            this.__argumentsCall.body = typeof body === 'string' ? body : null;
            window.__argumentsCalls.push(this.__argumentsCall);
        }
        return send.apply(this, arguments);
    };
})();
JS;

const NOTE_DIALOG = '[data-slot="dialog-content"]:has([data-slot="dialog-title"]:text-is("New note"))';

function argumentsPage(string $mode = 'light'): mixed
{
    $page = withoutMotion(visit('/oriel-actions')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
    $page->script(ARGUMENTS_PROBE_JS);

    return $page;
}

/** @return list<array<string, mixed>> the posted bodies to `$path`, decoded */
function argumentsBodies(mixed $page, string $path): array
{
    return array_values(array_map(
        static fn (array $call): array => json_decode((string) $call['body'], true) ?? [],
        array_filter((array) ($page->script('window.__argumentsCalls') ?? []), static fn (array $call): bool => str_ends_with($call['url'], $path)),
    ));
}

it('posts each button\'s own sealed channel to the one handler, which names it back', function () {
    $page = argumentsPage()
        ->click('button:has-text("Notify by text message")')
        ->assertSee('Sent by text message')
        ->click('button:has-text("Notify by email")')
        ->assertSee('Sent by email')
        ->assertNoJavaScriptErrors();

    $bodies = argumentsBodies($page, '/oriel-actions/notify-by');

    expect($bodies)->toHaveCount(2)
        ->and($bodies[0][SealedArguments::REQUEST_KEY] ?? null)->toBeString()
        ->and($bodies[1][SealedArguments::REQUEST_KEY] ?? null)->toBeString()
        ->and($bodies[0][SealedArguments::REQUEST_KEY])->not->toBe($bodies[1][SealedArguments::REQUEST_KEY]);
});

it('lays the per-channel buttons out side by side at their own width', function () {
    $boxes = argumentsPage()->script(<<<'JS'
        ['Notify by email', 'Notify by text message'].map((label) => {
            const box = [...document.querySelectorAll('button')].find((button) => button.textContent.trim() === label).getBoundingClientRect();
            return { left: box.left, right: box.right, top: box.top };
        })
        JS);

    expect($boxes[1]['top'])->toBe($boxes[0]['top'])
        ->and($boxes[1]['left'] - $boxes[0]['right'])->toBeGreaterThan(0)
        ->and($boxes[1]['left'] - $boxes[0]['right'])->toBeLessThan(24);
});

it('keeps the note modal open for the next note after its second submit, and closes it after its own', function () {
    $page = argumentsPage()
        ->click('button:has-text("New note")')
        ->assertVisible(NOTE_DIALOG)
        ->fill(NOTE_DIALOG.' input', 'Call the venue')
        ->click(NOTE_DIALOG.' button:has-text("Save and add another")')
        ->assertSee('Note saved. Add the next one.')
        ->assertVisible(NOTE_DIALOG)
        ->assertValue(NOTE_DIALOG.' input', '')
        ->fill(NOTE_DIALOG.' input', 'Book the room')
        ->click(NOTE_DIALOG.' button:has-text("Save note")')
        ->assertSee('Note saved.')
        ->assertMissing(NOTE_DIALOG)
        ->assertNoJavaScriptErrors();

    $bodies = argumentsBodies($page, '/oriel-actions/note');

    expect($bodies)->toHaveCount(2)
        ->and($bodies[0])->toMatchArray(['body' => 'Call the venue'])
        ->and($bodies[0][SealedArguments::REQUEST_KEY] ?? null)->toBeString()
        // The positive control: the modal's own submit carries no seal, the note declaring none.
        ->and($bodies[1])->toMatchArray(['body' => 'Book the room'])
        ->and($bodies[1])->not->toHaveKey(SealedArguments::REQUEST_KEY);
});

it('passes accessibility with the note modal and its second submit open, in both modes', function (string $mode) {
    argumentsPage($mode)
        ->click('button:has-text("New note")')
        ->assertVisible(NOTE_DIALOG.' button:has-text("Save and add another")')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);
