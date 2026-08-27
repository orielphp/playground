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
