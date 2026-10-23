<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;

// A Fieldset bound to the member's BelongsTo team. The team's field is posted nested under its
// path, because Laravel's validator cannot reach a flat dotted key. The rest is read back from the
// database, which is where a relation write lands.
//
// The CSRF-bearing PUT cannot be proven by either Pest layer, so it is clicked live on the Yerd
// site.

const TMS_PROBE_JS = <<<'JS'
    window.__tms = [];
    if (!window.__tmsProbe) {
        window.__tmsProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            const entry = { method: String(method).toUpperCase(), url: String(url), body: null };
            this.__tms = entry;
            this.addEventListener('loadend', () => { entry.done = true; });
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__tms) {
                this.__tms.body = typeof body === 'string' ? body : null;
                window.__tms.push(this.__tms);
            }
            return send.call(this, body);
        };
    }
JS;

function tmsInput(mixed $page, string $label): string
{
    $id = $page->script('(() => { const l = Array.from(document.querySelectorAll("label")).find((el) => el.textContent.replace(/\*/g, "").trim() === '.json_encode($label).'); return l ? l.htmlFor : null; })()');

    return '[id="'.$id.'"]';
}

/** @return array<string, mixed> */
function tmsLastPut(mixed $page): array
{
    $puts = array_values(array_filter(
        array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__tms')),
        static fn (array $request): bool => $request['method'] === 'PUT',
    ));

    return (array) json_decode((string) end($puts)['body'], true);
}

it('fills the team from the member, and renames it through the member\'s relation', function () {
    $team = Team::factory()->create(['name' => 'Platform']);
    $member = User::factory()->create(['name' => 'Ada Lovelace', 'team_id' => $team->id]);
    $colleague = User::factory()->create(['name' => 'Grace Hopper', 'team_id' => $team->id]);

    $page = withoutMotion(visit('/oriel-team-membership')->inLightMode())->assertSee('Team membership');
    $page->script(TMS_PROBE_JS);

    expect($page->script('document.querySelector(\''.tmsInput($page, 'Team name').'\').value'))->toBe('Platform');

    $page->fill(tmsInput($page, 'Team name'), 'Core platform');
    $page->click('button[type="submit"] >> text=Save membership')->assertSee('Membership saved');

    // Nested under the relation's path, the member's own field beside it.
    expect(tmsLastPut($page))->toMatchArray(['name' => 'Ada Lovelace', 'team' => ['name' => 'Core platform']])
        ->and($team->fresh()->name)->toBe('Core platform')
        ->and($member->fresh()->team_id)->toBe($team->id)
        // Shared: the colleague's team was renamed too, which the page says.
        ->and($colleague->fresh()->team->name)->toBe('Core platform');

    $page->assertNoAccessibilityIssues();
});

// After a successful submit Inertia rebuilds its defaults from the nested body, so a second save
// must still post `team`, or the rename back is silently dropped while the page says "Membership
// saved".
it('renames the team again on a second save from the same page', function () {
    $team = Team::factory()->create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Ada Lovelace', 'team_id' => $team->id]);

    $page = withoutMotion(visit('/oriel-team-membership')->inLightMode())->assertSee('Team membership');
    $page->script(TMS_PROBE_JS);

    $page->fill(tmsInput($page, 'Team name'), 'Core platform');
    $page->click('button[type="submit"] >> text=Save membership')->assertSee('Membership saved');

    expect($team->fresh()->name)->toBe('Core platform');

    $page->fill(tmsInput($page, 'Team name'), 'Platform');
    $page->click('button[type="submit"] >> text=Save membership');

    // The request first: the second PUT itself carries the team, and once it is answered the row
    // can be read back.
    $page->assertScript("window.__tms.filter((r) => r.method === 'PUT' && r.done === true).length", 2);

    expect(tmsLastPut($page))->toMatchArray(['name' => 'Ada Lovelace', 'team' => ['name' => 'Platform']])
        ->and($team->fresh()->name)->toBe('Platform');
});

it('takes the member out of the team when its name is cleared, and keeps the team', function () {
    $team = Team::factory()->create(['name' => 'Platform']);
    $member = User::factory()->create(['name' => 'Ada Lovelace', 'team_id' => $team->id]);
    $colleague = User::factory()->create(['name' => 'Grace Hopper', 'team_id' => $team->id]);

    $page = withoutMotion(visit('/oriel-team-membership')->inLightMode())->assertSee('Team membership')
        ->assertDontSee('Saving now takes this member out of the team.');

    // A relative $get inside the relation container reads the TEAM's name: the
    // note appears once the reader has cleared it and left the field.
    $page->fill(tmsInput($page, 'Team name'), '');
    $page->click('text=Member name');
    $page->assertSee('Saving now takes this member out of the team.');

    $page->click('button[type="submit"] >> text=Save membership')->assertSee('Membership saved');

    // Dissociate: the member leaves; the team and the colleague in it stay.
    expect($member->fresh()->team_id)->toBeNull()
        ->and($team->fresh())->not->toBeNull()
        ->and($colleague->fresh()->team_id)->toBe($team->id);

    // The positive control of the suppression above: the form redraws the member
    // with no team, its field empty.
    expect($page->script('document.querySelector(\''.tmsInput($page, 'Team name').'\').value'))->toBe('');
});

it('creates a team for a member who has none, the team first and then the member pointing at it', function () {
    $member = User::factory()->create(['name' => 'Ada Lovelace', 'team_id' => null]);

    $page = withoutMotion(visit('/oriel-team-membership')->inDarkMode())->assertSee('Team membership');

    $page->fill(tmsInput($page, 'Team name'), 'Compilers');
    $page->click('button[type="submit"] >> text=Save membership')->assertSee('Membership saved');

    $team = Team::query()->where('name', 'Compilers')->sole();

    expect($member->fresh()->team_id)->toBe($team->id);

    $page->assertNoAccessibilityIssues();
});

it('draws a refusal of the team\'s field beside it', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'team_id' => Team::factory()->create(['name' => 'Platform'])->id]);

    $page = withoutMotion(visit('/oriel-team-membership')->inLightMode())->assertSee('Team membership');

    $page->fill(tmsInput($page, 'Team name'), 'Everyone');
    $page->click('button[type="submit"] >> text=Save membership');

    // The message beside the field, the field marked invalid, and no notice for an error nothing
    // on the page can draw.
    $page->assertSee('The selected team name is invalid.');

    expect($page->script('document.querySelector(\''.tmsInput($page, 'Team name').'\').getAttribute("aria-invalid")'))->toBe('true')
        ->and($page->script('document.querySelectorAll(\'[data-slot="oriel-form-orphan-errors"]\').length'))->toBe(0)
        ->and(Team::query()->sole()->name)->toBe('Platform');

    $page->assertNoAccessibilityIssues();
});
