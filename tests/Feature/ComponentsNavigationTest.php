<?php

// The oriel-* pages the showcase does not repeat, in one Components group below the showcase's own,
// ordered by family: tables, forms, actions, layout, shell.

it('lists every oriel page outside the showcase groups under Components, last, by family', function () {
    $groups = shopProps('/oriel-check')['orielNavigation']['groups'];
    $components = collect($groups)->firstWhere('label', 'Components');

    expect(array_map(fn (array $group): ?string => $group['label'] ?? null, $groups))->toBe([null, 'Shop', 'HR', 'Projects', 'Blog', 'Components'])
        ->and(array_column($groups[0]['items'], 'url'))->toBe(['/', '/shop', '/hr'])
        ->and(array_column($components['items'], 'url'))->toBe([
            // Tables.
            '/oriel-column-footer', '/oriel-column-groups', '/oriel-custom-data', '/oriel-defer-loading', '/oriel-filter-placement', '/oriel-group-report', '/oriel-pagination', '/oriel-projects', '/oriel-query-builder', '/oriel-responsive-cards', '/oriel-responsive', '/oriel-row-groups', '/oriel-select-cells', '/oriel-table-regions', '/oriel-table-scope', '/oriel-tasks', '/oriel-users', '/oriel-filter-action', '/oriel-render-hooks',
            // Forms.
            '/oriel-gallery', '/oriel-form', '/oriel-fused-group', '/oriel-inline-label', '/oriel-item-actions', '/oriel-item-flags', '/oriel-locked-tasks', '/oriel-profile', '/oriel-reactive', '/oriel-relationship', '/oriel-rich-tail', '/oriel-form-deferral', '/oriel-slider', '/oriel-table-select', '/oriel-team-membership', '/oriel-wizard', '/oriel-wizard-deferral', '/oriel-workspace-settings',
            // Actions.
            '/oriel-actions', '/oriel-call-route', '/oriel-parent-data', '/oriel-script-urls',
            // Layout.
            '/oriel-container-chrome', '/oriel-deferred', '/oriel-docs-gallery', '/oriel-dashboard', '/oriel-visible-regions',
            // Shell.
            '/oriel-check', '/oriel-notifications', '/oriel-sub-navigation', '/workspace/overview',
            // Custom items declared through Oriel::navigationItems(), sorted after the pages.
            'https://oriel.mintlify.site', '/oriel-form#demos',
        ]);
});

// NavigationGroup::extraSidebarAttributes() and extraTopbarAttributes(): the bag rides the group node, and only on the group that declares one.
it('sends the Components group\'s sidebar and topbar attribute bags and no other group\'s', function () {
    $groups = collect(shopProps('/oriel-check')['orielNavigation']['groups']);

    expect($groups->firstWhere('label', 'Components'))->toMatchArray(['extraSidebarAttributes' => ['data-nav-group' => 'components'], 'extraTopbarAttributes' => ['data-nav-group' => 'components']])
        ->and($groups->firstWhere('label', 'Shop'))->not->toHaveKey('extraSidebarAttributes');
});
