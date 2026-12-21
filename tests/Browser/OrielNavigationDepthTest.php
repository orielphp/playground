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
    eventually(fn () => expect($page->script('[...document.querySelectorAll(\''.NAV_ITEM.'[aria-current="page"]\')].map((a) => a.getAttribute("href")).sort()'))->toBe(['/oriel-wizard', '/oriel-wizard#steps']));
    expect($page->script($iconOf('/oriel-notifications')))->not->toContain('lucide-bell-ring');

    // The external item is a plain anchor into a new tab.
    $external = NAV_ITEM.'[href="https://oriel.mintlify.site"]';
    $page->assertAttribute($external, 'target', '_blank');
    $page->assertAttribute($external, 'rel', 'noopener');
});

/** The first link of the Blog group, and the group's header button. */
const NAV_BLOG_HEADER = 'button[data-slot="sidebar-group-label"][aria-expanded]';

/** Geometry of what the toggle hides: the group's links, their height and whether the keyboard reaches them. */
function navBlogLinks(): string
{
    return <<<'JS'
        (() => {
            const header = [...document.querySelectorAll('button[data-slot="sidebar-group-label"]')].find((b) => b.textContent.includes('Blog'));
            const content = document.getElementById(header.getAttribute('aria-controls'));
            const links = content ? [...content.querySelectorAll('a')] : [];
            return {
                expanded: header.getAttribute('aria-expanded'),
                content: content === null ? null : content.getBoundingClientRect().height,
                links: links.length,
                focusable: links.filter((a) => a.getClientRects().length > 0 && getComputedStyle(a).visibility !== 'hidden').length,
                stored: localStorage.getItem('oriel.shell.collapsedGroups'),
            };
        })()
    JS;
}

it('collapses a group, keeps it collapsed across a reload, and scans clean open and closed', function (string $mode) {
    User::factory()->create(['email' => 'reader@example.com']);
    $page = withoutMotion(visit('/oriel-check?as=reader@example.com'));
    $header = '[...document.querySelectorAll(\'button[data-slot="sidebar-group-label"]\')].find((b) => b.textContent.includes("Blog"))';

    $open = $page->script(navBlogLinks());
    expect($open['expanded'])->toBe('true')
        ->and($open['content'])->toBeGreaterThan(40)
        ->and($open['links'])->toBe(3)
        ->and($open['focusable'])->toBe(3)
        ->and(json_decode($open['stored'] ?? '{}', true))->toBe([]);
    $page->assertNoAccessibilityIssues();

    // The reader folds the group by keyboard: focus the header, press Enter.
    $page->script($header.'.focus()');
    $page->keys(NAV_BLOG_HEADER.':focus', ['Enter']);
    eventually(fn () => expect($page->script(navBlogLinks())['expanded'])->toBe('false'));

    $closed = $page->script(navBlogLinks());
    expect($closed['links'])->toBe(0)
        ->and($closed['focusable'])->toBe(0)
        ->and(json_decode($closed['stored'], true))->toBe(['Blog' => true]);
    $page->assertNoAccessibilityIssues();

    // A real reload: the group paints closed from storage.
    $page->navigate('/oriel-check');
    awaitMounted($page);
    $after = $page->script(navBlogLinks());
    expect($after['expanded'])->toBe('false')
        ->and($after['links'])->toBe(0);

    // Open again: the links return at their height and the reader's choice is stored as open.
    $page->script($header.'.click()');
    eventually(fn () => expect($page->script(navBlogLinks())['expanded'])->toBe('true'));
    $reopened = $page->script(navBlogLinks());
    expect($reopened['content'])->toBeGreaterThan(40)
        ->and($reopened['focusable'])->toBe(3);
})->with(['light', 'dark']);

/** Where the parent's link and its first child's link sit, as the browser lays them out. */
function navParentGeometry(): string
{
    return <<<'JS'
        (() => {
            const rect = (href) => { const a = document.querySelector('a[data-slot="shell-item"][href="' + href + '"]'); return a === null ? null : a.getBoundingClientRect(); };
            const parent = rect('/oriel-form#demos');
            const child = rect('/oriel-wizard#steps');
            const sub = document.querySelector('[data-slot="sidebar-menu-sub"]');
            return {
                children: sub === null ? 0 : sub.querySelectorAll('a').length,
                subVisible: sub !== null && sub.getClientRects().length > 0,
                parentVisible: parent !== null && parent.width > 0,
                inset: child === null || parent === null ? null : (document.documentElement.dir === 'rtl' ? parent.right - child.right : child.left - parent.left),
                current: [...document.querySelectorAll('a[data-slot="shell-item"][aria-current="page"]')].map((a) => a.getAttribute('href')).sort(),
            };
        })()
    JS;
}

it('draws the children under their parent, indented from the logical start, and hides them in the rail', function (string $mode) {
    $page = withoutMotion(visit('/oriel-wizard'));

    // Left to right: the child's link starts to the right of its parent's, and the parent holding it is not itself current.
    $ltr = $page->script(navParentGeometry());
    expect($ltr['children'])->toBe(2)
        ->and($ltr['inset'])->toBeGreaterThan(12)
        ->and($ltr['current'])->toBe(['/oriel-wizard', '/oriel-wizard#steps']);
    $page->assertNoAccessibilityIssues();

    // Right to left: the same indent on the other side.
    $page->script('document.documentElement.dir = "rtl"');
    $rtl = $page->script(navParentGeometry());
    expect($rtl['inset'])->toBeGreaterThan(12);

    // The rail has no room for a sub menu: the parent stays, the children go.
    $page->script('document.documentElement.dir = "ltr"');
    $page->click('[data-slot="sidebar-trigger"]');
    eventually(fn () => expect($page->script(navParentGeometry()))->toMatchArray(['subVisible' => false, 'parentVisible' => true]));
})->with(['light', 'dark']);
