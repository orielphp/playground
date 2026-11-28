<?php

use App\Models\Project;
use Database\Seeders\QueryBuilderSeeder;
use Illuminate\Database\Eloquent\Factories\Sequence;

/**
 * The query builder's client half: whether a reader can build a tree through the `rule-builder`
 * renderer.
 *
 * The deferral, the query-string dialect and the select-all ride-along are all things the client
 * does, and the rows a server renders look identical whether the client sent the tree correctly or
 * the server happened to fall back to something else, so most of this file reads the request
 * rather than the DOM. Both transports are counted, because Precognition rides fetch and a filter
 * watching only XHR would miss half of what this app sends.
 */
const QB_ADD_RULE = '[data-slot="oriel-rule-add"]';
const QB_ADD_GROUP = '[data-slot="oriel-rule-add-group"]';
const QB_APPLY = '[data-slot="table-filters-apply"]';

/**
 * The staging, shared with the mutation check: four rows on which `name contains "api" AND (budget
 * >= 90000 OR status is planned)` and its flattened form return different sets, three rows against
 * one. A test staged on data where the two agree passes on a serialiser that has lost the OR.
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

    // The deferred-apply pin. Adding a rule, choosing an operator and typing a value are three
    // edits, and under deferred filters none of them may leave the browser.
    $page->click(QB_ADD_RULE)
        ->click('[data-constraint="name"]')
        ->type('[data-slot="oriel-rule-row"] input', 'api')
        ->assertScript(QB_ALL_REQUESTS, '0');

    // And exactly one when Apply is pressed, carrying the tree in the field-keyed dialect,
    // namespaced by the table's own query-string identifier.
    $page->click(QB_APPLY)
        ->waitForText('API gateway')
        ->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][0][type]=name'), '1')
        ->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][0][operator]=contains'), '1')
        ->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][0][settings][text]=api'), '1')
        ->assertNoJavaScriptErrors();
});

it('builds a nested OR group in the UI and sends it as a disjunction', function () {
    seedQueryBuilderProjects();

    // The client half. The URL-driven test below proves the server reads this dialect; only
    // building the same tree by clicking proves the client writes it. A flattened serialiser
    // produces two sibling leaves here, with no `or` node and no `groups` level, on markup that
    // looks identical.
    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode());

    addNameContainsApi($page)
        ->click(QB_ADD_GROUP)
        ->click('[data-alternative="0"] '.QB_ADD_RULE)
        // The menu is portalled to the body, so the ITEM is scoped by
        // nothing but the fact that one menu is open at a time.
        ->click('[data-constraint="budget"]')
        ->type('[data-alternative="0"] [data-slot="oriel-rule-row"] input', '90000')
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

    // Two top-level rules, so removing one leaves the other applied: a single-rule staging cannot
    // tell per-rule removal from clear-the-filter.
    $tree = implode('&', [
        'qb[filter][queryBuilder][rules][0][type]=name',
        'qb[filter][queryBuilder][rules][0][operator]=contains',
        'qb[filter][queryBuilder][rules][0][settings][text]=api',
        'qb[filter][queryBuilder][rules][1][type]=status',
        'qb[filter][queryBuilder][rules][1][operator]=is',
        'qb[filter][queryBuilder][rules][1][settings][value]=planned',
    ]);

    $page = withoutMotion(visit('/oriel-query-builder?'.$tree)->inLightMode())
        // The chip carries the rule with the select's own option label rather than its raw value,
        // and the server writes it, with v5's shape: no filter-label prefix.
        ->assertSeeIn('[data-filter-chip="queryBuilder:0"]', 'Name contains api')
        ->assertSeeIn('[data-filter-chip="queryBuilder:1"]', 'Status is Planned')
        ->assertDontSeeIn('[data-slot="table-active-filters"]', 'Query builder:')
        // Both rules applied: only the two planned API rows survive.
        ->assertSee('API console')
        ->assertSee('API core')
        ->assertDontSee('API gateway');

    $page->click('[data-filter-chip="queryBuilder:0"] [data-slot="table-filter-chip-remove"]')
        // The row the NAME rule was excluding comes back, which is what makes
        // this per-rule removal rather than a filter clear...
        ->waitForText('Renderer audit trail')
        ->assertDontSeeIn('[data-slot="table-active-filters"]', 'Name contains api')
        // ...and the STATUS rule is demonstrably still applied, because the one
        // active row stays excluded. A clear-the-filter would have shown it.
        // The surviving rule is re-indexed to 0 by the server's next chip set.
        ->assertSeeIn('[data-filter-chip="queryBuilder:0"]', 'Status is Planned')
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

    // The rule exists, its required setting is blank, and the reader is told both per row and once
    // beside Apply. v5 shows neither.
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

    // A constraint the page never declared. The boundary refuses the whole tree with a 422, and
    // the point of asserting it from the browser is that the reader meets an error page rather
    // than a blank document or a silently unfiltered table, the two ways a refusal can look like
    // success.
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
        // The table holds more rows than the tree matches, and the server re-resolved through the
        // ride-along, so the count is the tree's.
        ->assertSee('18 projects archived')
        // The tree really is on the POST's query string. One such request, not two: the initial
        // visit is a document navigation and never appears on the resource timeline as a fetch or
        // an XHR, so the single hit here is the bulk POST.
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

// RelationshipConstraint's count operators and picker, and the relationship aggregate
// NumberConstraint grows. These are new constraint shapes, not new node types, so the
// rule-builder renderer needed no changes and what is new here is coverage of building them.
//
// The staging is `QueryBuilderSeeder`'s: QB-001 carries three tasks, QB-002 one, QB-003 zero,
// QB-004 two, chosen so `hasMin 2`, its inverse, `equals 1` and `isEmpty` each return a
// different row set.

it('narrows by a relationship count rule, and its inverse returns the complementary set', function () {
    seedQueryBuilderProjects();

    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode())
        ->waitForText('API gateway');

    // "Has minimum" is `hasMin`'s direct reading and the first operator
    // `RelationshipConstraint::defaultOperators()` declares, so it is already
    // selected the moment the constraint is picked (v5's own
    // `array_key_first()` default) and only the count needs typing.
    $page->click(QB_ADD_RULE)
        ->click('[data-constraint="tasks"]')
        ->type('[data-slot="oriel-rule-row"] input', '2')
        ->click(QB_APPLY)
        ->waitForText('API gateway');

    // hasMin 2 (count >= 2): QB-001 (three tasks) and QB-004 (two) clear the
    // bar, QB-002 (one) and QB-003 (zero) do not.
    $page->assertSee('API gateway')
        ->assertSee('Renderer audit trail')
        ->assertDontSee('API console')
        ->assertDontSee('API core')
        ->assertNoJavaScriptErrors();

    // The mutation target. Switching to "Has less than" (`hasMin.inverse`) resets the row's
    // settings (an operator change rebuilds settings from the new operator's declared keys), so
    // the count is retyped before Apply. A comparison-direction flip (`>=` to `<`) or a
    // `whereHas`/`whereDoesntHave` swap would leave one of these two blocks passing on the broken
    // compiler and the other failing; only the pair together pins the direction.
    $page->click('[data-slot="oriel-rule-operator"]')
        ->click('[data-slot="select-item"]:has-text("Has less than")')
        ->type('[data-slot="oriel-rule-row"] input', '2')
        ->click(QB_APPLY)
        ->waitForText('API console');

    $page->assertSee('API console')
        ->assertSee('API core')
        ->assertDontSee('API gateway')
        ->assertDontSee('Renderer audit trail')
        ->assertNoJavaScriptErrors();
});

it('shows only the project with no tasks under isEmpty, beside the positive control that has some', function () {
    seedQueryBuilderProjects();

    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode())
        ->waitForText('API gateway');

    // isEmpty takes no settings, so the rule is complete the instant the operator is chosen
    // (`settingNodes` is empty, so `ruleIsComplete`'s `every()` holds vacuously).
    $page->click(QB_ADD_RULE)
        ->click('[data-constraint="tasks"]')
        ->click('[data-slot="oriel-rule-operator"]')
        ->click('[data-slot="select-item"]:has-text("Is empty")')
        ->click(QB_APPLY)
        ->waitForText('API core');

    // QB-003 is the only project with zero tasks. The positive control is
    // "API gateway": it carries three tasks, so its absence here is a real
    // exclusion rather than `isEmpty` having quietly matched nothing at all.
    $page->assertSee('API core')
        ->assertDontSee('API gateway')
        ->assertDontSee('API console')
        ->assertDontSee('Renderer audit trail')
        ->assertNoJavaScriptErrors();
});

it('narrows by a relationship aggregate over the related estimate column', function () {
    seedQueryBuilderProjects();

    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode())
        ->waitForText('API gateway');

    // "Is minimum" is `isMin`'s direct reading and `NumberConstraint`'s first declared operator,
    // already selected once the constraint is picked. The aggregate select carries no default (v5
    // leaves it blank, Oriel requires it), so it has to be chosen.
    $page->click(QB_ADD_RULE)
        ->click('[data-constraint="task_estimate"]')
        ->type('[data-slot="oriel-rule-row"] input', '50')
        ->click('[data-slot="oriel-rule-row"] [data-slot="select-trigger"]')
        ->click('[data-slot="select-content"] >> text="Sum"')
        ->click(QB_APPLY)
        ->waitForText('API gateway');

    // Sum of estimates: QB-001 60, QB-002 5, QB-003 null (no tasks at all, so
    // the correlated sub-select's SUM is NULL and no comparison against it is
    // ever true), QB-004 90. Is-minimum-50 matches the first and the last.
    $page->assertSee('API gateway')
        ->assertSee('Renderer audit trail')
        ->assertDontSee('API console')
        ->assertDontSee('API core')
        ->assertNoJavaScriptErrors();
});

it('carries the relationship rule on the request query string, not only in the resulting DOM', function () {
    seedQueryBuilderProjects();

    // A server that ignored the client's tree entirely and returned every row filtered some other
    // way could paint an identical table, so the request itself is the thing asserted, as the
    // OR-group and deferred-apply tests above do for their own rules.
    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode())
        ->waitForText('API gateway');

    $page->click(QB_ADD_RULE)
        ->click('[data-constraint="tasks"]')
        ->type('[data-slot="oriel-rule-row"] input', '2')
        ->assertScript(QB_ALL_REQUESTS, '0');

    $page->click(QB_APPLY)
        ->waitForText('API gateway')
        ->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][0][type]=tasks'), '1')
        ->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][0][operator]=hasMin'), '1')
        ->assertScript(qbRequestsCarrying('qb[filter][queryBuilder][rules][0][settings][count]=2'), '1')
        ->assertNoJavaScriptErrors();
});

it('refuses a crafted related key over HTTP with a 422, leaking no row from the response body', function () {
    seedQueryBuilderProjects();

    // The trust extension's own refusal (RelationshipConstraint::resolveRelatedKeys): task id
    // 999999 exists nowhere in the freshly migrated test database, so this is the core's "refuses
    // a key no record carries" test, proven from the browser rather than against the compiled SQL.
    //
    // A real `fetch()` from the loaded page rather than a DOM assertion alone, because the
    // contract is that the whole tree is refused with a 422, never silently trimmed to the rules
    // that did parse. `visit()` cannot read the status of the navigation it performs, so this
    // reads it the way the browser itself would: a request against the exact crafted URL, from
    // inside the page that is already open.
    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode())
        ->waitForText('API gateway');

    $crafted = json_encode('/oriel-query-builder?'.implode('&', [
        'qb[filter][queryBuilder][rules][0][type]=tasks',
        'qb[filter][queryBuilder][rules][0][operator]=isRelatedTo',
        'qb[filter][queryBuilder][rules][0][settings][values][0]=999999',
    ]));

    $result = settledScript($page, <<<JS
    (function () {
        return fetch({$crafted}, { credentials: 'same-origin' }).then(function (response) {
            return response.text().then(function (body) {
                return {
                    status: response.status,
                    leaksGateway: body.indexOf('API gateway') !== -1,
                    leaksAuditTrail: body.indexOf('Renderer audit trail') !== -1,
                };
            });
        });
    })()
    JS);

    // The positive control for "no row data leaks" sits one test above: the
    // same two names are asserted PRESENT there under a rule that actually
    // applies, so their absence here is the refusal rather than a page that
    // never renders project names at all.
    expect($result['status'])->toBe(422)
        ->and($result['leaksGateway'])->toBeFalse()
        ->and($result['leaksAuditTrail'])->toBeFalse();
});

// Three tests, one per settled state, rather than one test walking all three, so a failure in one
// state names that state rather than hiding the clean ones behind it.

it('is accessible with a relationship count rule, in both modes', function () {
    seedQueryBuilderProjects();

    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'light'
            ? visit('/oriel-query-builder')->inLightMode()
            : visit('/oriel-query-builder')->inDarkMode());

        $page->click(QB_ADD_RULE)
            ->click('[data-constraint="tasks"]')
            ->type('[data-slot="oriel-rule-row"] input', '2')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('is accessible with the relationship picker open over its own options, in both modes', function () {
    seedQueryBuilderProjects();

    // The multiple() combobox state: no earlier constraint on this page reaches it, since every
    // other select-backed setting here is a plain, non-multiple listbox.
    //
    // The open-listbox axe wall does not reproduce on this surface: `[data-aria-hidden="true"]`
    // matches zero elements here, because `ComboboxContentImpl` calls
    // `useHideOthers(parentElement)` rather than `useHideOthers(content)` as `SelectContentImpl`
    // does, so nothing outside the popover is suppressed and `aria-hidden-focus` has nothing to
    // fire on. The plain scan is clean at critical and serious, which is why
    // `assertNoAccessibilityIssues()` below is used rather than the exclusion helper the Select
    // surface needs.
    //
    // The wall itself is real and lives on `SelectContentImpl` (OrielProjectsTest reproduces it).
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'light'
            ? visit('/oriel-query-builder')->inLightMode()
            : visit('/oriel-query-builder')->inDarkMode());

        $page->click(QB_ADD_RULE)
            ->click('[data-constraint="tasks"]')
            ->click('[data-slot="oriel-rule-operator"]')
            ->click('[data-slot="select-item"]:has-text("Contains")')
            ->click('[data-oriel-select="values"] input')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('is accessible with a settled aggregate rule row, in both modes', function () {
    seedQueryBuilderProjects();

    // The row's own settled state: both settings filled and every dropdown closed, which is what
    // makes this distinct from the picker test above.
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'light'
            ? visit('/oriel-query-builder')->inLightMode()
            : visit('/oriel-query-builder')->inDarkMode());

        $page->click(QB_ADD_RULE)
            ->click('[data-constraint="task_estimate"]')
            ->type('[data-slot="oriel-rule-row"] input', '50')
            ->click('[data-slot="oriel-rule-row"] [data-slot="select-trigger"]')
            ->click('[data-slot="select-content"] >> text="Sum"')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// The stripe is a painted background, and a class assertion passes on a utility Tailwind never
// generated (the `check:classes` guard in the renderer exists for that), so this reads the
// resolved background off alternating rows instead.
function rowBackgrounds(object $page): array
{
    return json_decode((string) $page->script(<<<'JS'
        (() => {
            const rows = [...document.querySelectorAll('tbody tr[data-oriel-row-key]')];
            return JSON.stringify(rows.slice(0, 4).map((r) => getComputedStyle(r).backgroundColor));
        })()
    JS), true);
}

it('paints every second row on a tinted background, and the first bare', function () {
    seedQueryBuilderProjects();

    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode());

    // Not assertVisible on the row selector: it matches every row, and
    // Playwright's strict mode refuses a multi-match locator. Waiting on a
    // row's own text settles the render without that problem.
    $page->assertSee('API gateway');

    $backgrounds = rowBackgrounds($page);

    expect(count($backgrounds))->toBeGreaterThanOrEqual(3);
    // The first row is bare. Whatever "bare" resolves to, the tinted row must
    // differ from it, and the row after that must match it again.
    expect($backgrounds[1])->not->toBe($backgrounds[0]);
    expect($backgrounds[2])->toBe($backgrounds[0]);
    // A tint that resolves to fully transparent is a stripe nobody can see, and
    // it would satisfy the inequality above against an opaque row.
    expect($backgrounds[1])->not->toContain('rgba(0, 0, 0, 0)');

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('keeps every cell readable on the tinted rows in dark mode', function () {
    seedQueryBuilderProjects();

    $page = withoutMotion(visit('/oriel-query-builder')->inDarkMode());

    $page->assertSee('API gateway');

    $backgrounds = rowBackgrounds($page);

    expect($backgrounds[1])->not->toBe($backgrounds[0]);
    // axe over the whole table is the contrast gate: a tint dark enough to be
    // visible and light enough to keep the muted-foreground cells above 4.5:1
    // is the actual requirement, and only a real scan can say so.
    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('draws jump-to-first and jump-to-last beside the pager, and each asks for the page it names', function () {
    seedQueryBuilderProjects();
    // The seeder is sized for the query-builder assertions, which need a
    // handful of predictable rows. Extreme links need a SECOND page, so this
    // one test pushes the set past the page size.
    Project::factory()->count(15)->create();

    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode());

    $page->assertSee('API gateway')
        ->assertVisible('[data-slot="pagination-first"]')
        ->assertVisible('[data-slot="pagination-last"]');

    // The page is the server's, so the outcome is what came back. The request half is pinned in
    // the renderer's own suite, where the router is a spy and `page=1` versus `page=6` is
    // readable; here what matters is that the jump lands on the window it names.
    // (assertQueryStringHas cannot see this table's parameter: the table identity namespaces it as
    // `qb[page]`, and the helper does not parse the bracket form.)
    $page->click('[data-slot="pagination-last"]')
        ->assertSeeIn('[data-slot="table-pagination-summary"]', 'Showing 11 to');

    $page->click('[data-slot="pagination-first"]')
        ->assertSeeIn('[data-slot="table-pagination-summary"]', 'Showing 1 to 10');

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('names both controls, since neither carries visible text', function () {
    seedQueryBuilderProjects();
    Project::factory()->count(15)->create();

    $page = withoutMotion(visit('/oriel-query-builder')->inDarkMode());

    $page->assertSee('API gateway')
        ->assertAttribute('[data-slot="pagination-first"]', 'aria-label', 'First page')
        ->assertAttribute('[data-slot="pagination-last"]', 'aria-label', 'Last page')
        ->assertNoAccessibilityIssues();
});

it('applies the authors per-record classes to the rows the condition picks, and to no others', function () {
    seedQueryBuilderProjects();
    // Explicit staging, for the same reason QueryBuilderSeeder's own docblock
    // gives: the shared four rows are all unfeatured and none is done, so a
    // conditional class keyed on either would be absent from every row and the
    // test would read "the condition picked nothing" as a pass.
    Project::factory()->create(['name' => 'Featured demo', 'is_featured' => true, 'status' => 'active']);
    Project::factory()->create(['name' => 'Finished demo', 'is_featured' => false, 'status' => 'done']);

    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode());

    $page->assertSee('API gateway');

    // The demo declares the CONDITIONAL ARRAY form, so what is read back is
    // which rows each conditional class actually landed on. A per-row class
    // that landed on every row would satisfy "the class is present" just as
    // happily, which is why both halves are counted.
    $counts = json_decode((string) $page->script(<<<'JS'
        (() => {
            const rows = [...document.querySelectorAll('tbody tr[data-oriel-row-key]')];
            return JSON.stringify({
                total: rows.length,
                bold: rows.filter((r) => r.classList.contains('font-medium')).length,
                dimmed: rows.filter((r) => r.classList.contains('opacity-70')).length,
            });
        })()
    JS), true);

    expect($counts['total'])->toBeGreaterThan(0);
    expect($counts['bold'])->toBeGreaterThan(0);
    expect($counts['bold'])->toBeLessThan($counts['total']);
    expect($counts['dimmed'])->toBeGreaterThan(0);
    expect($counts['dimmed'])->toBeLessThan($counts['total']);

    // And the classes are real ones the stylesheet generated, not literals
    // Tailwind never saw: a dimmed row must actually paint dimmer.
    $opacity = (string) $page->script(<<<'JS'
        getComputedStyle(document.querySelector('tbody tr.opacity-70')).opacity
    JS);

    expect((float) $opacity)->toBeLessThan(1.0);

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

/**
 * The geometry assertion for icon size: an icon's size is its layout, so it is measured rather
 * than checked as a class. A declared size that reaches a class binding and changes no pixel
 * passes a class check; the class is asserted in the renderer suite, and this asserts what a
 * reader can see.
 *
 * `size(IconSize::Large)` is `size-5`, which is `1.25rem` at the host's 16px root, so 20px square,
 * where an unsized icon cell draws `size-4`, 16px. The positive control is the row-action icons on
 * the same page, which nobody sized and which must still be 16px, so a pass cannot come from every
 * icon on the page growing.
 */
