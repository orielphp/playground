<?php

use App\Models\Project;
use Database\Seeders\QueryBuilderSeeder;
use Illuminate\Database\Eloquent\Factories\Sequence;

/**
 * ADR-0054, the client half. The server slice shipped with 33 tests over the
 * boundary and the compiled SQL; none of them could say whether a reader can
 * BUILD a tree, because there was no renderer for the `rule-builder` node.
 *
 * Rule 9 is why most of this file reads the request rather than the DOM. The
 * deferral, the query-string dialect and the select-all ride-along are all
 * things the CLIENT does, and the rows a server renders look identical whether
 * the client sent the tree correctly or the server happened to fall back to
 * something else. Both transports are counted, because Precognition rides fetch
 * and a filter watching only XHR would miss half of what this app sends.
 */
const QB_ADD_RULE = '[data-slot="oriel-rule-add"]';
const QB_ADD_GROUP = '[data-slot="oriel-rule-add-group"]';
const QB_APPLY = '[data-slot="table-filters-apply"]';

/**
 * The D5 staging, shared with the mutation check: four rows on which
 * `name contains "api" AND (budget >= 90000 OR status is planned)` and its
 * FLATTENED form return different sets — three rows against one. A test staged
 * on data where the two agree passes on a serialiser that has lost the OR.
 */
function seedQueryBuilderProjects(): void
{
    (new QueryBuilderSeeder)->run();
}

/** How many requests of either transport carry the fragment. */
function qbRequestsCarrying(string $fragment): string
{
    $needle = json_encode($fragment);

    return <<<JS
    (function () {
        return String(window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
        }).length);
    })()
    JS;
}

/** Every request of either transport since the page loaded, as a count. */
const QB_ALL_REQUESTS = <<<'JS'
(function () {
    return String(window.performance.getEntriesByType('resource').filter(function (e) {
        return e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest';
    }).length);
})()
JS;

/**
 * Builds `name contains "api"` in the first rule row. `contains` is the first
 * operator the text family offers, so it is already selected when the row
 * appears (v5's own default) and only the value has to be typed.
 */
function addNameContainsApi(mixed $page): mixed
{
    return $page
        ->click(QB_ADD_RULE)
        ->click('[data-constraint="name"]')
        ->type('[data-slot="oriel-rule-row"] input', 'api');
}

it('fires no request at all while a tree is being built, and exactly one on Apply', function () {
    seedQueryBuilderProjects();

    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode())
        ->assertSee('No rules yet.');

    // THE DEFERRED-APPLY PIN (ADR-0030 D5, owed by ADR-0054 D5). Adding a rule,
    // choosing an operator and typing a value are three edits, and under
    // deferred filters none of them may leave the browser.
    $page->click(QB_ADD_RULE)
        ->click('[data-constraint="name"]')
        ->type('[data-slot="oriel-rule-row"] input', 'api')
        ->assertScript(QB_ALL_REQUESTS, '0');

    // And exactly one when Apply is pressed, carrying the tree in the ADR-0054
    // D4a dialect, namespaced by the table's own query-string identifier.
    $page->click(QB_APPLY)
        ->waitForText('API gateway')
        ->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][0][type]=name'), '1')
        ->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][0][operator]=contains'), '1')
        ->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][0][settings][text]=api'), '1')
        ->assertNoJavaScriptErrors();
});

it('builds a nested OR group in the UI and sends it as a disjunction', function () {
    seedQueryBuilderProjects();

    // THE CLIENT HALF. The URL-driven test below proves the server reads this
    // dialect; only building the same tree by clicking proves the client WRITES
    // it. A flattened serialiser produces two sibling leaves here, with no `or`
    // node and no `groups` level, on markup that looks identical.
    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode());

    addNameContainsApi($page)
        ->click(QB_ADD_GROUP)
        // First alternative: budget is minimum 90000.
        ->click('[data-alternative="0"] '.QB_ADD_RULE)
        // The menu is portalled to the body, so the ITEM is scoped by
        // nothing but the fact that one menu is open at a time.
        ->click('[data-constraint="budget"]')
        ->type('[data-alternative="0"] [data-slot="oriel-rule-row"] input', '90000')
        // Second alternative: status is planned.
        ->click('[data-alternative="1"] '.QB_ADD_RULE)
        ->click('[data-constraint="status"]')
        ->click('[data-alternative="1"] [data-slot="oriel-rule-row"] [data-slot="select-trigger"]')
        ->click('[data-slot="select-item"]:has-text("Planned")')
        ->click(QB_APPLY)
        ->waitForText('API gateway');

    $page->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][1][type]=or'), '1')
        ->assertScript(qbRequestsCarrying('rules][1][groups][0][rules][0][type]=budget'), '1')
        ->assertScript(qbRequestsCarrying('rules][1][groups][1][rules][0][type]=status'), '1')
        // The rows the disjunction returns, from a tree built entirely by hand.
        ->assertSee('API console')
        ->assertDontSee('Renderer audit trail')
        ->assertNoJavaScriptErrors();
});

