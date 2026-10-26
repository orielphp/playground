<?php

declare(strict_types=1);

use App\Models\Project;
use Oriel\Oriel\Page;

// A menu hidden for some rows, holding a member that reads nothing from its row. The menu is
// drawn only on the rows that keep it, and the member's round trip names the row it was opened
// from, which is what lets the server refuse a round trip for a row the menu hides. The second
// is something the client does, so the pin reads the request beside what the reader sees.

const ROW_GROUPS_PROBE_JS = <<<'JS'
(function () {
    if (window.__rowGroupsProbe) { return; }
    window.__rowGroupsProbe = true;
    window.__rowGroupsCalls = [];

    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this.__call = { method: method, url: String(url), body: null };
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        if (this.__call) {
            this.__call.body = typeof body === 'string' ? body : null;
            window.__rowGroupsCalls.push(this.__call);
        }
        return send.apply(this, arguments);
    };
})();
JS;

function rowGroupsSeed(): array
{
    return [
        Project::factory()->create(['name' => 'Alpha live', 'status' => 'active']),
        Project::factory()->create(['name' => 'Charlie shipped', 'status' => 'done']),
    ];
}

it('draws the menu on the rows that keep it and passes axe in both modes', function (string $mode) {
    rowGroupsSeed();

    $page = withoutMotion(visit('/oriel-row-groups')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}())
        ->assertSee('Alpha live')
        ->assertSee('Charlie shipped')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    expect($page->script('Array.from(document.querySelectorAll("button")).filter(function (b) { return b.textContent.trim() === "Notes"; }).length'))->toBe(1);
})->with(['light', 'dark']);

it('names the row it was opened from when the member round trips', function () {
    [$live] = rowGroupsSeed();

    $page = withoutMotion(visit('/oriel-row-groups')->inLightMode());
    $page->script(ROW_GROUPS_PROBE_JS);

    $page->click('button:has-text("Notes")')
        ->click('[role="menuitem"]:has-text("Quick note")')
        ->assertSee('Note')
        ->assertNoJavaScriptErrors();

    $page->assertScript('window.__rowGroupsCalls.some((call) => call.url.includes('.json_encode(Page::REACTIVE_SEGMENT).'))', true);

    $bodies = array_values(array_map(
        static fn (array $call): array => json_decode((string) $call['body'], true) ?? [],
        array_filter((array) ($page->script('window.__rowGroupsCalls') ?? []), static fn (array $call): bool => str_contains($call['url'], Page::REACTIVE_SEGMENT)),
    ));

    expect($bodies)->not->toBe([])
        ->and($bodies[0][Page::REACTIVE_KEY][Page::REACTIVE_ACTION_KEY])->toBe('quick-note')
        ->and($bodies[0][Page::REACTIVE_KEY][Page::REACTIVE_RECORD_KEY])->toBe((string) $live->getKey());
});

it('sizes a labelled row group trigger to its label rather than the icon square', function () {
    rowGroupsSeed();

    $page = withoutMotion(visit('/oriel-row-groups')->inLightMode())->assertSee('Alpha live');

    // Painted geometry: a 28px square clips "Notes", so the label's own box overflows the button.
    $box = $page->script(
        '(() => { const b = [...document.querySelectorAll("button")].find((el) => el.textContent.trim() === "Notes");'
        .' return { width: Math.round(b.getBoundingClientRect().width), scroll: b.scrollWidth, client: b.clientWidth }; })()'
    );

    expect($box['width'])->toBeGreaterThan(28)
        ->and($box['scroll'])->toBeLessThanOrEqual($box['client']);
});

it('visits the url a member resolves from the record of its row', function () {
    rowGroupsSeed();

    $page = withoutMotion(visit('/oriel-row-groups')->inLightMode())->assertSee('Alpha live');

    $page->click('button:has-text("Notes")')
        ->click('[role="menuitem"]:has-text("Highlight")')
        ->assertQueryStringHas('highlight', 'alpha-live')
        ->assertNoJavaScriptErrors();
});