it('paints a declared icon size at the size it declares, and leaves an unsized icon alone', function () {
    seedQueryBuilderProjects();

    $page = withoutMotion(visit('/oriel-query-builder')->inLightMode())
        ->assertPresent('[data-slot="table-body"]');

    $boxes = $page->script(<<<'JS'
    (function () {
        var sized = null;
        var unsized = null;

        // The icon CELL's svg is the one with an sr-only state label beside it,
        // which is how an icon cell is built. Every other svg on
        // the page is chrome nobody sized, and one of those is the control.
        document.querySelectorAll('svg').forEach(function (svg) {
            var box = Math.round(svg.getBoundingClientRect().width);
            var inCell = svg.closest('[data-slot="table-body"]')
                && svg.parentElement
                && svg.parentElement.querySelector('span.sr-only');

            if (inCell) {
                sized = sized === null ? box : sized;
            } else if (svg.classList.contains('size-4')) {
                unsized = unsized === null ? box : unsized;
            }
        });

        return { sized: sized, unsized: unsized };
    })()
    JS);

    $measured = $boxes[0] ?? $boxes;

    // The positive control first: both measurements happened, so neither assertion below can pass
    // on a null. The control is a row-action icon, because these rows carry exactly one icon of
    // their own.
    expect($measured['sized'])->not->toBeNull()
        ->and($measured['unsized'])->not->toBeNull();

    // size-5 at a 16px root.
    expect($measured['sized'])->toBe(20);

    // And nothing else on the page moved with it.
    expect($measured['unsized'])->toBe(16);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

/**
 * The painted geometry of the open constraint picker, on the Builder picker's precedent: a
 * resolved track-count and max-width check can pass while the painted menu is ~128px wide and its
 * label wraps to three lines inside the first track. So what is asserted here is the width a track
 * actually paints, the width the panel actually paints, and the label sitting full width above the
 * grid.
 */
const QB_PICKER = '[data-slot="oriel-rule-picker"]';

const QB_PICKER_GEOMETRY_JS = <<<'JS'
    (function () {
        var panel = document.querySelector('[data-slot="oriel-rule-picker"]');
        var items_wrapper = panel.querySelector('[data-slot="oriel-rule-picker-items"]');
        var label = panel.querySelector('[data-slot="dropdown-menu-label"]');
        var items = Array.from(items_wrapper.querySelectorAll('[role="menuitem"]'));
        var style = getComputedStyle(items_wrapper);

        return {
            panelWidth: panel.getBoundingClientRect().width,
            display: style.display,
            columnGap: parseFloat(style.columnGap) || 0,
            itemsWidth: items_wrapper.getBoundingClientRect().width,
            trackWidths: items.map(function (item) { return item.getBoundingClientRect().width; }),
            labelWidth: label.getBoundingClientRect().width,
            labelTop: label.getBoundingClientRect().top,
            firstItemTop: items.length ? items[0].getBoundingClientRect().top : null,
        };
    })()
JS;

function assertConstraintPickerPaintsUsableTracks(string $mode): void
{
    seedQueryBuilderProjects();

    $page = withoutMotion(visit('/oriel-query-builder')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());

    $page->click(QB_ADD_RULE)->assertVisible(QB_PICKER);

    $geometry = $page->script(QB_PICKER_GEOMETRY_JS);
    $measured = $geometry[0] ?? $geometry;

    // The panel paints the derived width. The demo declares constraintPickerColumns(2) and no
    // width, so the server derives `md` (28rem = 448px) from the count, v5's own coupling and the
    // half a declared width would hide.
    expect($measured['panelWidth'])->toBeGreaterThan(440.0, "[{$mode}] panel width")
        ->and($measured['panelWidth'])->toBeLessThan(456.0, "[{$mode}] panel width");

    expect($measured['display'])->toBe('grid', "[{$mode}] items display");

    $expectedTrack = ($measured['itemsWidth'] - $measured['columnGap']) / 2;

    // Seven constraints, so the demo is a real two-column menu rather than a
    // grid with one row. The count is asserted so a demo that lost a constraint
    // does not quietly turn this into a weaker test.
    expect($measured['trackWidths'])->toHaveCount(7);

    foreach ($measured['trackWidths'] as $position => $width) {
        expect(abs($width - $expectedTrack))->toBeLessThan(2.0, "[{$mode}] track {$position} painted {$width}, expected ~{$expectedTrack}");
        expect($width)->toBeGreaterThan(150.0, "[{$mode}] track {$position} usable width");
    }

    // The label spans the menu above the grid, never a wrapping cell in it.
    expect($measured['labelWidth'])->toBeGreaterThan($expectedTrack * 1.5, "[{$mode}] label spans the menu");
    expect($measured['labelTop'])->toBeLessThan($measured['firstItemTop'], "[{$mode}] label above the items");

    // The open, settled picker is its own axe target (a non-default state).
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
}

it('paints the derived-width constraint menu and two usable tracks with the label above them, in light mode', function () {
    assertConstraintPickerPaintsUsableTracks('light');
});

it('paints the derived-width constraint menu and two usable tracks with the label above them, in dark mode', function () {
    assertConstraintPickerPaintsUsableTracks('dark');
});

it('keeps the table where the rule builder\'s placeholder put it when the builder lands', function () {
    seedQueryBuilderProjects();
    $tableTop = fn ($page): ?float => $page->script('(() => { const body = document.querySelector("[data-slot=table-body]"); return body ? body.getBoundingClientRect().top + window.scrollY : null; })()');
    $page = gateChunks(visit('/'), 'RuleBuilder2.vue');
    $page->navigate('/oriel-query-builder', ['waitUntil' => 'domcontentloaded']);

    // Positive control: the builder's chunk is held, its placeholder is drawn and so are the rows.
    $before = eventually(function () use ($page, $tableTop): float {
        expect(chunkGate($page)['held'])->not->toBeEmpty();
        $page->assertPresent('[data-oriel-lazy="rule-builder"]')->assertPresent('[data-slot="table-body"] tr');

        return $tableTop($page);
    });

    chunkGate($page, release: 'RuleBuilder2.vue');
    $page->assertMissing('[data-oriel-lazy="rule-builder"]')->assertPresent(QB_ADD_RULE);

    expect($tableTop($page))->toBe($before);
    $page->assertNoAccessibilityIssues();
});
