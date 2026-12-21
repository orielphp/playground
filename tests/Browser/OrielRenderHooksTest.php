<?php

declare(strict_types=1);

// The hooked action in a table control slot: the request the client really sends (rule 9) goes
// through the call route, scoped to the page, not to the table's own URL.

const RENDER_HOOK_POSTS = <<<'JS'
    (() => {
        window.__hookPosts = [];
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) { this.__call = { method: String(method).toUpperCase(), url: new URL(String(url), location.href) }; return open.apply(this, arguments); };
        XMLHttpRequest.prototype.send = function () {
            if (this.__call && this.__call.method === 'POST') {
                window.__hookPosts.push(this.__call.url.pathname);
            }
            return send.apply(this, arguments);
        };
    })()
JS;

it('runs an action a table control hook draws through the page call route', function (string $mode) {
    $page = withoutMotion(visit('/oriel-render-hooks')->{$mode}())->assertSee('toolbar-after');
    $page->script(RENDER_HOOK_POSTS);

    $page->click('button:has-text("Sync brands")');

    eventually(fn () => expect($page->script('window.__hookPosts'))->toContain('/oriel-render-hooks/_oriel/call/sync-brands'));

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

// A chrome hook is drawn by the persistent shell: its action goes through the page's call route
// under the hook's region, its modal opens and answers there, and a real visit to another page
// drops the hooked nodes with the page's props.
it('runs a footer hook\'s action through its region and drops the hooked nodes on a visit', function (string $mode) {
    $page = withoutMotion(visit('/oriel-render-hooks?hooks')->{$mode}())->assertSee('body.start')->assertSee('content.end')->assertSee('footer');
    $page->script(RENDER_HOOK_POSTS);

    $page->click('button:has-text("Leave a note")')
        ->fill(fieldControl('Note'), 'from the footer')
        ->click('[role="dialog"] button[type="submit"]');

    eventually(fn () => expect($page->script('window.__hookPosts'))->toContain('/oriel-render-hooks/_oriel/call/leave-note'));
    $page->assertSee('Noted: from the footer');

    $page->click('a[data-slot="shell-item"]:has-text("Filters")')->assertPathIs('/oriel-filter-placement');

    eventually(fn () => expect($page->script("document.body.innerText.includes('content.end') || document.body.innerText.includes('body.end')"))->toBeFalse());

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);
