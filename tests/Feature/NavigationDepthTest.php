<?php

use Inertia\Testing\AssertableInertia;

/** ADR-0181 S1: the playground's custom items, the active icon and an isActiveWhen item. */
function navigationItem(string $url, string $label): array
{
    $found = null;
    test()->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$found, $label): void {
        foreach ($page->toArray()['props']['orielNavigation']['groups'] as $group) {
            foreach ($group['items'] as $item) {
                if ($item['label'] === $label) {
                    $found = $item;
                }
            }
        }
    });

    return $found ?? [];
}

it('sends the active icon beside the icon of a page that declares one', function () {
    expect(navigationItem('/oriel-check', 'Notifications'))->toMatchArray(['icon' => 'bell', 'activeIcon' => 'bell-ring']);
});

it('lists an external item that opens in a new tab', function () {
    expect(navigationItem('/oriel-check', 'Oriel documentation'))->toMatchArray([
        'url' => 'https://oriel.mintlify.site',
        'external' => true,
    ]);
});

it('sends an isActiveWhen item active on every page its closure names, resolved per visit', function () {
    expect(navigationItem('/oriel-form', 'Form demos')['active'])->toBeTrue()
        ->and(navigationItem('/oriel-wizard', 'Form demos')['active'])->toBeTrue()
        ->and(navigationItem('/oriel-check', 'Form demos')['active'])->toBeFalse();
});

it('declares the demo groups with an icon each, in the order the sidebar draws them', function () {
    $groups = [];
    $this->get('/oriel-check')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$groups): void {
        $groups = array_filter($page->toArray()['props']['orielNavigation']['groups'], fn (array $group): bool => isset($group['label']));
    });

    expect(array_column($groups, 'icon', 'label'))->toBe([
        'Shop' => 'shopping-bag',
        'HR' => 'users',
        'Projects' => 'folder-kanban',
        'Blog' => 'newspaper',
        'Components' => 'puzzle',
    ]);
});

it('nests the Form demos children under it, each active on its own page', function () {
    $parent = navigationItem('/oriel-wizard', 'Form demos');

    expect(array_column($parent['children'], 'label'))->toBe(['Plain form', 'Wizard steps'])
        ->and(array_column($parent['children'], 'active'))->toBe([false, true])
        ->and(navigationItem('/oriel-form', 'Form demos')['children'][0]['active'])->toBeTrue();
});
