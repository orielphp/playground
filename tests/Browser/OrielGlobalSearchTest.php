<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Team;
use App\Models\User;

/**
 * ADR-0052 layer 4: the host-mounted global search palette against the real
 * endpoint, at the level neither the core suite nor the renderer suite reaches.
 *
 * Rule 9 is why the request assertions are here rather than only the DOM ones.
 * Debouncing is something the CLIENT does: a server-side test proves the
 * endpoint answers `?search=` correctly and says nothing at all about whether
 * one settled term produced one request or five. Both transports are counted,
 * because the non-visit seam rides fetch and an XHR-only filter would miss it.
 */
const SEARCH_INPUT = '[data-slot="global-search-input"]';
const SEARCH_RESULTS = '[data-slot="global-search-results"]';
const SEARCH_RESULT = '[data-slot="global-search-result"]';
const SEARCH_GROUP_LABEL = '[data-slot="global-search-group-label"]';

/**
 * Two resources with genuinely different result shapes, plus the archived
 * project the D3 scoping boundary turns on.
 */
function seedGlobalSearchDemo(): void
{
    $team = Team::factory()->create(['name' => 'Platform']);

    User::factory()->create(['name' => 'Novaline Reyes', 'email' => 'novaline@example.com', 'role' => 'admin', 'team_id' => $team->id]);
    User::factory()->create(['name' => 'Unrelated Person', 'email' => 'nobody@example.com', 'role' => 'member', 'team_id' => $team->id]);

    // Matches the same term as the user above, so one search fills BOTH groups.
    Project::factory()->create(['name' => 'Novaline Rollout', 'archived_at' => null]);
    // The scoping boundary's subject: matches the term, excluded by
    // getGlobalSearchEloquentQuery()'s whereNull('archived_at').
    Project::factory()->create(['name' => 'Novaline Archive', 'archived_at' => now()]);
}

/** Requests whose URL carries the fragment, over BOTH transports. */
function searchRequestsCarrying(string $fragment): string
{
    $needle = json_encode($fragment);

    return <<<JS
    (function () {
        return window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
        }).length;
    })()
    JS;
}

it('fires ONE request for a settled term, not one per keystroke', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Reyes');

    // Rule 9: five characters typed, one request. A DOM-only assertion passes
    // identically on a palette that fetched five times.
    expect($page->script(searchRequestsCarrying('/oriel/search?search=')))->toBe(1);

    $page->assertNoJavaScriptErrors();
});

it('groups results per resource under each label, with details only where the resource declares them', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Reyes');

    // Users declares details, Projects declares none, which is the split the
    // demo exists to exercise.
    $page->assertSeeIn(SEARCH_RESULTS, 'Platform')
        ->assertSeeIn(SEARCH_RESULTS, 'Novaline Rollout')
        ->assertNoJavaScriptErrors();

    $labels = $page->script('Array.from(document.querySelectorAll(\''.SEARCH_GROUP_LABEL.'\')).map(function (n) { return n.textContent.trim(); })');

    expect($labels)->toBe(['projects', 'users']);
});

it('lands on the result\'s own url, asserted as a url rather than as a navigation', function () {
    seedGlobalSearchDemo();

    $user = User::where('name', 'Novaline Reyes')->firstOrFail();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline Reyes')
        ->waitForText('Novaline Reyes')
        ->click(SEARCH_RESULT)
        ->waitForText('Novaline Reyes');

    // The index-only UserResource overrides getGlobalSearchResultUrl() onto the
    // app's own show route, so the URL is the thing worth pinning: "it
    // navigated somewhere" passes on the wrong page just as happily.
    expect($page->script('window.location.pathname'))->toBe("/oriel-users/{$user->id}");

    $page->assertNoJavaScriptErrors();
});

it('excludes a record the scope drops, and the SAME record appears once the scope cannot apply', function () {
    seedGlobalSearchDemo();

    // The negative: the archived project is missing from results that do
    // contain its unarchived sibling, so this cannot be passing on an empty
    // panel or a term that matched nothing.
    visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout')
        ->assertSeeIn(SEARCH_RESULTS, 'Novaline Rollout')
        ->assertDontSee('Novaline Archive')
        ->assertNoJavaScriptErrors();

    // The POSITIVE CONTROL the doctrine requires: un-archive it and the very
    // same record appears. The absence above is therefore a scope doing work,
    // not a record that was never reachable.
    Project::where('name', 'Novaline Archive')->update(['archived_at' => null]);

    visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Archive')
        ->assertSeeIn(SEARCH_RESULTS, 'Novaline Archive')
        ->assertNoJavaScriptErrors();
});

