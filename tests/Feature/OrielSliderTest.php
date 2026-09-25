<?php

use Inertia\Testing\AssertableInertia;

// The slider at the server: the page's five sliders on the wire, and the composed request deriving
// v5's rules, the list shape, and the author's own rule. envelopeTreeHasType() and
// findFirstNodeOfType() come from Feature/OrielFormTest.php.

/** @return list<array<string, mixed>> */
function sliderNodes(array $tree): array
{
    $found = [];
    $walk = function (array $node) use (&$walk, &$found): void {
        if (($node['type'] ?? null) === 'slider') {
            $found[] = $node;
        }

        foreach ([...($node['children'] ?? []), ...array_merge([], ...array_values($node['slots'] ?? []))] as $child) {
            $walk($child);
        }
    };
    $walk($tree);

    return $found;
}

/** @return array<string, mixed> */
function sliderBody(array $overrides = []): array
{
    return [...['budget' => [200, 700], 'rating' => 3, 'distance' => 4.5, 'temperature' => 26, 'nights' => 3], ...$overrides];
}

it('serves five sliders, each carrying only what it asked for', function () {
    $this->get(route('oriel-slider'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielPage')
            ->where('envelope.schema', function ($schema) {
                $sliders = sliderNodes(json_decode(json_encode($schema), associative: true));

                expect(array_map(fn (array $node): string => $node['props']['name'], $sliders))->toBe(['budget', 'rating', 'distance', 'temperature', 'nights'])
                    ->and($sliders[0]['props'])->toMatchArray([
                        'default' => [200, 700],
                        'fillTrack' => [false, true, false],
                        'behavior' => 'tap-drag',
                        'tooltips' => true,
                        'pipsMode' => 'values',
                        'minDifference' => 100,
                        'translations' => ['handle' => ':position of :count'],
                    ])
                    ->and($sliders[1]['props'])->not->toHaveKey('translations')
                    ->and($sliders[2]['props'])->toMatchArray(['decimalPlaces' => 1, 'rangePadding' => 1])
                    ->and($sliders[3]['props'])->toMatchArray(['vertical' => true])->not->toHaveKey('rtl')
                    ->and($sliders[4]['props'])->toMatchArray(['disabled' => true]);

                return true;
            }),
        );
});

it('saves a valid submission and says back what it validated', function () {
    $this->from(route('oriel-slider'))
        ->post(route('oriel-slider.store'), sliderBody())
        ->assertRedirect(route('oriel-slider'))
        ->assertSessionHasNoErrors();
});

it('refuses what a slider cannot produce', function (array $overrides, string $key) {
    $this->from(route('oriel-slider'))
        ->post(route('oriel-slider.store'), sliderBody($overrides))
        ->assertSessionHasErrors($key);
})->with([
    'a third budget handle' => [['budget' => [100, 200, 300]], 'budget'],
    'a budget off the step' => [['budget' => [200, 725]], 'budget.1'],
    'a rating past the range' => [['rating' => 6], 'rating'],
    'a distance inside the padding' => [['distance' => 0.5], 'distance'],
    'a distance with more places than it rounds to' => [['distance' => 4.55], 'distance'],
    'a scalar budget' => [['budget' => 200], 'budget'],
]);

it('composes the author\'s rule after v5\'s, with the author\'s message', function () {
    $this->from(route('oriel-slider'))
        ->post(route('oriel-slider.store'), sliderBody(['rating' => 0]))
        ->assertSessionHasErrors(['rating' => 'Choose at least one star.']);
});

it('answers a Precognition validate without saving', function () {
    $this->withHeaders(['Accept' => 'application/json', 'Precognition' => 'true', 'Precognition-Validate-Only' => 'rating'])
        ->post(route('oriel-slider.store'), sliderBody(['rating' => 0]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['rating']);
});
