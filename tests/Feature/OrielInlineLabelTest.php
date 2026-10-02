<?php

use Inertia\Testing\AssertableInertia;

// The inlineLabel() cascade at the server: the section declares it once and the page's fields and
// entries carry the resolved prop, bar those that opted out. The repeater is never sent it: it keeps its label above.

/** @return array<string, array<string, mixed>> every leaf node's props, keyed by label */
function inlineLabelLeaves(array $tree): array
{
    $found = [];
    $walk = function (array $node) use (&$walk, &$found): void {
        if (isset($node['props']['label'])) {
            $found[$node['props']['label']] = $node['props'];
        }

        foreach ([...($node['children'] ?? []), ...array_merge([], ...array_values($node['slots'] ?? []))] as $child) {
            $walk($child);
        }
    };
    $walk($tree);

    return $found;
}

it('resolves the section cascade onto each field and entry, and leaves the opt outs bare', function () {
    $this->get(route('oriel-inline-label'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielPage')
            ->where('envelope.schema', function ($schema) {
                $leaves = inlineLabelLeaves(json_decode(json_encode($schema), associative: true));

                foreach (['Full name', 'Topic', 'Newsletter', 'I accept the terms', 'Short biography', 'Name', 'Interests', 'Steps'] as $inherited) {
                    expect($leaves[$inherited]['inlineLabel'] ?? null)->toBeTrue($inherited);
                }

                foreach (['Email address', 'Role', 'Steps stacked', 'Addresses'] as $optedOut) {
                    expect($leaves)->toHaveKey($optedOut)
                        ->and($leaves[$optedOut])->not->toHaveKey('inlineLabel');
                }

                return true;
            }),
        );
});

it('refuses an empty submission with an error on the field, the demo endpoint storing nothing', function () {
    $this->from(route('oriel-inline-label'))
        ->post(route('oriel-inline-label.store'), [])
        ->assertRedirect(route('oriel-inline-label'))
        ->assertSessionHasErrors(['name', 'email']);
});
