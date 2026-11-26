<?php

// The contact form's country and phone fields on the wire. The client composing E.164 is the
// renderer's tests/retired-oriel-leaf-fields.test.ts; the route refusing any other shape is
// tests/Feature/OrielFormTest.php.

/** A field node of the contact form, by name. */
function contactField(string $name): array
{
    $found = null;
    $walk = function (array $node) use (&$walk, &$found, $name): void {
        if ($found === null && ($node['props']['name'] ?? null) === $name) {
            $found = $node;
        }

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            foreach ($children as $child) {
                $walk($child);
            }
        }
    };

    $walk(json_decode(json_encode(test()->get('/oriel-form')->assertOk()->viewData('page')['props']['envelope']['schema']), true));

    return $found;
}

it('offers each country under its uppercase ISO code, labelled by its name', function () {
    $options = collect(contactField('country')['props']['options']);

    expect($options->firstWhere('label', 'New Zealand')['value'])->toBe('NZ')
        ->and($options->every(fn (array $option): bool => preg_match('/^[A-Z]{2}$/', (string) $option['value']) === 1))->toBeTrue();
});

it('sends the phone picker its dial codes with NZ as the default', function () {
    $phone = contactField('phone');
    $dials = collect($phone['props']['countries'])->pluck('dial', 'value');

    expect($phone['type'])->toBe('phone')
        ->and($phone['props']['defaultCountry'])->toBe('NZ')
        ->and($dials['NZ'])->toBe('+64')
        ->and($dials['AU'])->toBe('+61');
});
