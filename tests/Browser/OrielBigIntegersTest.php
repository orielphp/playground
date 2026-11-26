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

/** @return list<array{method: string, url: string, body: ?string}> the requests whose url contains `$needle` */
function bigIntegerCalls(mixed $page, string $needle): array
{
    return array_values(array_filter(
        (array) ($page->script('window.__bigIntegerCalls') ?? []),
        static fn (array $call): bool => str_contains($call['url'], $needle),
    ));
}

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