it('walks results with the keyboard and opens the active one on Enter', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout');

    // aria-activedescendant is the pinned property, because that is what
    // assistive tech reads; a highlight class would pass with no semantics.
    $active = $page->keys(SEARCH_INPUT, ['ArrowDown'])
        ->script('document.querySelector(\''.SEARCH_INPUT.'\').getAttribute("aria-activedescendant")');

    expect($active)->not->toBeNull();

    $page->keys(SEARCH_INPUT, ['Enter'])->waitForText('Novaline Rollout');

    expect($page->script('window.location.pathname'))->toContain('/oriel-projects/');
});

it('says so when a term matches nothing, rather than showing an empty panel', function () {
    seedGlobalSearchDemo();

    visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'zzzznothing')
        ->waitForText('No search results found.')
        ->assertNoJavaScriptErrors();
});

// --- Accessibility, all three panel states, both modes -------------------

it('is axe-clean with the palette open on results, in light', function () {
    seedGlobalSearchDemo();

    withoutMotion(visit('/oriel-check')->inLightMode())
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Reyes')
        ->assertNoAccessibilityIssues();
});

it('is axe-clean with the palette open on results, in dark', function () {
    seedGlobalSearchDemo();

    withoutMotion(visit('/oriel-check')->inDarkMode())
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Reyes')
        ->assertNoAccessibilityIssues();
});

it('is axe-clean on the empty state, both modes', function () {
    seedGlobalSearchDemo();

    withoutMotion(visit('/oriel-check')->inLightMode())
        ->type(SEARCH_INPUT, 'zzzznothing')
        ->waitForText('No search results found.')
        ->assertNoAccessibilityIssues();

    withoutMotion(visit('/oriel-check')->inDarkMode())
        ->type(SEARCH_INPUT, 'zzzznothing')
        ->waitForText('No search results found.')
        ->assertNoAccessibilityIssues();
});

it('is axe-clean on the loading state, both modes', function () {
    seedGlobalSearchDemo();

    // Asserted BEFORE the debounce elapses, which is the only window the
    // loading state exists in. waitForText on the loading copy is what makes
    // this deterministic rather than a race.
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Searching…')
        ->assertNoAccessibilityIssues();

    withoutMotion(visit('/oriel-check')->inDarkMode())
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Searching…')
        ->assertNoAccessibilityIssues();
});

// ---- ADR-0071: the field suffix ----
it('draws the derived shortcut hint inside the field, without letting it cover the text a reader types', function () {
    $page = visit('/oriel-check')->inLightMode();

    $page->assertVisible('[data-slot="global-search-suffix"]');

    // Geometry, not presence (rule 3c). A hint painted OVER the input's text
    // area passes an existence assertion and is unusable, and one painted
    // outside the field passes it too.
    $box = json_decode((string) $page->script(<<<'JS'
        (() => {
            const input = document.querySelector('[data-slot="global-search-input"]');
            const hint = document.querySelector('[data-slot="global-search-suffix"]');
            const i = input.getBoundingClientRect();
            const h = hint.getBoundingClientRect();
            return JSON.stringify({
                inputRight: Math.round(i.right),
                inputLeft: Math.round(i.left),
                hintLeft: Math.round(h.left),
                hintRight: Math.round(h.right),
                // The padding the field reserves on its trailing edge.
                padEnd: parseFloat(getComputedStyle(input).paddingRight),
                hintWidth: Math.round(h.width),
                pointerEvents: getComputedStyle(hint).pointerEvents,
            });
        })()
    JS), true);

    // Inside the field, at its trailing edge.
    expect($box['hintRight'])->toBeLessThanOrEqual($box['inputRight']);
    expect($box['hintLeft'])->toBeGreaterThan($box['inputLeft']);
    // And the field actually reserves room for it, so typed text stops short of
    // the hint rather than sliding under it.
    expect($box['padEnd'])->toBeGreaterThanOrEqual($box['hintWidth']);
    // A hint that can be clicked steals the click that should focus the field.
    expect($box['pointerEvents'])->toBe('none');
});

