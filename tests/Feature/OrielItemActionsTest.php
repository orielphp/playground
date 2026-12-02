<?php

use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Actions\MountedItem;

/**
 * The handlers of /oriel-item-actions read the item a click came from and answer the rows a
 * list should hold. These run under Laravel's testing kernel, which exempts CSRF, so the
 * tokened path is proven live, never here.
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
        'members' => ['Send invite', 'Suspend', 'Move to top', 'Remove access'],
        'tags' => ['Shout'],
        'costs' => ['Double'],
        'blocks' => ['Pin to top'],
        'roster' => ['Copy', 'Drop', 'First'],
    ]);
});

/** Send invite's call: its closure runs on the page's call route with the form's state and the item's position (ADR-0172). */
function inviteCall(int $item, array $rows = []): TestResponse
{
    return test()->from('/oriel-item-actions')->post('/oriel-item-actions/_oriel/call/send-invite?item=1', ['_oriel_reactive' => [
        'form' => '/oriel-item-actions',
        'state' => ['members' => $rows === [] ? memberRows() : $rows],
        'call' => ['field' => 'members', 'item' => $item],
    ]]);
}

it('draws Send invite as a closure on the page\'s call route, posting the form\'s state', function (): void {
    $invite = findFirstNodeNamed(shopProps('/oriel-item-actions')['envelope']['schema'], 'repeater', 'members')['slots']['item-actions'][0];

    expect($invite['props'])->toMatchArray(['action' => '/oriel-item-actions/_oriel/call/send-invite?item=1', 'postsState' => true]);
});

it('invites a valid member, naming the address and the action\'s own subject', function (): void {
    inviteCall(0)
        ->assertRedirect('/oriel-item-actions')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Invite sent' && $n[0]['body'] === 'Welcome aboard: ada@example.test' && $n[0]['status'] === 'success');
});

it('paints an invalid member on its own item and no other', function (): void {
    inviteCall(2)->assertSessionHasErrors('members.2.email')->assertSessionDoesntHaveErrors('members.0.email')->assertSessionMissing('oriel::notifications');

    inviteCall(0)->assertSessionHasNoErrors();
});

/** Suspend's call: a confirmed closure on the call route that halts for the owner. */
function suspendCall(int $item): TestResponse
{
    return test()->from('/oriel-item-actions')->post('/oriel-item-actions/_oriel/call/suspend?item=1', ['_oriel_reactive' => [
        'form' => '/oriel-item-actions',
        'state' => ['members' => memberRows()],
        'call' => ['field' => 'members', 'item' => $item],
    ]]);
}

it('draws Suspend as a confirmed closure on the page\'s call route', function (): void {
    $suspend = findFirstNodeNamed(shopProps('/oriel-item-actions')['envelope']['schema'], 'repeater', 'members')['slots']['item-actions'][1];

    expect($suspend['props'])->toMatchArray(['label' => 'Suspend', 'action' => '/oriel-item-actions/_oriel/call/suspend?item=1', 'postsState' => true, 'confirm' => true])
        ->and($suspend['props']['modal']['heading'] ?? null)->toBe('Suspend this member?');
});

it('halts Suspend for the owner, so the confirmation reopens with the reason', function (): void {
    suspendCall(0)
        ->assertRedirect('/oriel-item-actions')
        ->assertSessionHas('oriel::halted', true)
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'The owner cannot be suspended' && $n[0]['status'] === 'danger');
});

it('suspends a member who is not the owner, with no halt', function (): void {
    suspendCall(1)
        ->assertRedirect('/oriel-item-actions')
        ->assertSessionMissing('oriel::halted')
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Suspended' && $n[0]['body'] === 'grace@example.test' && $n[0]['status'] === 'success');
});

it('answers 404 for an item that is not there, another list or no item, and runs nothing', function (): void {
    // The action's one effect is a flashed notification, so a 404 answered after the closure ran would leave one behind.
    inviteCall(9)->assertNotFound()->assertSessionMissing('oriel::notifications');
    $this->post('/oriel-item-actions/_oriel/call/send-invite?item=1', ['_oriel_reactive' => ['form' => '/oriel-item-actions', 'state' => ['tags' => ['a']], 'call' => ['field' => 'tags', 'item' => 0]]])->assertNotFound()->assertSessionMissing('oriel::notifications');
    $this->post('/oriel-item-actions/_oriel/call/send-invite?item=1')->assertNotFound()->assertSessionMissing('oriel::notifications');
    $this->get('/oriel-item-actions/_oriel/call/send-invite?item=1')->assertMethodNotAllowed();
    $this->post('/oriel-item-actions/invite')->assertNotFound()->assertSessionMissing('oriel::notifications');
});

it('refuses the call without a CSRF token once the middleware is really running', function (): void {
    enforceCsrf();

    inviteCall(0)->assertStatus(419)->assertSessionMissing('oriel::notifications');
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

// The roster is addable(false) and deletable(false), and its handlers answer through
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
