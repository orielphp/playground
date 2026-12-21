<?php

declare(strict_types=1);

use App\Models\Project;

// A table that remembers its state in the session. The behaviour is in the requests: a bare arrival
// is one redirect the browser follows (no XHR), and the reader's next sort starts from the
// restored address, so it keeps the restored search. The DOM is the consequence.

function seedSessionStateDemo(): void
{
    Project::factory()->create(['name' => 'Alpha live', 'status' => 'active']);
    Project::factory()->create(['name' => 'Beta live', 'status' => 'active']);
    Project::factory()->create(['name' => 'Charlie shipped', 'status' => 'done']);
}

it('restores the remembered search on a bare arrival, and a sort after it keeps the search', function (): void {
    seedSessionStateDemo();

    $page = visit('/oriel-session-state?search=live');
    $page->assertSee('Alpha live')->assertDontSee('Charlie shipped');

    $page->navigate('/oriel-session-state');
    $page->assertSee('Alpha live')->assertDontSee('Charlie shipped');

    expect($page->script('window.location.search'))->toContain('search=live');

    $page->script(<<<'JS'
        (function () {
            window.__ssSent = [];
            var open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) {
                this.__ssUrl = String(url);
                this.__ssHeaders = {};
                return open.apply(this, arguments);
            };
            var set = XMLHttpRequest.prototype.setRequestHeader;
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                this.__ssHeaders[name.toLowerCase()] = value;
                return set.apply(this, arguments);
            };
            var send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.send = function (body) {
                window.__ssSent.push({ url: this.__ssUrl, headers: this.__ssHeaders });
                return send.call(this, body);
            };
        })()
    JS);

    $page->click('[data-slot="table-sort-column"] >> nth=0')->assertSee('Alpha live');

    $sent = (array) $page->script('window.__ssSent');

    expect($sent)->toHaveCount(1)
        ->and($sent[0]['url'])->toContain('search=live')->toContain('sort=name')
        ->and($sent[0]['headers']['x-oriel-table'])->toBe('remembered-projects');
});

it('forgets the search once the reader clears it', function (): void {
    seedSessionStateDemo();

    $page = visit('/oriel-session-state?search=live');
    $page->assertSee('Alpha live')->assertDontSee('Charlie shipped');

    $page->script("window.history.replaceState({}, '', '/oriel-session-state')");
    $page->click('[data-slot="table-sort-column"] >> nth=0');

    $page->navigate('/oriel-session-state');
    $page->assertSee('Charlie shipped');

    expect($page->script('window.location.search'))->not->toContain('search=live');
});
