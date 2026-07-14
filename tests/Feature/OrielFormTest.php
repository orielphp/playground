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
                    && envelopeTreeHasType($tree, 'textarea')
                    && envelopeTreeHasType($tree, 'checkbox');
            }),
        );
});

it('returns validation errors for an invalid submission', function () {
    $this->from(route('oriel-form'))
        ->post(route('oriel-form.store'), [])
        ->assertRedirect(route('oriel-form'))
        ->assertSessionHasErrors(['name', 'email', 'message']);
});

it('redirects with a flash message on a valid submission', function () {
    $this->from(route('oriel-form'))
        ->post(route('oriel-form.store'), [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'message' => 'Hello there.',
            'subscribe' => true,
        ])
        ->assertRedirect(route('oriel-form'))
        ->assertSessionHas('status');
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
