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

// Computed geometry (rule 3c) for the shell points: each badge is inside the viewport's width and
// is the topmost element at its centre, so nothing, the fixed sidebar included, covers it, and the
// hooks leave the content column's left edge and width as they were without them.
const CHROME_BADGES = ['body.start', 'layout.start', 'content.before', 'content.start', 'content.end', 'content.after', 'footer', 'layout.end', 'body.end'];

function chromeScenario(string $scenario, string $query)
{
    $url = '/oriel-render-hooks'.$query.($scenario === 'top' ? ($query === '' ? '?' : '&').'shell=top' : '');
    $page = withoutMotion(visit($url)->inLightMode());

    if ($scenario === 'rail') {
        $page->script('document.cookie = "sidebar_state=false; path=/"');
        $page->refresh();
        $page->assertAttribute('[data-slot="sidebar"]', 'data-state', 'collapsed');
    }

    if ($scenario === 'phone') {
        resizeAndSettle($page, 390, 844);
    }

    if ($scenario === 'rtl') {
        $page->script('document.documentElement.dir = "rtl"');
        $page->assertScript('getComputedStyle(document.body).direction', 'rtl');
    }

    return $page;
}

function chromeProbe($page): array
{
    return $page->script(<<<'JS'
        (() => {
            const labels = ['body.start', 'layout.start', 'content.before', 'content.start', 'content.end', 'content.after', 'footer', 'layout.end', 'body.end'];
            const find = (text) => [...document.querySelectorAll('*')].find((e) => e.children.length === 0 && e.textContent.trim() === text);
            const badges = {};
            for (const label of labels) {
                const el = find(label);
                if (!el) { badges[label] = null; continue; }
                el.scrollIntoView({ block: 'center' });
                const b = el.getBoundingClientRect();
                const top = document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2);
                badges[label] = { left: b.left, right: b.right, inside: b.left >= 0 && b.right <= innerWidth, topmost: !!top && (el.contains(top) || top.contains(el)) };
            }
            window.scrollTo(0, 0);
            const limit = document.querySelector('[data-slot="shell-content-limit"]').getBoundingClientRect();
            return { badges, column: { x: limit.x, width: limit.width } };
        })()
    JS);
}

it('draws every shell point in view, uncovered, and leaves the content column where it was', function (string $scenario) {
    $without = chromeProbe(chromeScenario($scenario, ''))['column'];

    $page = chromeScenario($scenario, '?hooks');
    $with = chromeProbe($page);

    foreach (CHROME_BADGES as $badge) {
        expect($with['badges'][$badge])->not->toBeNull("{$badge} is drawn")
            ->and($with['badges'][$badge]['inside'])->toBeTrue("{$badge} is inside the viewport's width")
            ->and($with['badges'][$badge]['topmost'])->toBeTrue("{$badge} is not covered");
    }

    expect($with['column'])->toEqual($without);

    $page->assertNoAccessibilityIssues();
})->with(['sidebar', 'top', 'rail', 'phone', 'rtl']);
