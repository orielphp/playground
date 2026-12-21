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
