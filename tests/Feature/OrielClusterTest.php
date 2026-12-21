<?php

// The Workspace cluster: two pages and a resource list under /workspace, one sidebar item, the cluster's sub navigation on each member.

function clusterNav(string $uri): ?array
{
    $node = findFirstNodeOfType(shopProps($uri)['envelope']['schema'], 'sub-navigation');

    return $node['props'] ?? null;
}

it('lists the cluster once in the sidebar, at its first member, and none of its members', function () {
    $items = collect(shopProps('/oriel-check')['orielNavigation']['groups'])->pluck('items')->flatten(1);

    expect($items->firstWhere('label', 'Cluster demo'))->toBe(['label' => 'Cluster demo', 'url' => '/workspace/overview', 'icon' => 'layers', 'active' => false])
        ->and($items->pluck('url')->all())->not->toContain('/workspace/labels', '/workspace/about');
});

it('marks the cluster current on each member and on none of the other pages', function (string $uri, bool $active) {
    $item = collect(shopProps($uri)['orielNavigation']['groups'])->pluck('items')->flatten(1)->firstWhere('label', 'Cluster demo');

    expect($item['active'])->toBe($active);
})->with([
    'overview' => ['/workspace/overview', true],
    'labels' => ['/workspace/labels', true],
    'about' => ['/workspace/about', true],
    'elsewhere' => ['/oriel-sub-navigation', false],
]);

it('draws the cluster sub navigation on a plain member and on the resource list, in position by the address', function (string $uri, string $position) {
    $nav = clusterNav($uri.$position);

    expect(array_column($nav['items'], 'label'))->toBe(['Overview', 'Labels', 'About'])
        ->and(array_column($nav['items'], 'url'))->toBe(['/workspace/overview', '/workspace/labels', '/workspace/about'])
        ->and(array_column($nav['items'], 'group'))->toBe(['Help'])
        ->and($nav['position'] ?? 'start')->toBe($position === '' ? 'start' : substr($position, 10));
})->with([
    'overview' => ['/workspace/overview', ''],
    'labels at the end' => ['/workspace/labels', '?position=end'],
    'about at the top' => ['/workspace/about', '?position=top'],
]);

it('puts the cluster crumb first on every member', function (string $uri, array $trail) {
    expect(shopProps($uri)['orielBreadcrumbs'])->toBe($trail);
})->with([
    'a page' => ['/workspace/overview', [['label' => 'Workspace', 'url' => '/workspace/overview']]],
    'the list' => ['/workspace/labels', [['label' => 'Workspace', 'url' => '/workspace/overview'], ['label' => 'Labels', 'url' => '/workspace/labels'], ['label' => 'List']]],
]);

it('keeps the existing urls and route names', function () {
    expect(route('oriel-sub-navigation', absolute: false))->toBe('/oriel-sub-navigation')
        ->and(route('labels.index', absolute: false))->toBe('/workspace/labels')
        ->and(route('projects.index', absolute: false))->toBe('/oriel-projects');
});
