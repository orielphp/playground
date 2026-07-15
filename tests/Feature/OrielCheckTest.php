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

/**
 * Every color of a given node type in the tree, defaulting to 'primary' when
 * the canonical form omits the prop.
 *
 * @param  array<string, mixed>  $node
 * @return list<string>
 */
function colorsOfType(array $node, string $type): array
{
    $found = ($node['type'] ?? null) === $type ? [$node['props']['color'] ?? 'primary'] : [];

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = [...$found, ...colorsOfType($child, $type)];
        }
    }

    return $found;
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

it('shows the full badge palette and muted version lines', function () {
    $this->get('/oriel-check')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('envelope.schema', function ($schema) {
            $tree = json_decode(json_encode($schema), associative: true);

            expect(colorsOfType($tree, 'badge'))
                ->toContain('primary', 'gray', 'danger', 'success', 'warning', 'info');
            expect(colorsOfType($tree, 'text'))->toContain('gray');

            return true;
        }));
});
