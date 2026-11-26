<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Team;
use App\Models\User;
use Oriel\Oriel\Page;

// The member's BelongsTo team over HTTP: the writes the PUT makes through the relation, and the
// note the page's re-evaluation draws once the team's name is cleared. The browser file keeps the
// request the client sends and the axe scans.

/** @return array{0: Team, 1: User, 2: User} */
function teamMembershipSeed(): array
{
    $team = Team::factory()->create(['name' => 'Platform']);
    $member = User::factory()->create(['name' => 'Ada Lovelace', 'team_id' => $team->id]);
    $colleague = User::factory()->create(['name' => 'Grace Hopper', 'team_id' => $team->id]);

    return [$team, $member, $colleague];
}

/** The page's re-evaluation of the membership form, encoded so drawn text is findable. */
function teamMembershipReEvaluate(array $state, string $updated): string
{
    $schema = test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->postJson('/oriel-team-membership/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => $state, 'updated' => $updated, Page::REACTIVE_FORM_KEY => '/oriel-team-membership'],
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);

    expect($schema)->toBeArray();

    return json_encode($schema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}

it('draws the leaving note once the team name is cleared, and not while it is filled', function () {
    teamMembershipSeed();

    $note = 'Saving now takes this member out of the team.';

    expect(teamMembershipReEvaluate(['name' => 'Ada Lovelace', 'team' => ['name' => '']], 'team.name'))->toContain($note)
        ->and(teamMembershipReEvaluate(['name' => 'Ada Lovelace', 'team' => ['name' => 'Platform']], 'team.name'))->not->toContain($note);
});

it('takes the member out of the team when its name is cleared, and keeps the team', function () {
    [$team, $member, $colleague] = teamMembershipSeed();

    $this->put('/oriel-team-membership', ['name' => 'Ada Lovelace', 'team' => ['name' => '']])
        ->assertRedirect('/oriel-team-membership')
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Membership saved' && $n[0]['status'] === 'success');

    expect($member->fresh()->team_id)->toBeNull()
        ->and($team->fresh())->not->toBeNull()
        ->and($colleague->fresh()->team_id)->toBe($team->id);
});

it('renames the shared team through the member', function () {
    [$team, $member, $colleague] = teamMembershipSeed();

    $this->put('/oriel-team-membership', ['name' => 'Ada Lovelace', 'team' => ['name' => 'Core platform']])
        ->assertRedirect('/oriel-team-membership');

    expect($team->fresh()->name)->toBe('Core platform')
        ->and($member->fresh()->team_id)->toBe($team->id)
        ->and($colleague->fresh()->team->name)->toBe('Core platform');
});
