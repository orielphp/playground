<?php

use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/** The create-option chrome of the named select on a page, as the wire carries it. */
function createOptionGateChrome(string $url, string $field): array
{
    $props = [];
    test()->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    $find = function (array $node) use (&$find, $field): ?array {
        if (($node['type'] ?? null) === 'select' && ($node['props']['name'] ?? null) === $field) {
            return $node['props']['createOption'];
        }

        foreach ($node as $child) {
            if (is_array($child) && ($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };

    return $find($props);
}

it('offers create another only on a multiple select, never on a single-value one', function () {
    Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member']);

    expect(createOptionGateChrome('/oriel-users', 'team_id'))->not->toHaveKey('createAnotherLabel')
        ->and(createOptionGateChrome('/oriel-form', 'label_ids')['createAnotherLabel'])->toBeString()->not->toBeEmpty();
});
