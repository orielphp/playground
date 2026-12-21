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
