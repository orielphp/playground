<?php

use Inertia\Testing\AssertableInertia;

/**
 * Every 'action' node in the tree, in document order.
 *
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function actionNodesIn(array $node): array
{
    $found = ($node['type'] ?? null) === 'action' ? [$node] : [];

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = [...$found, ...actionNodesIn($child)];
        }
    }

    return $found;
}

it('renders the actions envelope with both action nodes', function () {
    $this->get(route('oriel-actions'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielActions')
            ->where('envelope.protocol', 1)
            ->where('envelope.schema.type', 'stack')
            ->where('envelope.schema', function ($schema) {
                $actions = actionNodesIn(json_decode(json_encode($schema), associative: true));

                expect($actions)->toHaveCount(3);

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
                expect($actions[2]['props']['confirm'])->toMatchArray([
                    'heading' => 'Reset demo data?',
                    'submitLabel' => 'Reset',
                    'cancelLabel' => 'Keep data',
                ]);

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
