<?php

use Inertia\Testing\AssertableInertia;

function envelopeTreeHasType(array $node, string $type): bool
{
    if (($node['type'] ?? null) === $type) {
        return true;
    }

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            if (envelopeTreeHasType($child, $type)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function findFirstNodeOfType(array $node, string $type): ?array
{
    if (($node['type'] ?? null) === $type) {
        return $node;
    }

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = findFirstNodeOfType($child, $type);

            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

it('renders the contact form envelope', function () {
    $this->get(route('oriel-form'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielForm')
            ->where('envelope.protocol', 1)
            ->where('envelope.schema.type', 'stack')
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);

                return envelopeTreeHasType($tree, 'form')
                    && envelopeTreeHasType($tree, 'text-input')
                    && envelopeTreeHasType($tree, 'select')
                    && envelopeTreeHasType($tree, 'textarea')
                    && envelopeTreeHasType($tree, 'toggle');
            }),
        );
});

it('reads the topic select options from config through a closure, at serialization (ADR-0017 D2)', function () {
    config(['playground.contact_topics' => ['billing' => 'Billing', 'careers' => 'Careers']]);

    $this->get(route('oriel-form'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);
                $select = findFirstNodeOfType($tree, 'select');

                expect($select['props']['options'])->toBe([
                    ['value' => 'billing', 'label' => 'Billing'],
                    ['value' => 'careers', 'label' => 'Careers'],
                ]);

                return true;
            }),
        );
});

it('returns validation errors for an invalid submission', function () {
    $this->from(route('oriel-form'))
        ->post(route('oriel-form.store'), [])
        ->assertRedirect(route('oriel-form'))
        ->assertSessionHasErrors(['name', 'email', 'topic', 'message']);
});

it('flashes an Oriel notification on a valid submission', function () {
    $this->from(route('oriel-form'))
        ->post(route('oriel-form.store'), [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'topic' => 'sales',
            'message' => 'Hello there.',
            'subscribe' => true,
        ])
        ->assertRedirect(route('oriel-form'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return count($notifications) === 1
                && $notifications[0]['title'] === 'Message sent'
                && $notifications[0]['status'] === 'success';
        });
});

it('auto-shares the flashed notification to Inertia on the next request', function () {
    $this->from(route('oriel-form'))->post(route('oriel-form.store'), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'topic' => 'support',
        'message' => 'Hello there.',
    ]);

    $this->get(route('oriel-form'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('oriel.notifications', 1)
            ->where('oriel.notifications.0.title', 'Message sent')
            ->where('oriel.notifications.0.status', 'success'));
});

it('validates a single live field precognitively', function () {
    $this->postJson(route('oriel-form.store'), ['email' => 'not-an-email'], [
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'email',
    ])
        ->assertStatus(422)
        ->assertInvalid('email');

    $this->postJson(route('oriel-form.store'), ['email' => 'ada@example.com'], [
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'email',
    ])
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');
});
