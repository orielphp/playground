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
