<?php

use Inertia\Testing\AssertableInertia;

// envelopeTreeHasType() and findFirstNodeOfType() are declared in
// Feature/OrielFormTest.php and are global under Pest; they are reused here.

it('renders the profile form envelope with all five new fields', function () {
    $this->get(route('oriel-profile'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielPage')
            ->where('envelope.protocol', 1)
            ->where('envelope.schema.type', 'stack')
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);

                return envelopeTreeHasType($tree, 'date-picker')
                    && envelopeTreeHasType($tree, 'radio')
                    && envelopeTreeHasType($tree, 'checkbox-list')
                    && envelopeTreeHasType($tree, 'tags-input')
                    && envelopeTreeHasType($tree, 'key-value');
            }),
        );
});

it('lays the profile out with grid, section, and fieldset nodes carrying spans (ADR-0028)', function () {
    $this->get(route('oriel-profile'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);

                expect(envelopeTreeHasType($tree, 'grid'))->toBeTrue()
                    ->and(envelopeTreeHasType($tree, 'section'))->toBeTrue()
                    ->and(envelopeTreeHasType($tree, 'fieldset'))->toBeTrue();

                // Grid::make() sits at its wire default (2, lg-up), so the
                // columns prop minimises off the wire entirely.
                $grid = findFirstNodeOfType($tree, 'grid');
                expect($grid['props'] ?? [])->not->toHaveKey('columns');

                // columnSpanFull() serializes as the one object form with no
                // bare equivalent.
                $fieldset = findFirstNodeOfType($tree, 'fieldset');
                expect($fieldset['props']['label'])->toBe('Expertise')
                    ->and($fieldset['props']['columnSpan'])->toBe(['default' => 'full']);

                $tags = findFirstNodeOfType($tree, 'tags-input');
                expect($tags['props']['columnSpan'])->toBe(['default' => 'full']);

                return true;
            }),
        );
});

it('round-trips the compound defaults on the wire', function () {
    $this->get(route('oriel-profile'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);

                // The radio default rides the wire.
                $radio = findFirstNodeOfType($tree, 'radio');
                expect($radio['props']['default'])->toBe('email');

                // An unset compound default is omitted, never emitted empty (D1).
                $keyValue = findFirstNodeOfType($tree, 'key-value');
                expect($keyValue['props'])->not->toHaveKey('default');

                $checkboxList = findFirstNodeOfType($tree, 'checkbox-list');
                expect($checkboxList['props'])->not->toHaveKey('default');

                return true;
            }),
        );
});

it('returns a parent-level and a child-level error for an invalid submission (ADR-0027 D2)', function () {
    $this->from(route('oriel-profile'))
        ->post(route('oriel-profile.store'), [
            'birthday' => '',
            'skills' => ['php', 'php', 'a', 'b', 'c', 'd'], // duplicate and over max:5
        ])
        ->assertRedirect(route('oriel-profile'))
        // parent-level: birthday is required and skills exceeds max:5
        ->assertSessionHasErrors(['birthday', 'skills'])
        // child-level: the duplicate is keyed by its index
        ->assertSessionHasErrors(['skills.1']);
});

it('enforces the date min and max on the server', function () {
    $this->from(route('oriel-profile'))
        ->post(route('oriel-profile.store'), [
            'birthday' => '1899-01-01', // before minDate
            'contact_preference' => 'email',
        ])
        ->assertSessionHasErrors(['birthday']);
});

it('flashes an Oriel notification on a valid submission', function () {
    $this->from(route('oriel-profile'))
        ->post(route('oriel-profile.store'), [
            'birthday' => '1990-05-01',
            'contact_preference' => 'email',
            'interests' => ['news'],
            'skills' => ['PHP', 'Vue'],
            'metadata' => ['role' => 'admin'],
        ])
        ->assertRedirect(route('oriel-profile'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return count($notifications) === 1
                && $notifications[0]['title'] === 'Profile saved'
                && $notifications[0]['status'] === 'success';
        });
});

it('validates the live skills compound field precognitively', function () {
    $this->postJson(route('oriel-profile.store'), ['skills' => ['a', 'b', 'c', 'd', 'e', 'f']], [
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'skills',
    ])
        ->assertStatus(422)
        ->assertInvalid('skills');

    $this->postJson(route('oriel-profile.store'), ['skills' => ['PHP']], [
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'skills',
    ])
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');
});
