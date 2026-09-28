<?php

use Inertia\Inertia;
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
            ->component('OrielPage')
            ->where('envelope.protocol', 1)
            ->where('envelope.schema.type', 'stack')
            ->where('envelope.schema', function ($schema) {
                $actions = actionNodesIn(json_decode(json_encode($schema), associative: true));

                // Every standalone demo action on the page. Grouped actions are asserted through
                // their groups.
                expect($actions)->toHaveCount(29);

                expect($actions[1]['props'])
                    ->toMatchArray([
                        'label' => 'Send test notification',
                        'action' => '/oriel-actions/notify',
                    ])
                    ->not->toHaveKey('confirm')
                    ->not->toHaveKey('color');

                expect($actions[2]['props'])
                    ->toMatchArray([
                        'label' => 'Send info notification',
                        'action' => '/oriel-actions/info',
                        'color' => 'success',
                    ])
                    ->not->toHaveKey('confirm');

                expect($actions[3]['props'])
                    ->toMatchArray([
                        'label' => 'Reset demo data',
                        'action' => '/oriel-actions/reset',
                        'color' => 'danger',
                    ]);
                expect($actions[3]['props']['modal'])->toMatchArray([
                    'heading' => 'Reset demo data?',
                    'submitLabel' => 'Reset',
                    'cancelLabel' => 'Keep data',
                ]);
                expect($actions[3]['props']['confirm'])->toBeTrue();

                // The chain demo's plain trigger. It opens the first modal through a server
                // effect, so it carries no modal chrome of its own on the page node.
                expect($actions[27]['props'])
                    ->toMatchArray([
                        'label' => 'Start a chain that picks its own second step',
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

                // Everything but the reset action remains; the visible()
                // closure resolved false and omitted that action's entire node,
                // not just a prop on it.
                expect($actions)->toHaveCount(28)
                    ->and(array_column(array_column($actions, 'props'), 'label'))
                    ->toBe([
                        // The sticky row leads the page, so its own action is the first standalone
                        // one on it. Its label is its own rather than a copy, because this page
                        // pins several actions by name and a duplicate makes those selectors
                        // ambiguous.
                        'Notify from anywhere',
                        'Send test notification',
                        'Send info notification',
                        // The Arguments section: one action per channel, and the note with its
                        // second submit in the modal's footer.
                        'Notify by email',
                        'Notify by text message',
                        'New note',
                        'Save and add another',
                        'Notify with actions',
                        'Notify persistently with an icon',
                        'Notify twice under one id',
                        'Open a modal whose prefill expires',
                        'Open a modal whose prefill is throttled',
                        'Open a slide-over',
                        'Open a modal with its own body',
                        'Open a read-only modal',
                        'Open an undismissable modal',
                        'Save as draft',
                        'Open a modal with pinned chrome',
                        'Open a modal with no submit and no close button',
                        'Open a modal you can click through',
                        'Open a modal wearing author attributes',
                        'Send the sticky notice',
                        'Dismiss it from the server',
                        'Announce to the page',
                        'Edit the saved draft',
                        'Start the setup',
                        'Start a chain that picks its own second step',
                        'Start a chain that closes out at the end',
                    ]);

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

                expect($actions)->toHaveCount(29)
                    ->and($actions[3]['props']['label'])->toBe('Reset demo data')
                    ->and($actions[26]['props']['label'])->toBe('Start the setup');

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

// ---- the notification breadth on the wire ----

it('flashes a persistent notification carrying two action nodes', function () {
    $this->from(route('oriel-actions'))
        ->post(route('oriel-actions.notify-with-actions'))
        ->assertRedirect(route('oriel-actions'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            $payload = $notifications[0];
            $actions = $payload['actions'];

            // Persistence rides the duration field as the v5 sentinel.
            expect($payload['duration'])->toBe('persistent')
                ->and($payload['status'])->toBe('warning');

            // Each action is a real Action node, so the confirming one carries the same hoisted
            // modal chrome a row action would, and the toast's link default is stamped onto both.
            expect($actions)->toHaveCount(2)
                ->and($actions[0]['type'])->toBe('action')
                ->and($actions[0]['props'])->toMatchArray([
                    'label' => 'View projects',
                    'url' => '/oriel-projects',
                    'variant' => 'link',
                ])
                ->and($actions[1]['props'])->toMatchArray([
                    'label' => 'Undo',
                    'action' => '/oriel-actions/notify',
                    'color' => 'danger',
                    'confirm' => true,
                    'variant' => 'link',
                ])
                ->and($actions[1]['props']['modal'])->toMatchArray([
                    'heading' => 'Undo the archive?',
                    'submitLabel' => 'Undo it',
                    'cancelLabel' => 'Leave it archived',
                ]);

            return true;
        });
});

it('flashes a persistent notification with an icon and an icon colour', function () {
    $this->from(route('oriel-actions'))
        ->post(route('oriel-actions.notify-persistent'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            expect($notifications[0])->toMatchArray([
                'title' => 'Import still running',
                'duration' => 'persistent',
                'icon' => 'circle-alert',
                'iconColor' => 'info',
            ])->and($notifications[0])->not->toHaveKey('status');

            return true;
        });
});

it('flashes two notifications under one predictable id, in order', function () {
    // The server stacks both, unchanged; the client is what collapses them onto one toast by
    // replacing it in place. Keeping both on the wire is what lets the renderer own that decision.
    $this->from(route('oriel-actions'))
        ->post(route('oriel-actions.notify-replace'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            expect($notifications)->toHaveCount(2)
                ->and(array_column($notifications, 'id'))->toBe(['import-progress', 'import-progress'])
                ->and(array_column($notifications, 'title'))->toBe(['Import: 1 of 2 files', 'Import: 2 of 2 files done']);

            return true;
        });
});

it('keeps the shared bag on a partial reload scoped to the envelope', function () {
    // The flash survives to the scoped visit, in the app as well as the package. assertInertia
    // cannot drive a partial, so this reads the JSON response directly.
    $this->from(route('oriel-actions'))->post(route('oriel-actions.notify'));

    $body = $this->get(route('oriel-actions'), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->json();

    expect(array_keys($body['props']))->toContain('oriel', 'envelope')
        ->and($body['props']['oriel']['notifications'])->toHaveCount(1)
        ->and($body['props']['oriel']['notifications'][0]['title'])->toBe('Test notification sent');
});

it('shares the toast chrome and the non-visit failure strings', function () {
    $this->get(route('oriel-actions'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('oriel.toasts.container', 'Notifications')
            ->has('oriel.errors.expired')
            ->has('oriel.errors.throttled'));
});

it('answers the Part B demo endpoints with the statuses the surfaces classify', function () {
    $this->get(route('oriel-actions.failing', ['status' => 401]))
        ->assertStatus(401)
        ->assertJson(['message' => 'Unauthenticated.']);

    $throttled = $this->get(route('oriel-actions.failing', ['status' => 429]));

    $throttled->assertStatus(429);

    // Retry-After is what the options fetch backs off against, so its presence
    // is part of the contract rather than decoration.
    expect($throttled->headers->get('Retry-After'))->toBe('30');
});

it('points the prefill demos at the failing endpoint', function () {
    $this->get(route('oriel-actions'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $actions = actionNodesIn(json_decode(json_encode($schema), associative: true));
                // The URL modes only. The same key also carries literal data, so what this row is
                // about (which endpoint a fetching prefill points at) is the string-valued subset
                // rather than every prefill on the page.
                $prefills = array_values(array_filter(array_map(
                    fn (array $action): mixed => $action['props']['modal']['prefill'] ?? null,
                    $actions,
                ), is_string(...)));

                expect($prefills)->toBe([
                    '/oriel-actions/failing/401',
                    '/oriel-actions/failing/429',
                ]);

                return true;
            }));
});
