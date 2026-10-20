<?php

declare(strict_types=1);

// An action group's menu opens against its trigger, with and without a tooltip on the group. A
// tooltip wrapped around the menu's trigger took the menu's popper anchor, and the menu opened
// detached at the page's top left while every presence check still passed, so the claim here is
// painted geometry: the menu's top edge sits the offset below the trigger and, end aligned, its
// right edge on the trigger's.

/**
 * The open menu's and its trigger's boxes, read once two frames agree, so the floating position
 * has settled rather than being sampled mid placement.
 *
 * @return array{menuTop: float, menuRight: float, triggerBottom: float, triggerRight: float, expanded: string|null, tooltip: bool}
 */
function groupMenuGeometry(mixed $page, string $triggerLabel): array
{
    $label = json_encode($triggerLabel);

    return $page->script(<<<JS
        (async () => {
            const frame = () => new Promise((resolve) => requestAnimationFrame(() => resolve()));
            const read = () => {
                const menu = document.querySelector('[data-slot="dropdown-menu-content"]');
                const trigger = [...document.querySelectorAll('[data-slot="dropdown-menu-trigger"]')]
                    .find((el) => el.textContent.trim() === {$label});

                if (!menu || !trigger) {
                    return null;
                }

                const m = menu.getBoundingClientRect();
                const t = trigger.getBoundingClientRect();

                return {
                    menuTop: m.top,
                    menuRight: m.right,
                    triggerBottom: t.bottom,
                    triggerRight: t.right,
                    expanded: trigger.getAttribute('aria-expanded'),
                    tooltip: trigger.hasAttribute('data-grace-area-trigger'),
                };
            };

            let last = null;

            for (let i = 0; i < 120; i++) {
                await frame();
                const now = read();

                if (now !== null && last !== null && JSON.stringify(now) === JSON.stringify(last)) {
                    return now;
                }

                last = now;
            }

            return last;
        })()
    JS);
}

it('opens a group menu with a tooltip under its trigger, end aligned at its offset', function () {
    $page = withoutMotion(visit('/oriel-users?sort=name')->inLightMode());

    $page->click('[data-slot="table-header-region"] >> text="Workspace"')
        ->assertSee('Export CSV');

    $geometry = groupMenuGeometry($page, 'Workspace');

    // The Workspace group carries tooltip('Exports and billing'), dropdownPlacement('bottom-end')
    // and dropdownOffset(8).
    expect($geometry['tooltip'])->toBeTrue()
        ->and($geometry['expanded'])->toBe('true')
        ->and($geometry['menuTop'] - $geometry['triggerBottom'])->toBeGreaterThanOrEqual(6)->toBeLessThanOrEqual(10)
        ->and(abs($geometry['menuRight'] - $geometry['triggerRight']))->toBeLessThan(2);

    $page->assertNoJavaScriptErrors();
});

it('opens a group menu without a tooltip under its trigger, end aligned at the default offset', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $page->click('More actions')
        ->assertSee('Danger zone');

    $geometry = groupMenuGeometry($page, 'More actions');

    // No tooltip, no placement: the vendored panel opens below, end aligned, 4px off.
    expect($geometry['tooltip'])->toBeFalse()
        ->and($geometry['expanded'])->toBe('true')
        ->and($geometry['menuTop'] - $geometry['triggerBottom'])->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(6)
        ->and(abs($geometry['menuRight'] - $geometry['triggerRight']))->toBeLessThan(2);

    $page->assertNoJavaScriptErrors();
});
