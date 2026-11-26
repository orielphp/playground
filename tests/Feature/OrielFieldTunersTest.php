<?php

// The profile's tuned fields on the wire. The client halves are the renderer's: the filtered
// select-all in tests/checkboxListBulkToggle.test.ts, the readonly key in
// tests/form-field-wave.test.ts ("renders a locked key as readonly rather than disabled").

/** A field node of the profile form, found by its label. */
function profileFieldLabelled(string $label): array
{
    $found = null;
    $walk = function (array $node) use (&$walk, &$found, $label): void {
        if ($found === null && ($node['props']['label'] ?? null) === $label && isset($node['props']['name'])) {
            $found = $node;
        }

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            foreach ($children as $child) {
                $walk($child);
            }
        }
    };

    $walk(json_decode(json_encode(test()->get('/oriel-profile')->assertOk()->viewData('page')['props']['envelope']['schema']), true));

    return $found;
}

it('locks the Limits keys and refuses adding and removing rows', function () {
    $limits = profileFieldLabelled('Limits');

    expect($limits['type'])->toBe('key-value')
        ->and($limits['props'])->toMatchArray(['editableKeys' => false, 'addable' => false, 'deletable' => false]);
});

it('offers the interests as a searchable, bulk toggleable list', function () {
    $interests = profileFieldLabelled('Interests');

    expect($interests['type'])->toBe('checkbox-list')
        ->and($interests['props'])->toMatchArray(['searchable' => true, 'bulkToggleable' => true])
        ->and(array_column($interests['props']['options'], 'value'))->toEqualCanonicalizing(['news', 'events', 'offers', 'research', 'beta']);
});