it('keeps the hint out of the accessibility tree and states the shortcut on the field instead', function () {
    $page = visit('/oriel-check')->inLightMode();

    $page->assertAttribute('[data-slot="global-search-suffix"]', 'aria-hidden', 'true')
        ->assertAttribute(SEARCH_INPUT, 'aria-keyshortcuts', 'Meta+K Control+K')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('draws the hint legibly in dark mode too', function () {
    $page = visit('/oriel-check')->inDarkMode();

    $page->assertVisible('[data-slot="global-search-suffix"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ---- ADR-0078: actions on a result -------------------------------------

const SEARCH_ACTION = '[data-slot="global-search-result-action"]';
const SEARCH_ACTION_CONTROL = '[data-slot="global-search-result-action-control"]';

/**
 * Layer 4 for the grid popup. What the unit tests cannot reach is the thing
 * that made this an M rather than an S: whether the roles a real browser
 * computes let an anchor sit inside a result at all. ADR-0072 D1b measured a
 * `nested-interactive` violation on every option with the listbox popup, so
 * these are the tests that say the grid one does not have it.
 */
it('draws a grid popup whose result rows carry their own action cells', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout');

    $shape = $page->script(<<<'JS'
    (function () {
        var box = document.querySelector('[data-slot="global-search-listbox"]');
        var rows = Array.prototype.slice.call(document.querySelectorAll('[data-slot="global-search-result"]'));

        return JSON.stringify({
            container: box.getAttribute('role'),
            haspopup: document.querySelector('[data-slot="global-search-input"]').getAttribute('aria-haspopup'),
            groups: Array.prototype.map.call(document.querySelectorAll('[data-slot="global-search-group"]'), function (g) { return g.getAttribute('role'); }),
            rows: rows.map(function (r) { return r.getAttribute('role'); }),
            // Ragged on purpose: Users declares no actions, Projects declares two.
            actions_per_row: rows.map(function (r) { return r.querySelectorAll('[data-slot="global-search-result-action"]').length; }),
            // The structural fact the listbox popup could not carry.
            anchors: document.querySelectorAll('[data-slot="global-search-result-action-control"][href]').length,
            buttons: document.querySelectorAll('button[data-slot="global-search-result-action-control"]').length,
        });
    })()
    JS);

    $shape = json_decode(is_string($shape) ? $shape : (string) json_encode($shape), true);

    expect($shape['container'])->toBe('grid');
    expect($shape['haspopup'])->toBe('grid');
    expect($shape['groups'])->each->toBe('rowgroup');
    expect($shape['rows'])->each->toBe('row');

    // Two users with no actions, one project with two.
    expect($shape['actions_per_row'])->toContain(0)->toContain(2);
    expect($shape['anchors'])->toBe(1);
    expect($shape['buttons'])->toBe(1);

    $page->assertNoJavaScriptErrors();
});

it('walks into a row\'s action cells with real arrow keys, and back out again', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout');

    // aria-activedescendant is the pinned property throughout, because that is
    // what assistive tech reads; a highlight class would pass with no semantics.
    $read = <<<'JS'
    (function () {
        var id = document.querySelector('[data-slot="global-search-input"]').getAttribute('aria-activedescendant');
        var el = id ? document.getElementById(id) : null;
        return JSON.stringify({ role: el && el.getAttribute('role'), name: el && el.textContent.trim() });
    })()
    JS;

    // Walk to the projects row, which is the one carrying actions.
    $page->keys(SEARCH_INPUT, ['ArrowDown'])->keys(SEARCH_INPUT, ['ArrowDown'])->keys(SEARCH_INPUT, ['ArrowDown']);

    $onRow = json_decode((string) $page->script($read), true);
    expect($onRow['role'])->toBe('gridcell');
    // The TITLE cell, not the row: a row's accessible name would concatenate
    // its action labels, so this assertion is also what pins the announcement.
    expect($onRow['name'])->toBe('Novaline Rollout');

    $page->keys(SEARCH_INPUT, ['ArrowRight']);
    expect(json_decode((string) $page->script($read), true))->toMatchArray(['role' => 'gridcell', 'name' => 'Edit']);

    $page->keys(SEARCH_INPUT, ['ArrowRight']);
    expect(json_decode((string) $page->script($read), true))->toMatchArray(['role' => 'gridcell', 'name' => 'Archive']);

    // Wraps back inside the row rather than rolling into another record.
    $page->keys(SEARCH_INPUT, ['ArrowRight']);
    expect(json_decode((string) $page->script($read), true))->toMatchArray(['name' => 'Novaline Rollout']);

    $page->assertNoJavaScriptErrors();
});

it('leaves the caret alone until a row is active, which is the whole absorbability question', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Reyes');

    // No row active: left/right are text editing and the caret moves. This is
    // the parity row's inherited falsifier, asserted with real key presses
    // because a programmatic instrument answers a different question
    // (the ADR-0033 amendment's lesson, item 4 of the ninth election).
    $page->keys(SEARCH_INPUT, ['ArrowLeft'])->keys(SEARCH_INPUT, ['ArrowLeft']);

    $moved = $page->script('(function(){var i=document.querySelector(\''.SEARCH_INPUT.'\');return JSON.stringify({start:i.selectionStart,len:i.value.length});})()');
    $moved = json_decode(is_string($moved) ? $moved : (string) json_encode($moved), true);

    expect($moved['start'])->toBe($moved['len'] - 2);

    // With a row active the same key belongs to the grid and the caret holds.
    $page->keys(SEARCH_INPUT, ['ArrowDown']);
    $before = $page->script('document.querySelector(\''.SEARCH_INPUT.'\').selectionStart');
    $page->keys(SEARCH_INPUT, ['ArrowRight']);
    $after = $page->script('document.querySelector(\''.SEARCH_INPUT.'\').selectionStart');

    expect($after)->toBe($before);

    $page->assertNoJavaScriptErrors();
});

it('lands on the navigating action\'s own url, which is not the result\'s', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout');

    // Rule 9: the anchor's href is asserted as a url rather than by navigating,
    // and it must differ from the row's own link, or the action is a duplicate.
    $urls = $page->script(<<<'JS'
    (function () {
        var row = document.querySelector('[data-slot="global-search-result-action"]').closest('[data-slot="global-search-result"]');
        return JSON.stringify({
            action: row.querySelector('a[data-slot="global-search-result-action-control"]').getAttribute('href'),
        });
    })()
    JS);

    $urls = json_decode(is_string($urls) ? $urls : (string) json_encode($urls), true);

    expect($urls['action'])->toContain('/edit');

    $page->assertNoJavaScriptErrors();
});

it('archives through the non-visit seam on a real click, and the record is gone from the next search', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout');

    // A REAL click, not a script call. Rule 6: this is the mutating half, and
    // the ADR-0033 amendment recorded a write that passed both Pest layers and
    // 419'd on every live click, so the live click is the only instrument that
    // answers whether CSRF is carried.
    $page->click('button'.SEARCH_ACTION_CONTROL)->waitForText('Project archived');

    // Rule 9: the request itself, over both transports, asserted as a POST to
    // the archive route rather than inferred from the toast.
    expect($page->script(<<<'JS'
    (function () {
        return window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf('/archive') !== -1;
        }).length;
    })()
    JS))->toBe(1);

    // The write really happened, and it happened to the record the row named.
    expect(Project::query()->where('name', 'Novaline Rollout')->whereNotNull('archived_at')->exists())->toBeTrue();

    // And now the scoping boundary and the write demonstrate each other: the
    // archived project is excluded from search, so a fresh term cannot find it.
    $page->type(SEARCH_INPUT, 'Novaline Rollout')->waitForText('No search results found.');

    $page->assertNoJavaScriptErrors();
});

