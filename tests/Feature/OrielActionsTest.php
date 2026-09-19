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

                // Four before ADR-0035; the notification-breadth and Part B
                // demo sections added five more, and the ADR-0040 modal-breadth
                // section added six (a slide-over, two content modals, an
                // undismissable one with its footer action, and the chain step
                // that cancels its parents). ADR-0041 added the multi-step modal,
                // which is why this was 16 rather than 15: converting the chain
                // removed four ROUTES and three controller methods, not a node.
                // ADR-0065 added four: the sticky notice and its server-side
                // dismissal, the window event, and the literally prefilled modal.
                // ADR-0082 added three: the modal with pinned chrome, the one
                // with neither a submit nor a close button, and the sticky row
                // that leads the page.
                // ADR-0083 added one: the click-through modal.
                // ADR-0085 added one: the modal wearing author attributes.
                expect($actions)->toHaveCount(25);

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

                // The chain demo's plain trigger (ADR-0018 D6). It opens the
                // first modal through a server effect, so it carries no modal
                // chrome of its own on the page node. It sits behind the
                // ADR-0035 notification, Part B, ADR-0040 modal-breadth and
                // ADR-0065 effects sections now, ADR-0082's two chrome-tail
                // modals sit ahead of it as well, and ADR-0085's bagged modal
                // joined that row too.
                expect($actions[23]['props'])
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
                expect($actions)->toHaveCount(24)
                    ->and(array_column(array_column($actions, 'props'), 'label'))
                    ->toBe([
                        // The sticky row leads the page (ADR-0082), so its own
                        // action is the first standalone one on it. Its label is
                        // its own rather than a copy, because this page pins
                        // several actions BY NAME and a duplicate makes those
                        // selectors ambiguous.
                        'Notify from anywhere',
                        'Send test notification',
                        'Send info notification',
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

                expect($actions)->toHaveCount(25)
                    ->and($actions[3]['props']['label'])->toBe('Reset demo data')
                    ->and($actions[22]['props']['label'])->toBe('Start the setup');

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

// ---- ADR-0035: the notification breadth on the wire ----

it('flashes a persistent notification carrying two action nodes', function () {
    $this->from(route('oriel-actions'))
        ->post(route('oriel-actions.notify-with-actions'))
        ->assertRedirect(route('oriel-actions'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            $payload = $notifications[0];
            $actions = $payload['actions'];

            // N1a: persistence rides the duration field as the v5 sentinel.
            expect($payload['duration'])->toBe('persistent')
                ->and($payload['status'])->toBe('warning');

            // N3a: each action is a real Action node, so the confirming one
            // carries the same hoisted modal chrome a row action would, and N3c
            // stamps the toast's link default onto both.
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
    // N1b: the server stacks both, unchanged; the client is what collapses them
    // onto one toast by replacing it in place. Keeping both on the wire is what
    // lets the renderer own that decision.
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
    // ADR-0035 N2a in the app, not just the package: the flash survives to the
    // scoped visit, which ADR-0021 D5 assumed and never tested. assertInertia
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
                // The URL modes only. ADR-0065 D1 put literal data on this same
                // key, so what this row is about -- which endpoint a FETCHING
                // prefill points at -- is now the string-valued subset rather
                // than every prefill on the page.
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