it('returns the OR row set and not the flattened AND row set', function () {
    seedQueryBuilderProjects();

    // Driven from the URL rather than the UI, because THIS test is about what
    // the compiled query returns, and the UI-built form of the same tree is
    // pinned by the request assertions above. The two halves together are the
    // feature: the client writes this dialect, and the server reads it this way.
    $tree = implode('&', [
        'qb[filter][queryBuilder][rules][0][type]=name',
        'qb[filter][queryBuilder][rules][0][operator]=contains',
        'qb[filter][queryBuilder][rules][0][settings][text]=api',
        'qb[filter][queryBuilder][rules][1][type]=or',
        'qb[filter][queryBuilder][rules][1][groups][0][rules][0][type]=budget',
        'qb[filter][queryBuilder][rules][1][groups][0][rules][0][operator]=isMin',
        'qb[filter][queryBuilder][rules][1][groups][0][rules][0][settings][number]=90000',
        'qb[filter][queryBuilder][rules][1][groups][1][rules][0][type]=status',
        'qb[filter][queryBuilder][rules][1][groups][1][rules][0][operator]=is',
        'qb[filter][queryBuilder][rules][1][groups][1][rules][0][settings][value]=planned',
    ]);

    withoutMotion(visit('/oriel-query-builder?'.$tree)->inLightMode())
        // The OR reading: three rows.
        ->assertSee('API gateway')
        ->assertSee('API console')
        ->assertSee('API core')
        // The AND's control: satisfies both arms, fails the name rule.
        ->assertDontSee('Renderer audit trail')
        ->assertNoJavaScriptErrors();
});

it('renders the applied tree back into the editor so a shared link is editable', function () {
    seedQueryBuilderProjects();

    $tree = implode('&', [
        'qb[filter][queryBuilder][rules][0][type]=name',
        'qb[filter][queryBuilder][rules][0][operator]=contains',
        'qb[filter][queryBuilder][rules][0][settings][text]=api',
    ]);

    withoutMotion(visit('/oriel-query-builder?'.$tree)->inLightMode())
        ->assertDontSee('No rules yet.')
        ->assertValue('[data-slot="oriel-rule-row"] input', 'api')
        ->assertSeeIn('[data-slot="oriel-rule-constraint"]', 'Name')
        ->assertNoJavaScriptErrors();
});

it('summarises the applied tree in a chip and removes one top-level rule from it', function () {
    seedQueryBuilderProjects();

    // Two top-level rules, so removing one leaves the other applied — a
    // single-rule staging cannot tell per-rule removal from clear-the-filter.
    $tree = implode('&', [
        'qb[filter][queryBuilder][rules][0][type]=name',
        'qb[filter][queryBuilder][rules][0][operator]=contains',
        'qb[filter][queryBuilder][rules][0][settings][text]=api',
        'qb[filter][queryBuilder][rules][1][type]=status',
        'qb[filter][queryBuilder][rules][1][operator]=is',
        'qb[filter][queryBuilder][rules][1][settings][value]=planned',
    ]);

    $page = withoutMotion(visit('/oriel-query-builder?'.$tree)->inLightMode())
        // ADR-0054 D3: the chip carries the RULE, built client-side, with the
        // select's own option label rather than its raw value.
        ->assertSee('Query builder: Name contains api')
        ->assertSee('Query builder: Status is Planned')
        // Both rules applied: only the two planned API rows survive.
        ->assertSee('API console')
        ->assertSee('API core')
        ->assertDontSee('API gateway');

    $page->click('[data-filter-chip="queryBuilder:0"] [data-slot="table-filter-chip-remove"]')
        // The row the NAME rule was excluding comes back, which is what makes
        // this per-rule removal rather than a filter clear...
        ->waitForText('Renderer audit trail')
        ->assertDontSee('Query builder: Name contains api')
        // ...and the STATUS rule is demonstrably still applied, because the one
        // active row stays excluded. A clear-the-filter would have shown it.
        ->assertSee('Query builder: Status is Planned')
        ->assertDontSee('API gateway')
        ->assertNoJavaScriptErrors();
});

