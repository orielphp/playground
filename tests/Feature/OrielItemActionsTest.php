<?php

use Oriel\Oriel\Actions\MountedItem;

/**
 * ADR-0119 through the application: the handlers of /oriel-item-actions read the item a click came
 * from and answer the rows a list should hold. These run under Laravel's testing kernel, which
 * exempts CSRF, so the tokened path is proven live (rule 6), never here.
 *
 * @param  list<mixed>  $rows
 * @return array{_oriel_item: array{field: string, index: int, state: list<mixed>}}
 */
function itemBody(string $field, int $index, array $rows): array
{
    return [MountedItem::REQUEST_KEY => ['field' => $field, 'index' => $index, 'state' => $rows]];
}

function memberRows(): array
{
    return [
        ['email' => 'ada@example.test', 'role' => 'Owner'],
        ['email' => 'grace@example.test', 'role' => 'Editor'],
        ['email' => 'not-an-email', 'role' => 'Guest'],
    ];
}

it('serves the item actions in the slot of each list', function (): void {
    $schema = null;

    $this->get('/oriel-item-actions')->assertOk()->assertInertia(function ($page) use (&$schema): void {
        $schema = $page->toArray()['props']['envelope']['schema'];
    });

    $lists = [];
    $walk = function (array $node) use (&$walk, &$lists): void {
        if (isset($node['slots']['item-actions'])) {
            $lists[$node['props']['name']] = array_column(array_column($node['slots']['item-actions'], 'props'), 'label');
        }

        foreach ([...($node['children'] ?? []), ...array_merge(...array_values($node['slots'] ?? []))] as $child) {
            $walk($child);
        }
    };
    $walk($schema);

    expect($lists)->toBe([
        'members' => ['Send invite', 'Move to top', 'Remove access'],
        'tags' => ['Shout'],
        'costs' => ['Double'],
        'blocks' => ['Pin to top'],
        'roster' => ['Copy', 'Drop', 'First'],
    ]);
});

it('invites a valid member, naming the address, and reads the sealed subject', function (): void {
    $seal = null;

    $this->get('/oriel-item-actions')->assertOk()->assertInertia(function ($page) use (&$seal): void {
        $members = $page->toArray()['props']['envelope']['schema'];
        $find = function (array $node) use (&$find) {
            if (($node['props']['name'] ?? null) === 'members') {
                return $node;
            }

            foreach ([...($node['children'] ?? []), ...array_merge(...array_values($node['slots'] ?? []))] as $child) {
                if (($found = $find($child)) !== null) {
                    return $found;
                }
            }

            return null;
        };
        $seal = $find($members)['slots']['item-actions'][0]['props']['arguments'];
    });

    $this->postJson('/oriel-item-actions/invite', [...itemBody('members', 0, memberRows()), '_oriel_arguments' => $seal])
        ->assertOk()
        ->assertJsonPath('oriel.notifications.0.body', 'Welcome aboard: ada@example.test')
        ->assertJsonMissingPath('state');
});

it('paints an invalid member on its own item and no other', function (): void {
    $this->postJson('/oriel-item-actions/invite', itemBody('members', 2, memberRows()))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('members.2.email')
        ->assertJsonMissingValidationErrors(['members.0.email']);

    $this->postJson('/oriel-item-actions/invite', itemBody('members', 0, memberRows()))->assertOk();
});

it('refuses a request that names another list, a row that is not there or no item', function (): void {
    $this->postJson('/oriel-item-actions/invite', itemBody('tags', 0, ['a']))->assertUnprocessable()->assertJsonValidationErrorFor(MountedItem::REQUEST_KEY);
    $this->postJson('/oriel-item-actions/invite', itemBody('members', 9, memberRows()))->assertUnprocessable()->assertJsonValidationErrorFor(MountedItem::REQUEST_KEY);
    $this->postJson('/oriel-item-actions/invite', [])->assertStatus(409);
});

it('answers the rows a list should hold', function (): void {
    $top = $this->postJson('/oriel-item-actions/top', itemBody('members', 1, memberRows()))->assertOk()->json('state.members');
    $revoked = $this->postJson('/oriel-item-actions/revoke', itemBody('members', 0, memberRows()))->assertOk()->json('state.members');
    $shouted = $this->postJson('/oriel-item-actions/shout', itemBody('tags', 1, ['alpha', 'beta', 'gamma']))->assertOk()->json('state.tags');
    $doubled = $this->postJson('/oriel-item-actions/double', itemBody('costs', 0, [['item' => 'Venue', 'amount' => '1200'], ['item' => 'Catering', 'amount' => '800']]))->assertOk()->json('state.costs');
    $pinned = $this->postJson('/oriel-item-actions/pin', itemBody('blocks', 1, [['type' => 'note', 'data' => ['text' => 'One']], ['type' => 'note', 'data' => ['text' => 'Two']]]))->assertOk()->json('state.blocks');

    expect(array_column($top, 'email'))->toBe(['grace@example.test', 'ada@example.test', 'not-an-email'])
        ->and(array_column($revoked, 'email'))->toBe(['grace@example.test', 'not-an-email'])
        ->and($shouted)->toBe(['alpha', 'BETA', 'gamma'])
        ->and(array_column($doubled, 'amount'))->toBe(['2400', '800'])
        ->and(array_column(array_column($pinned, 'data'), 'text'))->toBe(['Two', 'One']);
});

it('drops what the schema does not declare from the rows it answers', function (): void {
    $rows = [...memberRows(), ['email' => 'x@y.test', 'role' => 'Guest', 'stowaway' => 'yes']];

    $answered = $this->postJson('/oriel-item-actions/top', itemBody('members', 0, $rows))->assertOk()->json('state.members');

    expect(array_keys($answered[3]))->toBe(['email', 'role']);
});

it('stores nothing: the handlers write no row', function (): void {
    $before = DB::table('tasks')->count() + DB::table('projects')->count();

    $this->postJson('/oriel-item-actions/revoke', itemBody('members', 0, memberRows()))->assertOk();

    expect(DB::table('tasks')->count() + DB::table('projects')->count())->toBe($before);
});

// ADR-0120: the roster is addable(false) and deletable(false), and its handlers answer through
// fillState(), which holds both flags. The Accept header is what the renderer sends; without it
// Laravel answers a refusal with a redirect.
function rosterRows(): array
{
    return [['name' => 'Ada'], ['name' => 'Grace']];
}

it('refuses a roster answer that adds an item, naming the field, and keeps the roster', function (): void {
    $this->postJson('/oriel-item-actions/roster-copy', itemBody('roster', 0, rosterRows()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['roster'])
        ->assertJsonPath('errors.roster.0', __('oriel::actions.item_not_addable'));
});

it('refuses a roster answer that removes an item, naming the field', function (): void {
    $this->postJson('/oriel-item-actions/roster-drop', itemBody('roster', 1, rosterRows()))
        ->assertUnprocessable()
        ->assertJsonPath('errors.roster.0', __('oriel::actions.item_not_deletable'));
});

it('answers a roster move, which neither flag forbids', function (): void {
    $this->postJson('/oriel-item-actions/roster-first', itemBody('roster', 1, rosterRows()))
        ->assertOk()
        ->assertJsonPath('state.roster', [['name' => 'Grace'], ['name' => 'Ada']]);
});
