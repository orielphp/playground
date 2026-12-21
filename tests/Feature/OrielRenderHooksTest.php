<?php

use App\Models\Blog\Post;

// The render hooks page's server half: one badge in each control hook slot of its table, and none
// on another page's table.

it('fills the fourteen control slots of the hooked table', function () {
    $table = collect(test()->get('/oriel-render-hooks')->assertOk()->viewData('page')['props']['envelope']['schema']['children'][0]['children'])->firstWhere('type', 'table');

    expect(array_keys($table['slots']))->toEqualCanonicalizing([
        'header-before', 'header-after', 'toolbar-before', 'toolbar-after', 'search-before', 'search-after',
        'reorder-before', 'reorder-after', 'grouping-before', 'grouping-after',
        'column-manager-before', 'column-manager-after', 'selection-actions-before', 'selection-actions-after',
    ]);
});

it('leaves another page\'s table without a control slot', function () {
    $drawn = json_encode(test()->get('/oriel-filter-placement')->assertOk()->viewData('page')['props']['envelope']['schema']);

    expect($drawn)->not->toContain('selection-actions-before')->not->toContain('column-manager-after');
});

it('fills the sub navigation and tab hooks only when the page is asked with hooks', function () {
    $id = Post::factory()->create()->id;
    $nav = fn (string $url): array => findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'sub-navigation');

    expect($nav("/blog/posts/{$id}"))->not->toHaveKey('slots')
        ->and(array_keys($nav("/blog/posts/{$id}?hooks&subnav=start")['slots']))->toEqualCanonicalizing(['before', 'after', 'sidebar-before', 'sidebar-after', 'mobile-before', 'mobile-after'])
        ->and(array_keys($nav("/blog/posts/{$id}?hooks")['slots']))->toEqualCanonicalizing(['before', 'after', 'mobile-before', 'mobile-after']);
});

it('fills the expenses list\'s tab slots when asked with hooks', function () {
    $table = fn (string $url): array => findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'table');

    expect($table('/hr/expenses')['slots'] ?? [])->not->toHaveKey('tabs-start')
        ->and(array_keys($table('/hr/expenses?hooks')['slots']))->toEqualCanonicalizing(['tabs-start', 'tabs-end']);
});

it('sends the shell hook points as reserved regions for the page they are scoped to, filled with badges only when asked with hooks', function () {
    $points = ['body-start', 'body-end', 'layout-start', 'layout-end', 'content-before', 'content-after', 'content-start', 'content-end', 'footer'];
    $shell = ['sidebar-start', 'sidebar-logo-before', 'sidebar-logo-after', 'sidebar-nav-start', 'sidebar-nav-end', 'sidebar-footer', 'topbar-before', 'topbar-after', 'topbar-start', 'topbar-end', 'topbar-logo-before', 'topbar-logo-after', 'user-menu-before', 'user-menu-after', 'user-menu-profile-before', 'user-menu-profile-after', 'global-search-before', 'global-search-after', 'global-search-start', 'global-search-end'];
    $profile = ['hook-user-menu-profile-before', 'hook-user-menu-profile-after'];
    $regions = fn (string $url): array => test()->get($url)->assertOk()->viewData('page')['props']['regions'] ?? [];
    $badged = array_map(fn (string $point): string => "hook-{$point}", [...$points, ...array_diff($shell, ['user-menu-profile-before', 'user-menu-profile-after'])]);
    $names = [...$badged, ...$profile, '_oriel'];

    // The badges answer nothing without ?hooks, the footer's action and the two profile menu items always: the regions exist, empty, for the scoped page alone.
    expect(array_keys($regions('/oriel-render-hooks')))->toEqualCanonicalizing($names)
        ->and(array_keys(array_filter(array_diff_key($regions('/oriel-render-hooks'), ['_oriel' => 1]))))->toEqualCanonicalizing(['hook-footer', ...$profile])
        ->and(array_keys(array_filter($regions('/oriel-render-hooks?hooks'))))->toEqualCanonicalizing([...$badged, ...$profile, '_oriel'])
        ->and($regions('/oriel-filter-placement?hooks'))->toBe([])
        ->and(array_keys($regions('/login?hooks')))->toEqualCanonicalizing(['hook-simple-layout-start', 'hook-simple-layout-end', '_oriel']);
});
