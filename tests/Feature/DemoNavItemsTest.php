<?php

use Inertia\Testing\AssertableInertia;

it('lists every demo page in the shared navigation, by label and url', function () {
    $navigation = [];
    $this->get('/oriel-check')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$navigation): void {
        $navigation = $page->toArray()['props']['orielNavigation'];
    });

    $items = [];
    $walk = function (array $node) use (&$walk, &$items): void {
        if (isset($node['label'], $node['url']) && is_string($node['url'])) {
            $items[$node['label']] = $node['url'];
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
    };
    $walk($navigation);

    expect($items)->toMatchArray([
        'Check' => '/oriel-check',
        'Form' => '/oriel-form',
        'Profile' => '/oriel-profile',
        'Reactive' => '/oriel-reactive',
        'Wizard' => '/oriel-wizard',
        'Filters' => '/oriel-filter-placement',
        'Query builder' => '/oriel-query-builder',
    ]);
});
