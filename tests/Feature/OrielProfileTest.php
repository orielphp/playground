<?php

use App\Models\User;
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

it('groups the profile under tabs carrying keys, chrome, and the URL opt-in (ADR-0032)', function () {
    $this->get(route('oriel-profile'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);

                expect(envelopeTreeHasType($tree, 'tabs'))->toBeTrue()
                    ->and(envelopeTreeHasType($tree, 'tab'))->toBeTrue()
                    ->and(envelopeTreeHasType($tree, 'section'))->toBeTrue();

                $tabs = findFirstNodeOfType($tree, 'tabs');

                // The label names the tablist, the URL opt-in carries v5's
                // default parameter name, and the error-marker chrome is always
                // present because whether a tab will fail is unknowable here.
                expect($tabs['props']['label'])->toBe('Profile sections')
                    ->and($tabs['props']['tabQueryStringKey'])->toBe('tab')
                    ->and($tabs['props']['translations'])->toBe(['hasErrors' => 'Contains errors']);

                // activeTab is at its default of 1, so it minimises off the wire.
                expect($tabs['props'])->not->toHaveKey('activeTab');

                // Each tab's identity is a slug of its label, derived at
                // serialization; Expertise is deliberately NOT the first tab.
                expect(array_column($tabs['children'], 'key'))->toBe(['dates', 'preferences', 'expertise']);

                return true;
            }),
        );
});

it('emits the flex row and the reordered date fields (ADR-0032 F1/F2)', function () {
    $this->get(route('oriel-profile'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);

                $flex = findFirstNodeOfType($tree, 'flex');
                expect($flex['props']['from'])->toBe('md');

                // align and verticalAlignment sit at their wire defaults, so
                // they minimise off entirely; only the opted-out child emits
                // grow, since growing is the default.
                expect($flex['props'])->not->toHaveKey('align')
                    ->and($flex['props'])->not->toHaveKey('verticalAlignment')
                    ->and($flex['children'][0]['props'])->not->toHaveKey('grow')
                    ->and($flex['children'][1]['props']['grow'])->toBeFalse();

                // The reminder is declared first but ordered second, so the
                // visible order differs from the declaration order. `deadline`
                // joined the tab at ADR-0088 and is declared second, ordered
                // third, which leaves the inversion this asserts intact.
                $dates = findFirstNodeOfType($tree, 'tabs')['children'][0]['children'];
                expect(array_column(array_column($dates, 'props'), 'name'))->toBe(['reminder', 'deadline', 'birthday'])
                    ->and($dates[0]['props']['columnOrder'])->toBe(['default' => 2])
                    ->and($dates[1]['props']['columnOrder'])->toBe(['default' => 3])
                    ->and($dates[2]['props']['columnOrder'])->toBe(['default' => 1]);

                return true;
            }),
        );
});

it('persists the users about-section collapse and carries its footer region', function () {
    $this->actingAs(User::factory()->create())
        ->get('/oriel-users')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);
                $section = findFirstNodeOfType($tree, 'section');

                expect($section['key'])->toBe('users-about')
                    ->and($section['props']['collapsible'])->toBeTrue()
                    ->and($section['props']['collapsed'])->toBeTrue()
                    ->and($section['props']['persistCollapsed'])->toBeTrue()
                    ->and($section['slots']['footer'][0]['type'])->toBe('text');

                return true;
            }),
        );
});