it('is axe-clean with the grid popup open on results, both modes, with no exclusions', function () {
    seedGlobalSearchDemo();

    // The measurement that moved this row from S to M, now asserted the other
    // way round. ADR-0072 D1b put ONE anchor inside a role="option" and raised
    // `nested-interactive` at serious on every option; the grid popup carries
    // two real controls per row and is scanned by the ORDINARY helper, so it is
    // not joining the Select-scoped `[data-aria-hidden="true"]` exclusion.
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout')
        ->assertNoAccessibilityIssues();

    withoutMotion(visit('/oriel-check')->inDarkMode())
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout')
        ->assertNoAccessibilityIssues();
});

it('is axe-clean with a cell entered, which is the state activedescendant exists in', function () {
    seedGlobalSearchDemo();

    $page = withoutMotion(visit('/oriel-check')->inLightMode())
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout');

    $page->keys(SEARCH_INPUT, ['ArrowDown'])->keys(SEARCH_INPUT, ['ArrowDown'])
        ->keys(SEARCH_INPUT, ['ArrowDown'])->keys(SEARCH_INPUT, ['ArrowRight']);

    $page->assertNoAccessibilityIssues();
});

it('keeps every action control out of the tab order, so focus stays in the field', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout');

    // An aria-activedescendant combobox keeps DOM focus on the input. A
    // tabbable control inside a transient popup would be a tab stop that
    // vanishes, so every control is tabindex="-1" and a real Tab press must
    // leave the popup rather than enter it.
    expect($page->script(<<<'JS'
    (function () {
        var controls = Array.prototype.slice.call(document.querySelectorAll('[data-slot="global-search-result-action-control"]'));
        return JSON.stringify({
            count: controls.length,
            all_untabbable: controls.every(function (c) { return c.getAttribute('tabindex') === '-1'; }),
        });
    })()
    JS))->toBe('{"count":2,"all_untabbable":true}');

    $page->assertNoJavaScriptErrors();
});
