<?php

use App\Models\User;
use App\Models\WorkspaceSetting;

/**
 * ADR-0068, the client half.
 *
 * Rule 9 is why most of this file reads the REQUEST rather than the DOM. A
 * non-navigating save leaves the page looking exactly as it did whether the
 * request carried the whole form state, one field, or nothing at all, so the
 * body is the behaviour under test. Both transports are captured, because
 * Inertia's client rides XHR and other surfaces here ride fetch.
 *
 * Rule 6 is why this file is not the whole story. Both Pest layers run inside
 * Laravel's CSRF exemption, so nothing here can prove the token is really sent;
 * the endpoint's requirement is pinned in the Feature suite and the pair is only
 * closed by the live verification recorded with this feature.
 *
 * The probe globals are prefixed `__ws` deliberately: probe names have collided
 * across this suite before, and a collision makes one test read another's
 * captures.
 */
const WS_TOGGLE = '[data-slot="switch"]';

/**
 * The rendered controls carry no `name` attribute: an Oriel field is bound through
 * the form's state rather than through a native form element, and `visibility` is a
 * reka trigger button rather than a `<select>`. So they are addressed by the shapes
 * they really have, confirmed by reading the page rather than assumed.
 */
const WS_SEATS = 'input[type="number"]';
// NOT `input[type="text"]`: the element carries no `type` attribute at all, and
// `element.type` reporting "text" is the DOM's default for an absent attribute
// rather than evidence of one. An attribute selector matches the attribute, so
// `[type="text"]` matches nothing here. The answer field is the only DISABLED
// input on the page, which is a property it really has.
const WS_ANSWER = 'input[data-slot="input"][disabled]';

function seedWorkspace(): WorkspaceSetting
{
    $owner = User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    return WorkspaceSetting::create([
        'owner_id' => $owner->id,
        'name' => 'Design workspace',
        'notifications_enabled' => false,
        'visibility' => 'private',
        'seat_limit' => 10,
    ]);
}

/** Captures every request body and its url/verb, on both transports. */
function captureWorkspaceRequests(mixed $page): void
{
    $page->script(<<<'JS'
        (function () {
            window.__wsSent = [];

            if (!window.__wsXhrOpen) {
                window.__wsXhrOpen = XMLHttpRequest.prototype.open;
                XMLHttpRequest.prototype.open = function (method, url) {
                    this.__wsMethod = method;
                    this.__wsUrl = url;
                    return window.__wsXhrOpen.apply(this, arguments);
                };
            }

            if (!window.__wsXhrSend) {
                window.__wsXhrSend = XMLHttpRequest.prototype.send;
                XMLHttpRequest.prototype.send = function (body) {
                    window.__wsSent.push({
                        transport: 'xhr',
                        method: String(this.__wsMethod || '').toUpperCase(),
                        url: String(this.__wsUrl || ''),
                        body: typeof body === 'string' ? body : null,
                    });
                    return window.__wsXhrSend.call(this, body);
                };
            }

            if (!window.__wsFetch) {
                window.__wsFetch = window.fetch;
                window.fetch = function (input, init) {
                    var body = init && init.body;
                    window.__wsSent.push({
                        transport: 'fetch',
                        method: String((init && init.method) || 'GET').toUpperCase(),
                        url: String(typeof input === 'string' ? input : (input && input.url) || ''),
                        body: typeof body === 'string' ? body : null,
                    });
                    return window.__wsFetch.call(this, input, init);
                };
            }
        })()
    JS);
}

/**
 * Every captured request whose url names the save endpoint, either transport.
 *
 * @return list<array<string, mixed>>
 */
function workspaceSaves(mixed $page): array
{
    $sent = (array) $page->script('window.__wsSent');

    return array_values(array_filter(
        array_map(fn (mixed $entry): array => (array) $entry, $sent),
        fn (array $entry): bool => str_contains((string) ($entry['url'] ?? ''), '/save'),
    ));
}

/** The decoded body of the LAST save, or null when nothing was sent. */
function lastWorkspaceSaveBody(mixed $page): ?array
{
    $saves = workspaceSaves($page);
    $last = end($saves);

    if ($last === false) {
        return null;
    }

    $decoded = json_decode((string) ($last['body'] ?? ''), true);

    return is_array($decoded) ? $decoded : null;
}

it('commits on a toggle change, with the whole form state, and never navigates', function (): void {
    $setting = seedWorkspace();

    $page = visit('/oriel-workspace-settings?as=owner@example.com')->inLightMode();
    captureWorkspaceRequests($page);

    $page->click(WS_TOGGLE)->assertSee('Workspace saved');

    // RULE 9, the request itself. The DOM after a save looks identical whether the
    // body carried everything, one field, or nothing.
    $saves = workspaceSaves($page);

    expect($saves)->toHaveCount(1)
        ->and($saves[0]['method'])->toBe('PATCH')
        ->and($saves[0]['url'])->toContain("/oriel-workspace-settings/{$setting->id}/save");

    // D1: the body IS the submit's body. Every field, not just the trigger.
    $body = lastWorkspaceSaveBody($page);

    expect($body)->not->toBeNull()
        ->and($body['notifications_enabled'])->toBeTrue()
        ->and($body['visibility'])->toBe('private')
        ->and($body['seat_limit'])->toBe('10');

    // No navigation happened: the page never reloaded, so the probe installed
    // before the click is still the one answering.
    expect($page->script('typeof window.__wsSent'))->toBe('object');

    $setting->refresh();

    expect($setting->notifications_enabled)->toBeTrue()
        // THE BOUNDED WRITE: what was NOT written. The body named only the form's
        // own fields, and nothing else on the record moved.
        ->and($setting->visibility)->toBe('private')
        ->and($setting->seat_limit)->toBe(10)
        ->and($setting->name)->toBe('Design workspace');
});

