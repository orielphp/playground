<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Results\CreatedOption;

/**
 * ADR-0046 end to end on the server: the create-option route is an ordinary
 * app-owned route reached by an ordinary Inertia visit, and the only thing that
 * makes it a create-option route is the one CreatedOption line.
 */
it('creates nothing when the create form is invalid, and keeps the modal open by redirecting back', function () {
    $response = $this->from('/oriel-users')->post(route('oriel-teams.store'), [
        CreatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'x',
    ]);

    $response->assertRedirect('/oriel-users')->assertSessionHasErrors('name');

    expect(Team::query()->count())->toBe(0)
        ->and(session()->get(CreatedOption::FLASH_KEY, []))->toBe([]);
});

it('refuses a duplicate name through the route rather than through the select', function () {
    Team::create(['name' => 'Platform']);

    $this->from('/oriel-users')
        ->post(route('oriel-teams.store'), [CreatedOption::TOKEN_KEY => 'tok-abcdef12', 'name' => 'Platform'])
        ->assertSessionHasErrors('name');

    expect(Team::query()->count())->toBe(1);
});

it('creates, flashes the pair against the token, and redirects back', function () {
    $response = $this->from('/oriel-users')->post(route('oriel-teams.store'), [
        CreatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Reliability',
    ]);

    $response->assertRedirect('/oriel-users');

    $team = Team::query()->sole();

    expect(session()->get(CreatedOption::FLASH_KEY))->toBe([[
        'token' => 'tok-abcdef12',
        'value' => $team->getKey(),
        'label' => 'Reliability',
    ]]);
});

it('never lets the plumbing token reach the model', function () {
    $this->post(route('oriel-teams.store'), [
        CreatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Reliability',
    ]);

    expect(Team::query()->sole()->getAttributes())->not->toHaveKey(CreatedOption::TOKEN_KEY);
});

it('carries the pair on the shared bag of the response the redirect lands on', function () {
    $this->post(route('oriel-teams.store'), [
        CreatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Reliability',
    ]);

    $team = Team::query()->sole();

    $this->get(route('users.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('oriel.createdOptions', [[
            'token' => 'tok-abcdef12',
            'value' => $team->getKey(),
            'label' => 'Reliability',
        ]]));
});

it('is one-shot: a second response carries nothing', function () {
    $this->post(route('oriel-teams.store'), [
        CreatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Reliability',
    ]);

    $this->get(route('users.index'));

    $this->get(route('users.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('oriel.createdOptions', []));
});

it('rides a region-bearing page, outside any region envelope', function () {
    // The bag is Inertia::always(), so a page that decomposes into regions
    // carries the pair on the share rather than inside a region payload, and a
    // region partial cannot eat it (ADR-0035 N2a, ADR-0039 R4).
    $this->post(route('oriel-teams.store'), [
        CreatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Reliability',
    ]);

    $team = Team::query()->sole();
    $project = Project::factory()->create();

    $this->get("/oriel-projects/{$project->id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('regions')
        ->where('oriel.createdOptions', [[
            'token' => 'tok-abcdef12',
            'value' => $team->getKey(),
            'label' => 'Reliability',
        ]]));
});

it('serves the flagship select with its create form on the node children', function () {
    $this->get(route('users.index'))
        ->assertInertia(function (AssertableInertia $page) {
            $envelope = $page->toArray()['props']['envelope'];
            $select = findCreateOptionSelect($envelope);

            expect($select)->not->toBeNull()
                ->and($select['props']['createOption']['url'])->toBe('/oriel-teams')
                ->and($select['props']['createOption']['heading'])->toBe('New team')
                ->and($select['children'][0]['props']['name'])->toBe('name');
        });
});

it('creates a person from the page-level project form', function () {
    $response = $this->from(route('projects.create'))->post(route('oriel-projects.owners.store'), [
        CreatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Amara Okafor',
        'email' => 'amara@example.com',
    ]);

    $response->assertRedirect(route('projects.create'));

    $user = User::query()->where('email', 'amara@example.com')->sole();

    expect(session()->get(CreatedOption::FLASH_KEY))->toBe([[
        'token' => 'tok-abcdef12',
        'value' => $user->getKey(),
        'label' => 'Amara Okafor',
    ]]);
});

/**
 * Walks a serialized tree for the first select declaring a create form.
 *
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function findCreateOptionSelect(array $node): ?array
{
    if (($node['type'] ?? null) === 'select' && isset($node['props']['createOption'])) {
        return $node;
    }

    // The flagship select lives inside a row ACTION's schema, which serializes
    // into the table node's props rather than into any child list, so the walk
    // has to cover props too.
    foreach ($node as $value) {
        foreach (is_array($value) ? $value : [] as $candidate) {
            if (is_array($candidate) && ($found = findCreateOptionSelect($candidate)) !== null) {
                return $found;
            }
        }
    }

    return null;
}