it('returns a validation error for a field in a non-default tab', function () {
    // The T2 server half: skills lives in the third tab, so this failure is one
    // the client has to reveal rather than leave hidden.
    $this->post(route('oriel-profile.store'), [
        'birthday' => '1990-05-01',
        'contact_preference' => 'email',
        'skills' => [str_repeat('a', 40)],
    ])->assertSessionHasErrors('skills.0');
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

it('keys a rejected interest to its child index, not to the field', function () {
    // The wire half of the ADR-0027 D2 aggregation contract, for the one
    // compound field whose child-error path the UI could not reach until the
    // beta rule landed. `beta` sits at index 1, so the failure must arrive as
    // `interests.1` rather than as `interests`: a parent key would be rendered
    // correctly even by the scalar-only adapter the 2026-08-19 fix replaced, so
    // this assertion is what makes the renderer pin meaningful.
    $this->from(route('oriel-profile'))
        ->post(route('oriel-profile.store'), [
            'birthday' => '1990-05-01',
            'contact_preference' => 'none',
            'interests' => ['news', 'beta'],
        ])
        ->assertSessionHasErrors(['interests.1'])
        ->assertSessionDoesntHaveErrors(['interests']);
});

it('accepts the same interest when a reachable contact preference is set', function () {
    // The positive control: `beta` is a real option rather than an inert one, so
    // the refusal above is the cross-field rule firing and not the option being
    // unselectable.
    $this->from(route('oriel-profile'))
        ->post(route('oriel-profile.store'), [
            'birthday' => '1990-05-01',
            'contact_preference' => 'email',
            'interests' => ['news', 'beta'],
        ])
        ->assertSessionHasNoErrors();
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

/**
 * ADR-0079: the application-owned field, end to end on the server.
 *
 * These assert the FIELD's side of the contract, which is what makes it a
 * field rather than a display node: it serialises under a namespaced type it
 * owns, it enters the form's declared and savable sets beside the core fields,
 * and the whole-value and per-part failures arrive under the two key shapes
 * the renderer aggregates.
 */
it('serialises the application-owned field as its own namespaced type beside core fields', function () {
    $this->get(route('oriel-profile'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);

                expect(envelopeTreeHasType($tree, 'playground:address'))->toBeTrue();

                $address = findFirstNodeOfType($tree, 'playground:address');

                // The name is what every walk keys on, and the structured
                // default is the object-valued leaf's whole point: ONE key
                // holding the whole value, never four sibling keys.
                expect($address['props']['name'])->toBe('address')
                    ->and($address['props']['label'])->toBe('Postal address')
                    ->and($address['props']['default'])->toBe([
                        'street' => '221 Galle Road',
                        'city' => 'Colombo',
                        'postcode' => '00300',
                        'country' => 'LK',
                    ])
                    ->and($address['props']['countries'])->toHaveKey('NZ');

                return true;
            }),
        );
});

it('refuses a whole-value failure under the field own key', function () {
    $this->from(route('oriel-profile'))
        ->post(route('oriel-profile.store'), [
            'birthday' => '1990-05-01',
            'contact_preference' => 'email',
            // One part filled is not deliverable, and only a rule over the
            // WHOLE value can say so.
            'address' => ['city' => 'Colombo'],
        ])
        ->assertSessionHasErrors(['address']);
});

it('refuses a per-part failure under a dotted CHILD key, which is the other half', function () {
    $this->from(route('oriel-profile'))
        ->post(route('oriel-profile.store'), [
            'birthday' => '1990-05-01',
            'contact_preference' => 'email',
            'address' => ['city' => 'Colombo', 'postcode' => str_repeat('9', 11)],
        ])
        ->assertSessionHasErrors(['address.postcode']);
});

it('accepts a complete address, which is the positive control for both refusals', function () {
    $this->from(route('oriel-profile'))
        ->post(route('oriel-profile.store'), [
            'birthday' => '1990-05-01',
            'contact_preference' => 'email',
            'address' => ['street' => '1 Main Street', 'city' => 'Colombo', 'postcode' => '00100', 'country' => 'LK'],
        ])
        ->assertRedirect(route('oriel-profile'))
        ->assertSessionHasNoErrors();
});

it('refuses a part the field never declared, so the value cannot be widened by the client', function () {
    $this->from(route('oriel-profile'))
        ->post(route('oriel-profile.store'), [
            'birthday' => '1990-05-01',
            'contact_preference' => 'email',
            'address' => ['city' => 'Colombo', 'street' => '1 Main St', 'smuggled' => 'x'],
        ])
        ->assertSessionHasErrors(['address']);
});
