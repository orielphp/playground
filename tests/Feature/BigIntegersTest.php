<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;

// Inertia's `preserve_big_integers` on, with record keys past 2^53: 2^53 + 1, which a JavaScript
// Number rounds to 2^53, and PHP_INT_MAX - 1. What the page puts on the wire, what the options
// route answers, and what the server makes of each spelling of a key the client can send back.

const BIG_OWNER = 9007199254740993;
const BIG_REVIEWER = 9223372036854775806;
const BIG_PROJECT = 9007199254740995;
// The Number a client without BigInt support holds for BIG_PROJECT.
const BIG_PROJECT_ROUNDED = 9007199254740996;

beforeEach(function (): void {
    config(['inertia.preserve_big_integers' => true]);

    User::factory()->create(['id' => BIG_OWNER, 'name' => 'Ada Lovelace']);
    User::factory()->create(['id' => BIG_REVIEWER, 'name' => 'Grace Hopper']);
    Project::factory()->create(['id' => BIG_PROJECT, 'name' => 'Big', 'status' => 'active', 'budget' => 1000, 'owner_id' => BIG_OWNER, 'reviewer_id' => null]);
});

function bigIntegerPage(string $url): string
{
    return test()->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request())])
        ->assertOk()
        ->getContent();
}

/** A raw JSON body, so a number past 2^53 reaches PHP as the client wrote it. */
function bigIntegerPatch(string $url, string $json): TestResponse
{
    return test()->call('PATCH', $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $json);
}

it('marks a key past 2^53 in an Oriel page and keeps the row key the string the table casts it to', function (): void {
    $page = bigIntegerPage('/oriel-select-cells');

    expect($page)->toContain('"preserveBigIntegers":true')
        ->and($page)->toContain('{"$bigint":"9007199254740993"}')
        ->and($page)->toContain('"_key":"9007199254740995"')
        ->and($page)->not->toContain('9007199254740993,')
        ->and($page)->not->toContain('"_key":{"$bigint"');
});

it('answers the options route for a record past 2^53 with every digit, and 404s a forged or rounded one', function (): void {
    $answer = $this->getJson('/oriel-projects/options/owner_id/'.BIG_PROJECT.'?search=')->assertOk();

    // The options route is a plain JSON response, which Inertia does not encode: the key is a
    // JSON number with every digit, and the renderer's seam reads it as a BigInt.
    expect($answer->getContent())->toContain('"value":9007199254740993')
        ->and($answer->getContent())->toContain('"value":9223372036854775806');

    $this->getJson('/oriel-projects/options/owner_id/9007199254740997?search=')->assertNotFound();
    $this->getJson('/oriel-projects/options/owner_id/'.BIG_PROJECT_ROUNDED.'?search=')->assertNotFound();
});

it('reads a key past 2^53 sent back as a JSON number as the exact int, and as a digit string the same', function (string $value): void {
    bigIntegerPatch('/oriel-select-cells/'.BIG_PROJECT.'/cell', '{"key":"9007199254740995","column":"reviewer_id","value":'.$value.'}')
        ->assertOk();

    expect(Project::query()->findOrFail(BIG_PROJECT)->reviewer_id)->toBe(BIG_REVIEWER);
})->with([
    'a JSON number, as the non-visit seam sends it' => ['9223372036854775806'],
    'a digit string, as a cell control and an Inertia visit send it' => ['"9223372036854775806"'],
]);

it('decodes the JSON number to a PHP int, never a float', function (): void {
    $request = Request::create('/', 'PATCH', server: ['CONTENT_TYPE' => 'application/json'], content: '{"value":9007199254740993,"max":9223372036854775806}');

    expect($request->input('value'))->toBe(BIG_OWNER)
        ->and($request->input('max'))->toBe(BIG_REVIEWER);
});

it('refuses the rounded key a client without BigInt support would send', function (): void {
    bigIntegerPatch('/oriel-select-cells/'.BIG_PROJECT.'/cell', '{"key":"9007199254740995","column":"owner_id","value":9007199254740992}')
        ->assertUnprocessable();

    expect(Project::query()->findOrFail(BIG_PROJECT)->owner_id)->toBe(BIG_OWNER);
});

it('resolves a bulk selection keyed past 2^53 to that one row, and refuses the rounded key', function (): void {
    $this->from('/oriel-projects')
        ->post('/oriel-projects/bulk-archive', ['mode' => 'explicit', 'records' => [(string) BIG_PROJECT]])
        ->assertRedirect('/oriel-projects')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => str_starts_with((string) $n[0]['body'], '1 project archived'));

    $this->from('/oriel-projects')
        ->post('/oriel-projects/bulk-archive', ['mode' => 'explicit', 'records' => [(string) BIG_PROJECT_ROUNDED]])
        ->assertSessionHasErrors('records.0');
});
