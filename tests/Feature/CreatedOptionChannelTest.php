<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Results\CreatedOption;
use Oriel\Oriel\Results\UpdatedOption;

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

it('serves the flagship select with both option forms in their own slots', function () {
    // ADR-0053 D2b: the create form used to be the select node's children. Both
    // forms are now named slots, and the assertion covers both so a regression that
    // put either back into children fails here.
    $this->get(route('users.index'))
        ->assertInertia(function (AssertableInertia $page) {
            $envelope = $page->toArray()['props']['envelope'];
            $select = findCreateOptionSelect($envelope);

            expect($select)->not->toBeNull()
                ->and($select['props']['createOption']['url'])->toBe('/oriel-teams')
                ->and($select['props']['createOption']['heading'])->toBe('New team')
                ->and($select)->not->toHaveKey('children')
                ->and($select['slots']['create-option'][0]['props']['name'])->toBe('name')
                ->and($select['props']['editOption']['url'])->toBe('/oriel-teams/{key}')
                ->and($select['props']['editOption']['heading'])->toBe('Rename team')
                ->and($select['props']['editOption']['submitLabel'])->toBe('Save')
                ->and($select['slots']['edit-option'][0]['props']['name'])->toBe('name');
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

// ---------------------------------------------------------------------------
// ADR-0053 D2: the EDIT half, server side. One url and two verbs, which is what
// the field's editOptionUrl('/oriel-teams/{key}') describes.
// ---------------------------------------------------------------------------

it('answers the modal prefill GET with the option values, FLAT and keyed by field name', function () {
    // The shape is the one the prefill seam already speaks, which is what the row
    // action's own prefill returns: field values at the top level, not wrapped. The
    // first version of this wrapped them in `data` and this test asserted the wrap,
    // so both were wrong together and only the browser layer disagreed.
    $team = Team::create(['name' => 'Platform']);

    $this->get("/oriel-teams/{$team->getKey()}")
        ->assertOk()
        ->assertExactJson(['name' => 'Platform']);
});

it('updates, flashes the pair against the token, and redirects back', function () {
    $team = Team::create(['name' => 'Platform']);

    $this->from('/oriel-users')->post("/oriel-teams/{$team->getKey()}", [
        UpdatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Platform renamed',
    ])->assertRedirect('/oriel-users');

    expect($team->refresh()->name)->toBe('Platform renamed')
        ->and(session()->get(UpdatedOption::FLASH_KEY))->toBe([[
            'token' => 'tok-abcdef12',
            'value' => $team->getKey(),
            'label' => 'Platform renamed',
        ]]);
});

it('keeps the KEY across an edit, so the parent form still posts the same team', function () {
    // v5's semantics, and the reason UpdatedOption exists rather than a second
    // CreatedOption: the label changed and the selection did not.
    $team = Team::create(['name' => 'Platform']);

    $this->post("/oriel-teams/{$team->getKey()}", [
        UpdatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Platform renamed',
    ]);

    expect(session()->get(UpdatedOption::FLASH_KEY)[0]['value'])->toBe($team->getKey())
        ->and(Team::query()->count())->toBe(1);
});

it('updates nothing when the edit form is invalid, and keeps the modal open by redirecting back', function () {
    $team = Team::create(['name' => 'Platform']);

    $this->from('/oriel-users')->post("/oriel-teams/{$team->getKey()}", [
        UpdatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'x',
    ])->assertRedirect('/oriel-users')->assertSessionHasErrors('name');

    expect($team->refresh()->name)->toBe('Platform')
        ->and(session()->get(UpdatedOption::FLASH_KEY, []))->toBe([]);
});

it('carries the edited pair on its OWN share key, never on the created one', function () {
    $team = Team::create(['name' => 'Platform']);

    $this->post("/oriel-teams/{$team->getKey()}", [
        UpdatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Platform renamed',
    ]);

    $this->get(route('users.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('oriel.updatedOptions', [[
            'token' => 'tok-abcdef12',
            'value' => $team->getKey(),
            'label' => 'Platform renamed',
        ]])
        ->where('oriel.createdOptions', []));
});

it('never lets the plumbing token reach the model on an update either', function () {
    $team = Team::create(['name' => 'Platform']);

    $this->post("/oriel-teams/{$team->getKey()}", [
        UpdatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Platform renamed',
    ]);

    expect($team->refresh()->getAttributes())->not->toHaveKey(UpdatedOption::TOKEN_KEY);
});

it('edits a person from the page-level project form, on the same two-verb url', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    $this->get("/oriel-projects-owners/{$user->getKey()}")
        ->assertExactJson(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    $this->from(route('projects.create'))->post("/oriel-projects-owners/{$user->getKey()}", [
        UpdatedOption::TOKEN_KEY => 'tok-abcdef12',
        'name' => 'Ada L. Byron',
        'email' => 'ada@example.com',
    ])->assertRedirect(route('projects.create'));

    expect($user->refresh()->name)->toBe('Ada L. Byron')
        ->and(session()->get(UpdatedOption::FLASH_KEY)[0]['label'])->toBe('Ada L. Byron');
});
