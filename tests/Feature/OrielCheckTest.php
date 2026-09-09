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
        ->component('OrielPage')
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

/**
 * The first node of a given type in the tree, or null.
 *
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function nodeOfType(array $node, string $type): ?array
{
    if (($node['type'] ?? null) === $type) {
        return $node;
    }

    foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
        foreach ($children as $child) {
            if (($found = nodeOfType($child, $type)) !== null) {
                return $found;
            }
        }
    }

    return null;
}

/*
 * ADR-0077 D3. These assert the WIRE, which is the half a rendered-DOM
 * assertion cannot see: the server may produce identical markup either way, so
 * the claim that markup never crosses is only proven at the payload.
 */

it('puts an application-owned node type on the wire as data', function () {
    $this->get('/oriel-check')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('envelope.schema', function ($schema) {
            $tree = json_decode(json_encode($schema), associative: true);

            expect(nodeOfType($tree, 'playground:stat-card'))->toBe([
                'type' => 'playground:stat-card',
                'key' => 'hatch-stat-card',
                'props' => [
                    'heading' => 'Revenue',
                    'value' => '$1,240',
                    'trend' => ['direction' => 'up', 'percentage' => 12],
                ],
            ]);

            return true;
        }));
});

it('carries markup in an application prop as an inert string, never as a markup key', function () {
    $this->get('/oriel-check')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('envelope.schema', function ($schema) {
            $tree = json_decode(json_encode($schema), associative: true);
            $callout = nodeOfType($tree, 'playground:callout');

            // The payload is byte-identical to what the builder was given: no
            // sanitiser ran, because nothing here is markup as far as the wire
            // is concerned. It is a string in a data prop.
            expect($callout['props']['body'])
                ->toBe('A prop is data: <img src=x onerror="alert(1)"> arrives as these characters.');

            // And the node carries no markup CHANNEL. `html` is the protocol's
            // one markup key and both of its writers pass a belt; an
            // application-owned node has neither and must not acquire one.
            expect($callout['props'])->not->toHaveKey('html')
                ->and(array_keys($callout['props']))->toBe(['tone', 'body']);

            return true;
        }));
});

it('keeps the unregistered sibling on the same page, so the notice and the registered pair are proven together', function () {
    $this->get('/oriel-check')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('envelope.schema', function ($schema) {
            $tree = json_decode(json_encode($schema), associative: true);

            expect(nodeOfType($tree, 'playground:deliberately-unregistered'))->not->toBeNull()
                ->and(nodeOfType($tree, 'playground:stat-card'))->not->toBeNull()
                ->and(nodeOfType($tree, 'playground:callout'))->not->toBeNull();

            return true;
        }));
});
