<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;

/*
 * Inertia's `preserve_big_integers` on, with record keys past 2^53 that a JavaScript Number
 * cannot hold: the renderer receives them as BigInt and must draw, pick, edit and send them
 * with every digit. Each pin reads the request the client makes and the row the server wrote.
 */

const BIG_INTEGER_OWNER = 9007199254740993;
const BIG_INTEGER_REVIEWER = 9223372036854775806;
const BIG_INTEGER_PROJECT = 9007199254740995;

const BIG_INTEGER_PROBE_JS = <<<'JS'
(function () {
    if (window.__bigIntegerProbe) { return; }
    window.__bigIntegerProbe = true;
    window.__bigIntegerCalls = [];

    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this.__bigIntegerCall = { method: method, url: String(url), body: null };
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        if (this.__bigIntegerCall) {
            var call = this.__bigIntegerCall;
            call.body = typeof body === 'string' ? body : null;
            this.addEventListener('loadend', function () { call.done = true; });
            window.__bigIntegerCalls.push(call);
        }
        return send.apply(this, arguments);
    };
})();
JS;

beforeEach(function (): void {
    config(['inertia.preserve_big_integers' => true]);

    User::factory()->create(['id' => BIG_INTEGER_OWNER, 'name' => 'Ada Lovelace']);
    User::factory()->create(['id' => BIG_INTEGER_REVIEWER, 'name' => 'Grace Hopper']);
    Project::factory()->create(['id' => BIG_INTEGER_PROJECT, 'name' => 'Big', 'status' => 'active', 'budget' => 1000, 'owner_id' => BIG_INTEGER_OWNER, 'reviewer_id' => null]);
});

/** The cell edit has been answered, so the row it wrote, or refused to write, can be read back. */
const BIG_INTEGER_CELL_ANSWERED = "window.__bigIntegerCalls.some(function (call) { return call.url.indexOf('/cell') !== -1 && call.done === true; })";

/** @return list<array{method: string, url: string, body: ?string}> the requests whose url contains `$needle` */
function bigIntegerCalls(mixed $page, string $needle): array
{
    return array_values(array_filter(
        (array) ($page->script('window.__bigIntegerCalls') ?? []),
        static fn (array $call): bool => str_contains($call['url'], $needle),
    ));
}

it('draws a key past 2^53 in a select cell and edits it through the lazy list with every digit', function () {
    $page = withoutMotion(visit('/oriel-select-cells')->inLightMode());
    $page->script(BIG_INTEGER_PROBE_JS);

    $input = '[data-slot="table-edit-select-search"][aria-label="Owner for Big"]';

    $page->assertValue($input, 'Ada Lovelace')
        ->assertNoAccessibilityIssues()
        ->click($input)
        ->assertVisible('[role="option"]:has-text("Grace Hopper")')
        ->click('[role="option"]:has-text("Grace Hopper")')
        ->assertValue($input, 'Grace Hopper')
        ->assertScript(BIG_INTEGER_CELL_ANSWERED, true)
        ->assertNoJavaScriptErrors();

    $edits = bigIntegerCalls($page, '/oriel-select-cells/'.BIG_INTEGER_PROJECT.'/cell');

    expect($edits)->toHaveCount(1)
        ->and(json_decode((string) $edits[0]['body'], true))->toBe(['key' => (string) BIG_INTEGER_PROJECT, 'column' => 'owner_id', 'value' => (string) BIG_INTEGER_REVIEWER])
        ->and(Project::query()->findOrFail(BIG_INTEGER_PROJECT)->owner_id)->toBe(BIG_INTEGER_REVIEWER);
});

it('renders an edit form holding keys past 2^53, searches through the record route and saves the exact key', function () {
    $page = withoutMotion(visit('/oriel-projects/'.BIG_INTEGER_PROJECT.'/edit')->inLightMode());
    $page->script(BIG_INTEGER_PROBE_JS);

    $page->assertValue('[data-oriel-select="owner_id"] input', 'Ada Lovelace')
        ->assertNoJavaScriptErrors()
        ->fill('[data-oriel-select="owner_id"] input', 'grace')
        ->assertVisible('[data-oriel-select-option="'.BIG_INTEGER_REVIEWER.'"]')
        ->click('[data-oriel-select-option="'.BIG_INTEGER_REVIEWER.'"]')
        ->assertValue('[data-oriel-select="owner_id"] input', 'Grace Hopper');

    $searches = bigIntegerCalls($page, '/oriel-projects/options/owner_id/');

    expect($searches)->not->toBeEmpty()
        ->and($searches[0]['url'])->toContain('/oriel-projects/options/owner_id/'.BIG_INTEGER_PROJECT.'?');

    $page->submit()
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Saved')
        ->assertPathIs('/oriel-projects/'.BIG_INTEGER_PROJECT.'/edit')
        ->assertNoJavaScriptErrors();

    $saves = array_values(array_filter(bigIntegerCalls($page, '/oriel-projects/'.BIG_INTEGER_PROJECT), static fn (array $call): bool => strtoupper($call['method']) !== 'GET'));

    expect($saves)->toHaveCount(1)
        // An Inertia visit writes a BigInt as a digit string, which the server reads as the key.
        ->and($saves[0]['body'])->toContain('"owner_id":"9223372036854775806"')
        ->and(Project::query()->findOrFail(BIG_INTEGER_PROJECT)->owner_id)->toBe(BIG_INTEGER_REVIEWER);
});

it('selects a row keyed past 2^53 and sends its key with every digit to a bulk action', function () {
    $page = withoutMotion(visit('/oriel-projects')->inLightMode());
    $page->script(BIG_INTEGER_PROBE_JS);

    $page->assertSee('Big')
        ->click('[data-slot="table-select-page"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '1 selected')
        ->click('Archive selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertSee('1 project archived')
        ->assertNoJavaScriptErrors();

    $archives = bigIntegerCalls($page, '/bulk-archive');

    expect($archives)->toHaveCount(1)
        ->and(json_decode((string) $archives[0]['body'], true)['records'] ?? null)->toBe([(string) BIG_INTEGER_PROJECT]);
});

it('parses an options answer as Inertia does when the host leaves preserve_big_integers off, a rounded key and no script error', function () {
    config(['inertia.preserve_big_integers' => false]);

    $page = withoutMotion(visit('/oriel-select-cells')->inLightMode());
    $page->script(BIG_INTEGER_PROBE_JS);

    $input = '[data-slot="table-edit-select-search"][aria-label="Owner for Big"]';

    $page->click($input)
        ->assertVisible('[role="option"]:has-text("Grace Hopper")')
        ->click('[role="option"]:has-text("Grace Hopper")')
        ->assertScript(BIG_INTEGER_CELL_ANSWERED, true)
        ->assertNoJavaScriptErrors();

    $edits = bigIntegerCalls($page, '/oriel-select-cells/'.BIG_INTEGER_PROJECT.'/cell');

    expect($edits)->toHaveCount(1)
        ->and(json_decode((string) $edits[0]['body'], true)['value'])->toBe('9223372036854776000')
        ->and(Project::query()->findOrFail(BIG_INTEGER_PROJECT)->owner_id)->toBe(BIG_INTEGER_OWNER);
});