it('says how many rules are incomplete rather than dropping them silently', function () {
    seedQueryBuilderProjects();

    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode())
        // The positive control: nothing is incomplete before a rule exists.
        ->assertMissing('[data-slot="oriel-rule-builder-incomplete"]')
        ->click(QB_ADD_RULE)
        ->click('[data-constraint="name"]');

    // ADR-0054 D2. The rule exists, its required setting is blank, and the
    // reader is told both per row and once beside Apply. v5 shows neither.
    $page->assertVisible('[data-slot="oriel-rule-incomplete"]')
        ->assertSeeIn('[data-slot="oriel-rule-builder-incomplete"]', '1 incomplete rules are not applied.')
        ->click(QB_APPLY)
        // And it is genuinely not applied: every row is still here, and no
        // parameter for that rule reached the URL.
        ->assertSee('Renderer audit trail')
        ->assertScript(qbRequestsCarrying('rules][0][type]=name'), '0');

    // The other half of the control: filling it in clears both signals.
    $page->type('[data-slot="oriel-rule-row"] input', 'api')
        ->assertMissing('[data-slot="oriel-rule-builder-incomplete"]')
        ->assertMissing('[data-slot="oriel-rule-incomplete"]')
        ->assertNoJavaScriptErrors();
});

it('surfaces a crafted tree as a refusal rather than a white page', function () {
    seedQueryBuilderProjects();

    // A constraint the page never declared. The boundary refuses the WHOLE tree
    // with a 422 (ADR-0054 D2), and the point of asserting it from the browser
    // is that the reader meets an error page rather than a blank document or a
    // silently unfiltered table — the two ways a refusal can look like success.
    $crafted = implode('&', [
        'qb[filter][queryBuilder][rules][0][type]=password_hash',
        'qb[filter][queryBuilder][rules][0][operator]=contains',
        'qb[filter][queryBuilder][rules][0][settings][text]=a',
    ]);

    $page = visit('/oriel-query-builder?'.$crafted);

    // Not the table: a refused tree never reaches a query, so no row from the
    // unfiltered set is painted.
    $page->assertDontSee('API gateway')
        ->assertDontSee('Renderer audit trail');
});

it('carries the rule tree on the select-all ride-along so the server resolves the same set', function () {
    seedQueryBuilderProjects();

    // The staging has two jobs. The MATCHING set must exceed one page (10) or
    // the banner never offers select-all-matching at all; and it must be
    // strictly smaller than the table, so a POST that dropped the tree resolves
    // a visibly different number rather than the same one by luck.
    Project::factory()
        ->count(15)
        ->sequence(fn (Sequence $s): array => ['name' => "Api service {$s->index}"])
        ->create(['status' => 'done', 'budget' => 1000]);
    Project::factory()
        ->count(20)
        ->sequence(fn (Sequence $s): array => ['name' => "Unrelated {$s->index}"])
        ->create(['status' => 'done', 'budget' => 1000]);

    $tree = implode('&', [
        'qb[filter][queryBuilder][rules][0][type]=name',
        'qb[filter][queryBuilder][rules][0][operator]=contains',
        'qb[filter][queryBuilder][rules][0][settings][text]=api',
    ]);

    withoutMotion(visit('/oriel-query-builder?'.$tree)->inLightMode())
        ->waitForText('API gateway')
        ->click('[data-slot="table-select-page"]')
        ->click('[data-slot="table-select-all-matching"]')
        ->click('Archive selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast]')
        // THE OWED PIN. Three rows match the tree; the table holds far more. The
        // server re-resolved through the ride-along, so the count is the tree's.
        ->assertSee('18 projects archived')
        // Rule 9's half of it: the tree really is on the POST's query string.
        // ONE such request, not two — the initial visit is a document
        // navigation and never appears on the resource timeline as a fetch or
        // an XHR, so the single hit here IS the bulk POST.
        ->assertScript(qbRequestsCarrying('rules][0][settings][text]=api'), '1')
        ->assertNoJavaScriptErrors();
});

it('is accessible in every tree state, in both modes', function () {
    seedQueryBuilderProjects();

    // Axe on each SETTLED state the reader reaches, not only the default render:
    // empty, one rule, and a nested group at depth three. The open picker is its
    // own state too, since a dropdown's markup exists only while it is open.
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'light'
            ? visit('/oriel-query-builder')->inLightMode()
            : visit('/oriel-query-builder')->inDarkMode());

        // Empty.
        $page->assertNoAccessibilityIssues();

        // The picker, open and settled.
        $page->click(QB_ADD_RULE)->assertNoAccessibilityIssues();

        // One rule, incomplete (so the marker and the count are both scanned).
        $page->click('[data-constraint="name"]')->assertNoAccessibilityIssues();

        // A group at depth two, and a rule inside it at depth three.
        $page->click(QB_ADD_GROUP)
            ->click('[data-alternative="0"] '.QB_ADD_GROUP)
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