it('writes the server-decided answer back into the page', function (): void {
    seedWorkspace();

    $page = visit('/oriel-workspace-settings?as=owner@example.com')->inLightMode();

    // Wait for the page to be there before reading it: a bare script() can run
    // before the render lands and answer null, which reads exactly like a missing
    // element.
    $page->assertSee('Last saved');

    // The field starts empty and is disabled, so the value can only come from the
    // response. Read through the DOM rather than a value helper, because the
    // assertion is about what the server put there.
    expect((string) $page->script(sprintf('document.querySelector(%s).value', json_encode(WS_ANSWER))))->toBe('');

    $page->click(WS_TOGGLE)->assertSee('Workspace saved');

    expect((string) $page->script(sprintf('document.querySelector(%s).value', json_encode(WS_ANSWER))))
        ->toMatch('/^\d{2}:\d{2}:\d{2}$/');
});

it('commits from the section action, and that action sends no visit of its own', function (): void {
    $setting = seedWorkspace();

    $page = visit('/oriel-workspace-settings?as=owner@example.com')->inLightMode();
    captureWorkspaceRequests($page);

    $page->fill(WS_SEATS, '42')
        ->click('Save access')
        ->assertSee('Workspace saved');

    $saves = workspaceSaves($page);
    $body = lastWorkspaceSaveBody($page);

    expect($saves)->toHaveCount(1)
        ->and($saves[0]['method'])->toBe('PATCH')
        ->and($saves[0]['url'])->toContain("/oriel-workspace-settings/{$setting->id}/save")
        // The button is a trigger, not a scope: the untouched fields travel too.
        ->and($body['seat_limit'])->toBe(42)
        ->and($body['visibility'])->toBe('private')
        ->and($body)->toHaveKey('notifications_enabled');

    $setting->refresh();

    expect($setting->seat_limit)->toBe(42)
        // Bounded: the button committed the form, and nothing outside it moved.
        ->and($setting->visibility)->toBe('private')
        ->and($setting->name)->toBe('Design workspace');
});

it('surfaces the authorization refusal and leaves the record alone', function (): void {
    $setting = seedWorkspace();

    // Acting as the reader who does NOT own this workspace, which is the positive
    // control the seeded second user exists for: without it, "the write refused"
    // passes just as happily when saving is broken for everyone.
    $page = visit('/oriel-workspace-settings?as=ada@example.com')->inLightMode();
    captureWorkspaceRequests($page);

    $page->assertSee('does NOT own this workspace')
        ->click(WS_TOGGLE)
        ->assertSee('Not saved');

    // The request WAS made, so this is a server-side refusal rather than a client
    // that declined to ask. That distinction is the whole of D3.
    expect(workspaceSaves($page))->toHaveCount(1);

    $setting->refresh();

    expect($setting->notifications_enabled)->toBeFalse()
        ->and($setting->visibility)->toBe('private')
        ->and($setting->seat_limit)->toBe(10);
});

it('rolls the toggle back to what the server still holds after a refusal', function (): void {
    seedWorkspace();

    $page = visit('/oriel-workspace-settings?as=ada@example.com')->inLightMode();

    $page->click(WS_TOGGLE)->assertSee('Not saved');

    // The reader has to be able to see that nothing was saved. The value the server
    // holds is false, so the control must read false; a control left on while the
    // record says otherwise is a lie the reader acts on.
    expect($page->script('document.querySelector(\'[data-slot="switch"]\').getAttribute("aria-checked")'))
        ->toBe('false');
});

it('keeps the ordinary submit working beside the save', function (): void {
    $setting = seedWorkspace();

    $page = visit('/oriel-workspace-settings?as=owner@example.com')->inLightMode();

    $page->fill(WS_SEATS, '99')
        ->click('internal:role=button[name="Save everything (a normal submit)"i]')
        ->assertSee('Workspace saved');

    // A real navigation this time, through the same boundary and the same
    // FormRequest, which is what proves the two transports coexist on one form.
    expect($setting->fresh()->seat_limit)->toBe(99);
});

it('passes accessibility in both modes', function (): void {
    seedWorkspace();

    visit('/oriel-workspace-settings?as=owner@example.com')
        ->inLightMode()
        ->assertNoAccessibilityIssues();

    visit('/oriel-workspace-settings?as=owner@example.com')
        ->inDarkMode()
        ->assertNoAccessibilityIssues();
});
