<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('draws each export column label as declared, disabled where its box starts cleared', function () {
    User::factory()->create(['email' => 'ada@example.com', 'name' => 'Ada']);

    $props = [];
    $this->get('/oriel-projects?as=ada@example.com')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    $labels = [];
    $walk = function (array $node) use (&$walk, &$labels): void {
        if (is_string($node['props']['name'] ?? null) && preg_match('/^columnMap\.(.+)\.label$/', $node['props']['name'], $match)) {
            $labels[$node['props']['placeholder'] ?? $match[1]] = $node['props'];
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
    };
    $walk($props);

    expect($labels['Owner']['default'])->toBe('Owner')
        ->and($labels['Owner']['disabled'] ?? false)->toBeFalse()
        ->and($labels['Due']['disabled'])->toBeTrue();
});
