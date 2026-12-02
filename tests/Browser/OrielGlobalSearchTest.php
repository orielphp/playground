<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Team;
use App\Models\User;

/**
 * The host-mounted global search palette against the real endpoint: painted geometry, real key
 * presses on the caret, the archive write end to end, and axe on each drawn state. What the
 * endpoint sends is tests/Feature/OrielGlobalSearchTest.php; the request, grid and keyboard model
 * are the renderer's tests/global-search.test.ts.
 */
const SEARCH_INPUT = '[data-slot="global-search-input"]';

/**
 * Two resources with genuinely different result shapes, plus the archived project the scoping
 * boundary turns on.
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

it('draws the derived shortcut hint inside the field, without letting it cover the text a reader types', function () {
    $page = visit('/oriel-check')->inLightMode();

    $page->assertVisible('[data-slot="global-search-suffix"]');

    // Geometry, not presence. A hint painted over the input's text area passes an existence
    // assertion and is unusable, and one painted outside the field passes it too.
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

const SEARCH_ACTION_CONTROL = '[data-slot="global-search-result-action-control"]';

it('leaves the caret alone until a row is active, which is the whole absorbability question', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Reyes');

    // No row active: left/right are text editing and the caret moves. Asserted with real key
    // presses, because a programmatic instrument answers a different question.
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

it('archives through the non-visit seam on a real click, and the record is gone from the next search', function () {
    seedGlobalSearchDemo();

    $page = visit('/oriel-check')->inLightMode()
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Rollout');

    // A real click, not a script call. This is the mutating half, and a write can pass both Pest
    // layers and 419 on every live click, so the live click is the only instrument that answers
    // whether CSRF is carried.
    $page->click('button'.SEARCH_ACTION_CONTROL)->waitForText('Project archived');

    // The request itself, over both transports, asserted as a POST to the archive route rather
    // than inferred from the toast.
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

    // One anchor inside a role="option" raises `nested-interactive` at serious on every option.
    // The grid popup carries two real controls per row and is scanned by the ordinary helper, so
    // it does not join the Select-scoped `[data-aria-hidden="true"]` exclusion.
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

// Round 24, R1-05. v5's global search closes on click.away; the renderer closed on Escape and on a
// result only, so the panel hung over the page after the reader moved on.
it('closes the results panel on a click away and on Tab away, keeping what was typed, and not on a click inside it', function () {
    seedGlobalSearchDemo();

    $page = withoutMotion(visit('/oriel-check')->inLightMode())
        ->type(SEARCH_INPUT, 'Novaline')
        ->waitForText('Novaline Reyes')
        ->assertVisible('[data-slot="global-search-results"]');

    // POSITIVE CONTROL: a pointer press on the panel's own chrome leaves it open.
    $page->click('[data-slot="global-search-group-label"] >> nth=0')->assertVisible('[data-slot="global-search-results"]');

    $page->click('Tolerant runtime')->assertMissing('[data-slot="global-search-results"]')->assertValue(SEARCH_INPUT, 'Novaline');

    $page->type(SEARCH_INPUT, 'Novaline')->waitForText('Novaline Reyes')->assertVisible('[data-slot="global-search-results"]');
    $page->script("document.querySelector('[data-slot=\"global-search-input\"]').focus()");
    $page->keys(SEARCH_INPUT, 'Tab')->assertMissing('[data-slot="global-search-results"]')->assertNoJavaScriptErrors();
});
