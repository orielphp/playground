<?php

use Inertia\Testing\AssertableInertia;

/**
 * Every standalone 'action' node in the tree, in document order. Grouped
 * actions are left out: they are asserted through their action-group node, so
 * the walk does not descend into a group's subtree.
 *
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function actionNodesIn(array $node): array
{
    if (($node['type'] ?? null) === 'action-group') {
        return [];
    }

    $found = ($node['type'] ?? null) === 'action' ? [$node] : [];

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = [...$found, ...actionNodesIn($child)];
        }
    }

    return $found;
}

/**
 * Every 'action-group' node in the tree, in document order (a top-level group
 * before its nested section).
 *
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function actionGroupNodesIn(array $node): array
{
    $found = ($node['type'] ?? null) === 'action-group' ? [$node] : [];

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = [...$found, ...actionGroupNodesIn($child)];
        }
    }

    return $found;
}

it('renders the actions envelope with its standalone action nodes', function () {
    $this->get(route('oriel-actions'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielActions')
            ->where('envelope.protocol', 1)
            ->where('envelope.schema.type', 'stack')
            ->where('envelope.schema', function ($schema) {
                $actions = actionNodesIn(json_decode(json_encode($schema), associative: true));

                expect($actions)->toHaveCount(4);

                expect($actions[0]['props'])
                    ->toMatchArray([
                        'label' => 'Send test notification',
                        'action' => '/oriel-actions/notify',
                    ])
                    ->not->toHaveKey('confirm')
                    ->not->toHaveKey('color');

                expect($actions[1]['props'])
                    ->toMatchArray([
                        'label' => 'Send info notification',
                        'action' => '/oriel-actions/info',
                        'color' => 'success',
                    ])
                    ->not->toHaveKey('confirm');

                expect($actions[2]['props'])
                    ->toMatchArray([
                        'label' => 'Reset demo data',
                        'action' => '/oriel-actions/reset',
                        'color' => 'danger',
                    ]);
                expect($actions[2]['props']['modal'])->toMatchArray([
                    'heading' => 'Reset demo data?',
                    'submitLabel' => 'Reset',
                    'cancelLabel' => 'Keep data',
                ]);
                expect($actions[2]['props']['confirm'])->toBeTrue();

                // The chain demo's plain trigger (ADR-0018 D6). It opens the
                // first modal through a server effect, so it carries no modal
                // chrome of its own on the page node.
                expect($actions[3]['props'])
                    ->toMatchArray([
                        'label' => 'Start the three-step setup',
                        'action' => '/oriel-actions/chain/start',
                    ])
                    ->not->toHaveKey('confirm')
                    ->not->toHaveKey('color')
                    ->not->toHaveKey('modal');

                return true;
            }),
        );
});

it('omits the standalone Reset demo data action when its config flag is disabled (ADR-0017 D3)', function () {
    config(['playground.enable_reset_demo_data' => false]);

    $this->get(route('oriel-actions'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $actions = actionNodesIn(json_decode(json_encode($schema), associative: true));

                // The notify, info, and chain-start actions remain; the
                // visible() closure resolved false and omitted the reset
                // action's entire node, not just a prop on it.
                expect($actions)->toHaveCount(3)
                    ->and(array_column(array_column($actions, 'props'), 'label'))
                    ->toBe(['Send test notification', 'Send info notification', 'Start the three-step setup']);

                return true;
            }),
        );
});

it('keeps the standalone Reset demo data action when its config flag is enabled (ADR-0017 D3)', function () {
    config(['playground.enable_reset_demo_data' => true]);

    $this->get(route('oriel-actions'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $actions = actionNodesIn(json_decode(json_encode($schema), associative: true));

                expect($actions)->toHaveCount(4)
                    ->and($actions[2]['props']['label'])->toBe('Reset demo data')
                    ->and($actions[3]['props']['label'])->toBe('Start the three-step setup');

                return true;
            }),
        );
});

it('renders a standalone page-level action group proving non-table usage', function () {
    $this->get(route('oriel-actions'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $groups = actionGroupNodesIn(json_decode(json_encode($schema), associative: true));

                // The top-level "More actions" trigger group and its one section.
                expect($groups)->toHaveCount(2);

                $group = $groups[0];

                expect($group['props']['label'])->toBe('More actions')
                    ->and($group['props']['translations']['openMenu'])->toBe('Open menu')
                    ->and($group['children'])->toHaveCount(2)
                    ->and($group['children'][0]['props'])->toMatchArray([
                        'label' => 'Send test notification',
                        'action' => '/oriel-actions/notify',
                    ])
                    ->and($group['children'][1]['type'])->toBe('action-group')
                    ->and($group['children'][1]['props']['label'])->toBe('Danger zone');

                $reset = $group['children'][1]['children'][0];

                expect($reset['props']['color'])->toBe('danger')
                    ->and($reset['props'])->toHaveKey('confirm');

                return true;
            }),
        );
});

it('flashes a success notification and redirects from the notify action', function () {
    $this->from(route('oriel-actions'))
        ->post(route('oriel-actions.notify'))
        ->assertRedirect(route('oriel-actions'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return count($notifications) === 1
                && $notifications[0]['title'] === 'Test notification sent'
                && $notifications[0]['status'] === 'success';
        });
});

it('flashes an info notification and redirects from the info action', function () {
    $this->from(route('oriel-actions'))
        ->post(route('oriel-actions.info'))
        ->assertRedirect(route('oriel-actions'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return count($notifications) === 1
                && $notifications[0]['title'] === 'Heads up'
                && $notifications[0]['status'] === 'info';
        });
});

it('flashes a warning notification and redirects from the reset action', function () {
    $this->from(route('oriel-actions'))
        ->post(route('oriel-actions.reset'))
        ->assertRedirect(route('oriel-actions'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return count($notifications) === 1
                && $notifications[0]['title'] === 'Demo data reset'
                && $notifications[0]['status'] === 'warning';
        });
});

it('auto-shares the flashed notification to Inertia after an action', function () {
    $this->from(route('oriel-actions'))->post(route('oriel-actions.notify'));

    $this->get(route('oriel-actions'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('oriel.notifications', 1)
            ->where('oriel.notifications.0.title', 'Test notification sent')
            ->where('oriel.notifications.0.status', 'success'));
});
