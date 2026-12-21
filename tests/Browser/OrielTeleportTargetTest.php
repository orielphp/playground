<?php

declare(strict_types=1);

/**
 * createOriel({ teleportTo }): a page opts in with ?overlays=wrapper, which names #oriel-overlays,
 * inside the themed wrapper #oriel-theme. An overlay that stayed on the body would sit outside the
 * wrapper and miss every token the wrapper redefines, which is the whole reason for the option.
 * Without the query the app boots with no option, which is the path every other application takes.
 *
 * One flow, because each fact is only true of the same open dialog: a dialog and a select inside it
 * take the wrapper's token, focus stays trapped, Escape closes the select and then the dialog, the
 * dialog stacks above the page, and a right to left document still mirrors it.
 */
const WRAPPER_RED = 'rgb(255, 0, 0)';

it('draws a dialog and a select inside the themed wrapper, trapped, stacked and mirrored', function (string $mode) {
    $page = withoutMotion(visit('/oriel-reactive?overlays=wrapper')->{$mode}());

    // The wrapper redefines the token the overlays paint with. A probe on the body, outside the
    // wrapper, is the control: it reads the same token and must not see the override.
    $page->script(<<<'JS'
        (() => {
            document.getElementById('oriel-theme').style.setProperty('--popover', 'rgb(255, 0, 0)');
            const probe = document.createElement('div');
            probe.id = 'outside-probe';
            probe.style.backgroundColor = 'var(--popover)';
            document.body.appendChild(probe);
        })()
    JS);
    $paint = fn (string $selector) => $page->script('(() => { const e = document.querySelector('.json_encode($selector).'); return e ? getComputedStyle(e).backgroundColor : null; })()');

    expect($paint('#outside-probe'))->not->toBe(WRAPPER_RED);

    // A row's refund modal, which is modal: the estimate modal on this page is click through, so it
    // neither traps focus nor hides the page.
    $page->click('[data-slot="table-body"] tr:first-child button:has-text("Refund")')->assertVisible('[role="dialog"] [data-oriel-select="reason"]');
    awaitDialogOpen($page);

    $dialog = '[role="dialog"]';
    $inside = fn (string $selector) => $page->script('(() => { const e = document.querySelector('.json_encode($selector).'); return e ? e.closest("#oriel-overlays") !== null && e.closest("#oriel-theme") !== null : null; })()');

    expect($inside($dialog))->toBeTrue()
        ->and($paint($dialog))->toBe(WRAPPER_RED);

    // Stacking: the dialog is what a point on it hits, and the backdrop is what a point on the page hits.
    expect($page->script('(() => { const r = document.querySelector("[role=dialog]").getBoundingClientRect(); return document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)?.closest("[role=dialog]") !== null; })()'))->toBeTrue()
        ->and($page->script('document.elementFromPoint(4, 4)?.getAttribute("data-slot")'))->toBe('dialog-overlay');

    // A select opened inside the dialog lands in the wrapper too, above the dialog.
    $page->click($dialog.' [data-oriel-select="reason"]')->assertVisible('[role="listbox"]');

    expect($inside('[role="listbox"]'))->toBeTrue()
        ->and($paint('[role="listbox"]'))->toBe(WRAPPER_RED)
        ->and($page->script('(() => { const r = document.querySelector("[role=listbox]").getBoundingClientRect(); return document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)?.closest("[role=listbox]") !== null; })()'))->toBeTrue();

    // Escape closes the select first and leaves the dialog open.
    $page->keys('[role="listbox"]', 'Escape');
    eventually(fn () => expect($page->script('document.querySelector("[role=listbox]") === null'))->toBeTrue());
    expect($page->script('document.querySelector("[role=dialog]") !== null'))->toBeTrue();

    // Focus stays in the dialog however far the reader tabs.
    foreach (range(1, 8) as $_) {
        $page->keys($dialog, 'Tab');
        expect($page->script('document.activeElement?.closest("[role=dialog]") !== null'))->toBeTrue('focus left the dialog');
    }

    // Right to left, set live: the close control moves to the inline end, which is the left.
    $closeCenter = fn () => $page->script('(() => { const d = document.querySelector("[role=dialog]").getBoundingClientRect(); const c = document.querySelector("[role=dialog] [data-slot=dialog-close]").getBoundingClientRect(); return c.x + c.width / 2 - (d.x + d.width / 2); })()');
    expect($closeCenter())->toBeGreaterThan(0);
    $page->script('document.documentElement.dir = "rtl"');
    eventually(fn () => expect($closeCenter())->toBeLessThan(0));
    expect($page->script('getComputedStyle(document.querySelector("[role=dialog]")).direction'))->toBe('rtl');

    // Escape closes the dialog.
    $page->keys($dialog, 'Escape');
    eventually(fn () => expect($page->script('document.querySelector("[role=dialog]") === null'))->toBeTrue());
    $page->assertNoJavaScriptErrors();
})->with(['inLightMode', 'inDarkMode']);

it('leaves the overlays on the body when the page does not opt in', function (string $mode) {
    $page = withoutMotion(visit('/oriel-reactive')->{$mode}());

    $page->click('[data-slot="table-body"] tr:first-child button:has-text("Refund")')->assertVisible('[role="dialog"]');
    awaitDialogOpen($page);

    expect($page->script('(() => { const d = document.querySelector("[role=dialog]"); return [d.closest("#oriel-overlays") === null, d.closest("#oriel-theme") === null]; })()'))->toBe([true, true]);
    $page->assertNoJavaScriptErrors();
})->with(['inLightMode', 'inDarkMode']);
