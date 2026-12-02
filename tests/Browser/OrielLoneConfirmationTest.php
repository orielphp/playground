<?php

declare(strict_types=1);

use App\Models\Project;

function openLoneDeleteConfirmation()
{
    Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active']);

    return withoutMotion(visit('/oriel-projects')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child >> text=Delete')
        ->assertVisible('[role="alertdialog"]');
}

it('scans a lone confirmation through the axe gate', function () {
    openLoneDeleteConfirmation()
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('keeps focus inside a lone confirmation while the chrome beneath it is aria-hidden', function () {
    $page = openLoneDeleteConfirmation();

    $where = <<<'JS'
(() => {
  const a = document.activeElement;
  const d = document.querySelector('[role="alertdialog"]');
  return { inDialog: !!(d && d.contains(a)), hidden: !!a.closest('[aria-hidden="true"]') };
})()
JS;

    // reka hides the chrome behind the dialog once it has mounted, not in the paint that draws it.
    awaitDialogOpen($page);

    $hidden = $page->script('document.querySelectorAll(\'[data-aria-hidden="true"]\').length');
    $dialogFocusables = $page->script(
        "document.querySelectorAll('[role=\"alertdialog\"] :is(button,a[href],input,select,textarea,[tabindex]:not([tabindex=\"-1\"]))').length"
    );

    expect($hidden)->toBeGreaterThan(0)
        ->and($dialogFocusables)->toBeGreaterThan(0);

    $steps = $dialogFocusables + 4;

    foreach (['Tab', 'Shift+Tab'] as $key) {
        for ($i = 0; $i < $steps; $i++) {
            $page->keys(':focus', [$key]);
            $state = $page->script($where);

            expect($state['inDialog'])->toBeTrue("{$key} step {$i} left the confirmation")
                ->and($state['hidden'])->toBeFalse("{$key} step {$i} landed on aria-hidden content");
        }
    }

    $reclaimed = settledScript($page, <<<'JS'
(async () => {
  const d = document.querySelector('[role="alertdialog"]');
  const nodes = [
    document.querySelector('a[data-slot="shell-item"]'),
    document.querySelector('[data-slot="shell-theme-switcher"]'),
  ];
  const out = [];
  for (const n of nodes) {
    const aria = !!n.closest('[aria-hidden="true"]');
    n.focus();
    await new Promise((r) => setTimeout(r, 0));
    const tick = d.contains(document.activeElement);
    // The 100ms is the behaviour under test: a deferred focus reclaim that fires after the tick.
    await new Promise((r) => setTimeout(r, 100));
    out.push({ aria, tick, later: d.contains(document.activeElement) });
  }
  return out;
})()
JS);

    foreach ($reclaimed as $probe) {
        expect($probe)->toBe(['aria' => true, 'tick' => true, 'later' => true]);
    }

    $page->keys('[role="alertdialog"]', ['Escape']);
    $page->assertMissing('[role="alertdialog"]');

    $control = settledScript($page, <<<'JS'
(async () => {
  const n = document.querySelector('[data-slot="shell-theme-switcher"]');
  n.focus();
  // Same deferred window as the probe above, so the control waits as long as the reclaim could.
  await new Promise((r) => setTimeout(r, 100));
  return document.activeElement === n;
})()
JS);

    expect($control)->toBeTrue('positive control: with no dialog, focus() must land on the chrome node');
});
