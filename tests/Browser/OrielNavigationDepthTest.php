<?php

declare(strict_types=1);

use App\Models\User;

/**
 * ADR-0181 S1 across a real visit: the server's active answer, the active icon and the external
 * anchor, in the sidebar the browser draws.
 */
const NAV_ITEM = 'a[data-slot="shell-item"]';

it('moves the current mark, the active icon and the isActiveWhen answer with a visit', function () {
    User::factory()->create(['email' => 'reader@example.com']);
    $page = withoutMotion(visit('/oriel-check?as=reader@example.com'));
    $current = 'document.querySelector(\''.NAV_ITEM.'[aria-current="page"]\')?.getAttribute("href")';
    $iconOf = fn (string $href) => 'document.querySelector(\''.NAV_ITEM.'[href="'.$href.'"] svg\').getAttribute("class")';

    $page->assertScript($current, '/oriel-check');
    $page->assertScript('document.querySelector(\''.NAV_ITEM.'[href="/oriel-notifications"] svg\').classList.contains("lucide-bell")', true);

    // A real client visit: the active icon replaces the icon on the item the visit reached.
    $page->click(NAV_ITEM.'[href="/oriel-notifications"]');
    $page->assertPathIs('/oriel-notifications');
    eventually(fn () => expect($page->script($current))->toBe('/oriel-notifications'));
    expect($page->script($iconOf('/oriel-notifications')))->toContain('lucide-bell-ring');

    // The isActiveWhen item answers true on a page its closure names, not by its own url.
    $page->click(NAV_ITEM.'[href="/oriel-wizard"]');
    $page->assertPathIs('/oriel-wizard');
    eventually(fn () => expect($page->script('[...document.querySelectorAll(\''.NAV_ITEM.'[aria-current="page"]\')].map((a) => a.getAttribute("href")).sort()'))->toBe(['/oriel-form', '/oriel-wizard']));
    expect($page->script($iconOf('/oriel-notifications')))->not->toContain('lucide-bell-ring');

    // The external item is a plain anchor into a new tab.
    $external = NAV_ITEM.'[href="https://oriel.mintlify.site"]';
    $page->assertAttribute($external, 'target', '_blank');
    $page->assertAttribute($external, 'rel', 'noopener');
});
