<?php

use Inertia\Testing\AssertableInertia;

function treeContainsType(array $node, string $type): bool
{
    if (($node['type'] ?? null) === $type) {
        return true;
    }

    $childLists = [
        ...array_values($node['slots'] ?? []),
        $node['children'] ?? [],
    ];

    foreach ($childLists as $children) {
        foreach ($children as $child) {
            if (treeContainsType($child, $type)) {
                return true;
            }
        }
    }

    return false;
}

it('renders the oriel check page from a live envelope', function () {
    $response = $this->get('/oriel-check');

    $response->assertOk();

    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('OrielCheck')
        ->where('envelope.protocol', 1)
        ->where('envelope.schema.type', 'stack')
        ->where('envelope.schema', fn ($schema) => treeContainsType(
            json_decode(json_encode($schema), associative: true),
            'badge',
        )),
    );
});
