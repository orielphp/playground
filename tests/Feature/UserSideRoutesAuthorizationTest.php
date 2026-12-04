<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;

// The users page's mutations are plain app routes beside UserResource, whose routes() registers only the index. They ask the resource's `viewAny` first, as ADR-0155 asks it of the routes routes() registers: a reader the policy refuses answers 403 and nothing is written. The positive control beside each refusal is the same request for a reader the policy allows, which passes the gate.

/** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> */
function userSideRoutes(): array
{
    return [
        'create' => ['post', '/oriel-users', ['name' => 'Una User', 'email' => 'una.user@example.com', 'role' => 'member']],
        'edit prefill' => ['get', '/oriel-users/{user}', []],
        'update' => ['put', '/oriel-users/{user}', ['name' => 'Renamed User', 'email' => 'renamed.user@example.com', 'role' => 'member']],
        'remind' => ['post', '/oriel-users/{user}/remind', []],
        'deactivate' => ['post', '/oriel-users/{user}/deactivate', []],
        'bulk deactivate' => ['post', '/oriel-users/bulk-deactivate', ['mode' => 'all']],
        'bulk change role' => ['post', '/oriel-users/bulk-change-role', ['mode' => 'all', 'role' => 'admin']],
        'bulk change role prefill' => ['get', '/oriel-users/bulk-change-role/prefill', ['mode' => 'all']],
    ];
}

/** @param  array<string, mixed>  $body */
function userSideRequest(mixed $test, string $method, string $url, array $body, User $target): TestResponse
{
    return $test->json($method, str_replace('{user}', (string) $target->id, $url), $body);
}

it('answers 403 on every user mutation route for a reader viewAny refuses, and writes nothing', function (string $method, string $url, array $body) {
    $this->actingAs(User::factory()->create());
    $target = User::factory()->create(['demo' => true, 'role' => 'member']);
    $before = User::query()->orderBy('id')->get(['id', 'name', 'email', 'role'])->toArray();
    Gate::before(fn (User $user, string $check): ?bool => $check === 'viewAny' ? false : null);

    userSideRequest($this, $method, $url, $body, $target)->assertForbidden();

    expect(User::query()->orderBy('id')->get(['id', 'name', 'email', 'role'])->toArray())->toBe($before);
})->with(userSideRoutes());

it('lets a reader the policies allow through the gate on every user mutation route, the positive control', function (string $method, string $url, array $body) {
    $this->actingAs(User::factory()->create());
    $target = User::factory()->create(['demo' => true, 'role' => 'member']);
    Gate::before(fn (): bool => true);

    expect(userSideRequest($this, $method, $url, $body, $target)->status())->not->toBe(403);
})->with(userSideRoutes());
