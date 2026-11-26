<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Team;
use App\Models\User;

// The playground's two searchable resources answering the palette's endpoint. The client half
// (one debounced request, the grid, the keyboard model, the action cells) is the renderer's
// tests/global-search.test.ts; this is what the server sends it.

beforeEach(function () {
    $team = Team::factory()->create(['name' => 'Platform']);

    User::factory()->create(['name' => 'Novaline Reyes', 'email' => 'novaline@example.com', 'role' => 'admin', 'team_id' => $team->id]);
    User::factory()->create(['name' => 'Unrelated Person', 'email' => 'nobody@example.com', 'role' => 'member', 'team_id' => $team->id]);
    Project::factory()->create(['name' => 'Novaline Rollout', 'archived_at' => null]);
    Project::factory()->create(['name' => 'Novaline Archive', 'archived_at' => now()]);
});

function globalSearchGroups(string $term): array
{
    return test()->getJson('/oriel/search?search='.urlencode($term))->assertOk()->json('groups') ?? [];
}

it('groups per resource, with details only where the resource declares them', function () {
    $groups = collect(globalSearchGroups('Novaline'))->keyBy('label');

    expect($groups->keys()->all())->toBe(['projects', 'users'])
        ->and($groups['users']['results'][0]['details'])->toBe(['Team' => 'Platform', 'Role' => 'admin'])
        ->and($groups['projects']['results'][0])->not->toHaveKey('details');
});

it('points a user result at the app own show route', function () {
    $user = User::where('name', 'Novaline Reyes')->sole();

    $users = collect(globalSearchGroups('Novaline Reyes'))->firstWhere('label', 'users');

    expect($users['results'][0]['url'])->toBe("/oriel-users/{$user->id}");
});

it('excludes the archived project, and finds the same record once it is unarchived', function () {
    $titles = fn (): array => collect(globalSearchGroups('Novaline'))->firstWhere('label', 'projects')['results'];

    expect(array_column($titles(), 'title'))->toBe(['Novaline Rollout']);

    Project::where('name', 'Novaline Archive')->update(['archived_at' => null]);

    expect(array_column($titles(), 'title'))->toContain('Novaline Archive', 'Novaline Rollout');
});

it('answers a term that matches nothing with no groups', function () {
    expect(globalSearchGroups('zzzznothing'))->toBe([]);
});

it('gives a project an edit link that is not its own url and an archive action, and a user none', function () {
    $groups = collect(globalSearchGroups('Novaline'))->keyBy('label');
    $project = $groups['projects']['results'][0];

    expect($project['actions'])->toHaveCount(2)
        ->and($project['actions'][0])->toMatchArray(['label' => 'Edit', 'url' => $project['url'].'/edit'])
        ->and($project['actions'][1])->toMatchArray(['label' => 'Archive', 'action' => $project['url'].'/archive'])
        ->and($groups['users']['results'][0])->not->toHaveKey('actions');
});
