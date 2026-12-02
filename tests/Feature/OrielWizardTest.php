<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;

/**
 * The wizard at the application layer. The envelope pins the wire shape, and the precognitive
 * requests pin the property the whole design rests on: a step's gate runs that step's rules and
 * nothing else, against one route and one FormRequest.
 */
function wizardActionNodesIn(array $node): array
{
    $found = ($node['type'] ?? null) === 'action' || ($node['type'] ?? null) === 'bulk-action' ? [$node] : [];

    foreach ($node['children'] ?? [] as $child) {
        $found = [...$found, ...wizardActionNodesIn($child)];
    }

    foreach ($node['slots'] ?? [] as $region) {
        foreach ($region as $child) {
            $found = [...$found, ...wizardActionNodesIn($child)];
        }
    }

    return $found;
}

function wizardNodeIn(array $schema): ?array
{
    if (($schema['type'] ?? null) === 'wizard') {
        return $schema;
    }

    foreach ($schema['children'] ?? [] as $child) {
        $found = wizardNodeIn($child);

        if ($found !== null) {
            return $found;
        }
    }

    foreach ($schema['slots'] ?? [] as $region) {
        foreach ($region as $child) {
            $found = wizardNodeIn($child);

            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

it('renders the wizard envelope with its steps and its chrome', function () {
    $this->get(route('oriel-wizard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.protocol', 1)
            ->where('envelope.schema', function ($schema) {
                $wizard = wizardNodeIn(json_decode(json_encode($schema), associative: true));

                expect($wizard)->not->toBeNull()
                    ->and($wizard['props']['label'])->toBe('Create a project')
                    ->and($wizard['props']['stepQueryStringKey'])->toBe('step')
                    ->and($wizard['props']['nextAction'])->toBe(['label' => 'Continue'])
                    // Defaults stay off the wire.
                    ->and($wizard['props'])->not->toHaveKey('startOnStep')
                    ->and($wizard['props'])->not->toHaveKey('skippable');

                $keys = array_column($wizard['children'], 'key');
                expect($keys)->toBe(['project', 'people', 'review'])
                    // One column is the step default, so it stays off the wire; the first step pins two.
                    ->and($wizard['children'][1]['props'])->not->toHaveKey('columns')
                    ->and($wizard['children'][0]['props']['columns'])->toBe(2);

                return true;
            }),
        );
});

it('validates only the step it was asked about', function () {
    // Step one alone, with every later step's required field missing.
    $this->withHeaders([
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'project,project.*,contact_email,contact_email.*',
    ])->postJson(route('oriel-wizard.store'), [
        'project' => 'Apollo',
        'contact_email' => 'ada@example.com',
    ])->assertNoContent()->assertHeader('Precognition-Success', 'true');

    // The positive control for that 204: step one's own rules DO run, so a short
    // name is refused at the gate rather than waved through.
    $this->withHeaders([
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'project,project.*,contact_email,contact_email.*',
    ])->postJson(route('oriel-wizard.store'), [
        'project' => 'A',
        'contact_email' => 'ada@example.com',
    ])->assertStatus(422)->assertJsonValidationErrors(['project']);
});

it('does not let a later step block an earlier one', function () {
    // owner_email is required and absent, and confirm is unaccepted. Neither is
    // in scope, so neither is registered on the validator at all.
    $this->withHeaders([
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'project,project.*,contact_email,contact_email.*',
    ])->postJson(route('oriel-wizard.store'), [
        'project' => 'Apollo',
        'contact_email' => 'ada@example.com',
    ])->assertNoContent();
});

/**
 * The positive control for the test above, and it has to be its OWN test.
 * `abort(204)` fires inside the validator's after-hook, so the precognition
 * middleware's `tap()` callback never runs and `restoreDispatchers()` is skipped:
 * the precognition dispatcher stays bound in the container for the rest of the
 * test, and any later request in the same test would 204 rather than reach the
 * controller. A real submit therefore has to start from a fresh application.
 */
it('fails a real submit on exactly the rules a step gate skipped', function () {
    $this->from(route('oriel-wizard'))
        ->post(route('oriel-wizard.store'), [
            'project' => 'Apollo',
            'contact_email' => 'ada@example.com',
        ])
        ->assertRedirect(route('oriel-wizard'))
        ->assertSessionHasErrors(['owner_email', 'confirm']);
});

it('reaches a compound field child rule only through the wildcard', function () {
    $payload = ['invites' => ['not-an-address']];

    // The parent name matches the rule key "invites" and never "invites.*".
    $this->withHeaders([
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'invites',
    ])->postJson(route('oriel-wizard.store'), $payload)->assertNoContent();

    // Which is why the step's gate sends both, as the renderer suite asserts.
    $this->withHeaders([
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'invites,invites.*',
    ])->postJson(route('oriel-wizard.store'), $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['invites.0']);
});

it('resolves a cross-step rule from the whole payload', function () {
    // owner_email's rule names contact_email, which belongs to step one and is
    // NOT in scope. The validator reads request data, so it resolves anyway.
    $this->withHeaders([
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'owner_email,owner_email.*',
    ])->postJson(route('oriel-wizard.store'), [
        'contact_email' => 'ada@example.com',
        'owner_email' => 'ada@example.com',
    ])->assertStatus(422)->assertJsonValidationErrors(['owner_email']);

    $this->withHeaders([
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'owner_email,owner_email.*',
    ])->postJson(route('oriel-wizard.store'), [
        'contact_email' => 'ada@example.com',
        'owner_email' => 'grace@example.com',
    ])->assertNoContent();
});

it('persists on the final submit, through the one route the steps validated against', function () {
    $this->post(route('oriel-wizard.store'), [
        'project' => 'Apollo',
        'contact_email' => 'ada@example.com',
        'invites' => ['grace@example.com'],
        'owner_email' => 'grace@example.com',
        'plan' => 'team',
        'confirm' => true,
    ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('oriel::notifications');
});

it('puts the multi-step modal body in one wizard node on the actions page', function () {
    $this->get(route('oriel-actions'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $actions = wizardActionNodesIn(json_decode(json_encode($schema), associative: true));
                $setup = collect($actions)->firstWhere('props.label', 'Start the setup');

                expect($setup)->not->toBeNull()
                    ->and($setup['props']['action'])->toBe('/oriel-actions/setup')
                    // Exactly one child, and it is the wizard: that is what lets the renderer
                    // infer the body owns the modal footer.
                    ->and($setup['children'])->toHaveCount(1)
                    ->and($setup['children'][0]['type'])->toBe('wizard')
                    ->and(array_column($setup['children'][0]['children'], 'key'))->toBe(['project', 'people', 'review']);

                return true;
            }),
        );
});

it('starts the surviving chain through a flashed open-modal effect', function () {
    $this->post(route('oriel-actions.chain.start'))
        ->assertRedirect()
        ->assertSessionHas('oriel::effects', function (array $effects) {
            expect($effects[0]['type'])->toBe('open-modal')
                ->and($effects[0]['node']['props']['modal']['heading'])->toBe('What are you setting up?');

            return true;
        });
});

it('lets the chain compute its own second step, which a wizard cannot', function (string $kind, string $heading, string $field) {
    // The escape hatch: the wizard's steps are all declared before the reader
    // answers anything, whereas this step's schema, heading, and submit label are
    // decided from what step one submitted. v5's Wizard cannot express it either.
    $this->post(route('oriel-actions.chain.one'), ['kind' => $kind])
        ->assertRedirect()
        ->assertSessionHas('oriel::effects', function (array $effects) use ($heading, $field) {
            $modal = end($effects)['node'];

            expect($modal['props']['modal']['heading'])->toBe($heading)
                ->and(array_column(array_column($modal['children'], 'props'), 'name'))->toBe([$field]);

            return true;
        });
})->with([
    ['team', 'Who is joining?', 'members'],
    ['solo', 'Name your workspace', 'workspace'],
]);

it('persists the wizard as it is served with only the typed fields filled, and says the project was created', function () {
    $defaults = [];
    $collect = function (array $node) use (&$collect, &$defaults): void {
        $name = $node['props']['name'] ?? null;

        if (is_string($name) && ! str_contains($name, '.') && array_key_exists('default', $node['props'])) {
            $defaults[$name] = $node['props']['default'];
        }

        foreach ([...($node['children'] ?? []), ...array_merge(...array_values($node['slots'] ?? []))] as $child) {
            $collect($child);
        }
    };
    $collect(findFirstNodeOfType(shopProps('/oriel-wizard')['envelope']['schema'], 'form'));

    $this->from('/oriel-wizard')
        ->post(route('oriel-wizard.store'), [...$defaults, 'project' => 'Apollo', 'contact_email' => 'ada@example.com', 'owner_email' => 'grace@example.com', 'confirm' => true])
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => count($n) === 1 && $n[0]['title'] === 'Apollo created' && $n[0]['status'] === 'success');
});

// The playground halves of the browser walks of the two modal flows: what each final submit route answers.

it('finishes the chain on its computed step with the success toast, and refuses a solo step without a workspace', function () {
    $this->post(route('oriel-actions.chain.two'), ['workspace' => ''])->assertSessionHasErrors('workspace');

    $this->post(route('oriel-actions.chain.two'), ['workspace' => 'Solo workspace'])
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => count($n) === 1 && $n[0]['title'] === 'Setup complete' && $n[0]['body'] === 'The chain chose its own second step.' && $n[0]['status'] === 'success');
});

it('submits the multi-step modal on its route, saying the project was set up, and refuses a contact taken as owner', function () {
    $body = ['project' => 'Artemis', 'contact_email' => 'ada@example.com', 'owner_email' => 'grace@example.com', 'confirm' => true];

    $this->post(route('oriel-actions.setup'), [...$body, 'owner_email' => 'ada@example.com'])->assertSessionHasErrors('owner_email');

    $this->post(route('oriel-actions.setup'), $body)
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => count($n) === 1 && $n[0]['title'] === 'Artemis set up' && $n[0]['status'] === 'success');
});

it('accepts what the labelled "Set up a team" modal posts', function () {
    $schema = null;

    $this->get(route('oriel-wizard'))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$schema): void {
            $schema = $page->toArray()['props']['envelope']['schema'];
        });

    $action = collect(wizardActionNodesIn(json_decode(json_encode($schema), associative: true)))->firstWhere('props.label', 'Set up a team');

    // The modal's two fields, posted to the url the node draws: it is not the three step wizard's route.
    $this->from('/oriel-wizard')->post($action['props']['action'], ['project' => 'Platform', 'reply_to' => 'team@example.com'])
        ->assertRedirect('/oriel-wizard')
        ->assertSessionHasNoErrors();

    $this->get('/oriel-wizard')->assertInertia(fn (AssertableInertia $page) => $page->where('oriel.notifications.0.title', 'Platform created'));
});
