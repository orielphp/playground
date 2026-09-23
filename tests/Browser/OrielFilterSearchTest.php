<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;

/**
 * ADR-0009 layer 4 for ADR-0051: the per-column search and the filter
 * placements, at the level the feature suite cannot reach.
 *
 * Rule 9 is the reason most of this file exists. Per-column search is something
 * the CLIENT does: it writes a query-string key and navigates. A server-side
 * assertion proves the server reads `column_search[name]` correctly and says
 * nothing at all about whether the input ever writes it, which is exactly the
 * gap ADR-0039's mutation A left open with 18 green tests. So the requests are
 * read off the performance timeline, and BOTH transports are counted, because
 * Precognition rides fetch rather than XHR and a filter that watched only
 * XMLHttpRequest would miss half of what this app sends.
 */

/**
 * The staging for the narrowing pin, and it is deliberately non-degenerate: the
 * term "nova" matches the NAME of one row and the EMAIL of a DIFFERENT row. A
 * per-column search mutated to search every column returns both, so the test
 * fails with two rows where one belongs, rather than passing on a table where
 * the two candidates happen to be the same record.
 */
function seedCrossMatchingUsers(): void
{
    $team = Team::factory()->create(['name' => 'Platform']);

    User::factory()->create(['name' => 'Nova Adams', 'email' => 'adams@example.com', 'role' => 'member', 'team_id' => $team->id]);
    User::factory()->create(['name' => 'Priya Kapoor', 'email' => 'nova@example.com', 'role' => 'member', 'team_id' => $team->id]);
    User::factory()->create(['name' => 'Kwame Boateng', 'email' => 'kwame@example.com', 'role' => 'admin', 'team_id' => $team->id]);
}

/**
 * Requests whose URL carries the given fragment, over both transports.
 */
function requestsCarrying(string $fragment): string
{
    $needle = json_encode($fragment);

    return <<<JS
    (function () {
        var hits = window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
        });

        return hits.length > 0 ? 'yes' : 'no';
    })()
    JS;
}

it('writes the column_search key on the request when a per-column input is typed in', function () {
    seedCrossMatchingUsers();

    visit('/oriel-users')->inLightMode()
        ->assertPresent('[data-slot="table-column-search-row"]')
        // The positive control for the suppression below: before typing, no
        // request carries the key at all.
        ->assertScript(requestsCarrying('column_search[name]'), 'no')
        ->type('[data-slot="table-column-search-name"]', 'nova')
        ->waitForText('Nova Adams')
        ->assertScript(requestsCarrying('column_search[name]'), 'yes');
});

it('narrows on the searched column and not on a sibling whose value matches the same term elsewhere', function () {
    seedCrossMatchingUsers();

    // "nova" is Nova Adams' NAME and Priya Kapoor's EMAIL. Searching the name
    // column must return the first and only the first.
    visit('/oriel-users')->inLightMode()
        ->type('[data-slot="table-column-search-name"]', 'nova')
        ->waitForText('Nova Adams')
        ->assertSee('Nova Adams')
        ->assertDontSee('Priya Kapoor')
        // And the mirror, so neither direction passes by accident.
        ->navigate('/oriel-users')
        ->type('[data-slot="table-column-search-email"]', 'nova')
        ->waitForText('Priya Kapoor')
        ->assertSee('Priya Kapoor')
        ->assertDontSee('Nova Adams');
});

it('composes a column search with the sort and page already on the URL', function () {
    seedCrossMatchingUsers();

    visit('/oriel-users?sort=-name&page=1')->inLightMode()
        ->type('[data-slot="table-column-search-email"]', 'example')
        ->waitForText('Nova Adams')
        ->assertScript(requestsCarrying('column_search[email]'), 'yes')
        ->assertScript(requestsCarrying('sort=-name'), 'yes');
});

it('carries the column search on the select-all ride-along so the server resolves the same set', function () {
    // The ride-along only carries anything in ALL mode, where the client posts
    // an exclude list and the server RE-RESOLVES the matching set off the query
    // string. So the staging has to make that set observable: 25 rows the email
    // search matches and 20 it does not. Larger than one page (10), so
    // select-all-matching is offered at all; strictly smaller than the table, so
    // a POST that dropped the search resolves 45 and says so in the toast.
    User::factory()->count(25)->sequence(fn (Sequence $s): array => ['email' => "member{$s->index}@narrow.test"])->create();
    User::factory()->count(20)->sequence(fn (Sequence $s): array => ['email' => "other{$s->index}@wide.test"])->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->type('[data-slot="table-column-search-email"]', 'narrow.test')
        ->waitForText('Showing 1 to 10 of 25 results')
        ->click('[data-slot="table-select-page"]')
        ->click('[data-slot="table-select-all-matching"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', 'All 25 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Deactivate selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="warning"]')
        // The outcome-level pin, and the reason the count matters more than the
        // request: the server re-resolved 25 THROUGH the ride-along search, not
        // the 45 rows the table holds.
        ->assertSee('25 users deactivated')
        // Rule 9 as well: the bulk POST must carry the column search on its query
        // string, or the server re-resolves a set the reader was not looking at.
        ->assertScript(requestsCarrying('column_search[email]'), 'yes')
        ->assertNoJavaScriptErrors();
});

it('renders every filter placement, axe-clean in light', function () {
    seedCrossMatchingUsers();

    withoutMotion(visit('/oriel-filter-placement')->inLightMode())
        ->assertSee('Dropdown')
        ->assertSee('Above content')
        ->assertSee('Below content')
        ->assertNoAccessibilityIssues();
});

it('renders every filter placement, axe-clean in dark', function () {
    seedCrossMatchingUsers();

    withoutMotion(visit('/oriel-filter-placement')->inDarkMode())
        ->assertSee('Dropdown')
        ->assertNoAccessibilityIssues();
});

// ---- ADR-0097: where the filter form's reset paints ----

// The default is v5's header, so an inline placement with a heading puts the
// reset on the heading's row at its far end; the modal ignores the position and
// puts it after Apply, as v5's modal does. Both are geometry claims, so both are
// measured rather than looked up by slot.
it('paints the reset beside the heading inline, and after Apply in the modal', function () {
    seedCrossMatchingUsers();

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = withoutMotion(visit('/oriel-filter-placement?below[filter][role][values][]=admin&modal[filter][role][values][]=admin')->{$mode}());

        $inline = $page->script(<<<'JS'
        (() => {
            const block = document.querySelector('[data-slot="table-filters-block"][data-placement="below-content"]');
            const header = block.querySelector('[data-slot="table-filters-header"]');
            const heading = header.querySelector('span').getBoundingClientRect();
            const reset = header.querySelector('[data-slot="table-filters-reset"]').getBoundingClientRect();
            const grid = block.querySelector('[data-oriel-table-filters-grid]').getBoundingClientRect();

            return [
                block.querySelectorAll('[data-slot="table-filters-reset"]').length,
                Math.round((reset.top + reset.height / 2) - (heading.top + heading.height / 2)),
                reset.left > heading.right,
                Math.abs(Math.round(reset.right - grid.right)) <= 1,
                reset.bottom <= grid.top,
            ].join(',');
        })()
        JS);

        // One reset, centred on the heading's row, after it, flush with the
        // controls' end edge, above the controls.
        expect($inline)->toBe('1,0,true,true,true');

        // The page lists the placements in a fixed order, dropdown then modal,
        // and only those two triggers open an overlay.
        $page->click('[data-slot="table-filters-trigger"][aria-haspopup="dialog"] >> nth=1');

        $modal = $page->script(<<<'JS'
        (() => new Promise((resolve) => setTimeout(() => {
            const dialog = document.querySelector('[role="dialog"][data-slot="table-filters"]');
            const reset = dialog.querySelector('[data-slot="table-filters-reset"]').getBoundingClientRect();
            const apply = dialog.querySelector('[data-slot="table-filters-apply"]').getBoundingClientRect();
            const grid = dialog.querySelector('[data-oriel-table-filters-grid]').getBoundingClientRect();

            resolve([
                dialog.querySelectorAll('[data-slot="table-filters-reset"]').length,
                dialog.querySelector('[data-slot="table-filters-header"]') === null,
                reset.top >= grid.bottom,
                Math.round((reset.top + reset.height / 2) - (apply.top + apply.height / 2)),
                reset.left > apply.right,
            ].join(','));
        }, 120)))()
        JS);

        // One reset, no header row, beneath the controls, on Apply's row, after it.
        expect($modal)->toBe('1,true,true,0,true');

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    }
});

// ADR-0097 D2: a schema filter's chips come from its author's indicateUsing(),
// keyed by field, so each chip removes one end of the range and leaves the
// other applied. The removal is something the CLIENT does, so the URL it writes
// is the assertion, not only the chips that come back.
it('removes only the field a keyed chip names, and counts the badge per chip', function () {
    seedCrossMatchingUsers();

    $page = withoutMotion(visit('/oriel-filter-placement?dropdown[filter][registered][from]=2020-01-01&dropdown[filter][registered][to]=2030-12-31')->inLightMode());

    $chips = fn () => $page->script('[...document.querySelectorAll(\'[data-filter-chip^="registered:"]\')].map((c) => c.getAttribute("data-filter-chip") + "=" + c.textContent.trim()).join("|")');

    expect($chips())->toBe('registered:from=Registered from Jan 1, 2020|registered:to=Registered until Dec 31, 2030')
        // v5's badge: one per chip on a filter with no count of its own.
        ->and($page->script('document.querySelector(\'[data-slot="table-filters-count"]\').textContent.trim()'))->toBe('2');

    $page->click('[aria-label="Remove Registered from Jan 1, 2020 filter"]')
        ->assertMissing('[data-filter-chip="registered:from"]');

    // The nested keys are read off the decoded URL: the browser plugin's own
    // query-string assertion does not parse bracketed names.
    $search = $page->script('decodeURIComponent(window.location.search)');

    expect($search)->toContain('dropdown[filter][registered][to]=2030-12-31')
        ->and($search)->not->toContain('[registered][from]')
        ->and($chips())->toBe('registered:to=Registered until Dec 31, 2030');

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// ---- ADR-0094: the filters chrome family ----

it('replaces the trigger word and glyph, and the two words around the form', function () {
    seedCrossMatchingUsers();

    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark'
            ? visit('/oriel-filter-placement')->inDarkMode()
            : visit('/oriel-filter-placement')->inLightMode());

        // The replaced label rides the translations block in place, so it is the
        // trigger's ACCESSIBLE NAME rather than a second string beside it. The
        // dropdown table is the only one of the nine that customised anything;
        // the other eight are the positive control that the default still paints.
        $names = $page->script(<<<'JS'
            Array.prototype.slice
                .call(document.querySelectorAll('[data-slot="table-filters-trigger"]'))
                .map(function (t) { return t.getAttribute('aria-label'); })
        JS);

        expect($names)->toContain('Narrow this down')
            ->and($names)->toContain('Filters');

        // The glyph moved with it. lucide names its own paths, so the assertion
        // is that the customised trigger draws a DIFFERENT icon from a default
        // one rather than a guess at the markup.
        $icons = $page->script(<<<'JS'
            Array.prototype.slice
                .call(document.querySelectorAll('[data-slot="table-filters-trigger"]'))
                .map(function (t) {
                    var svg = t.querySelector('svg');

                    return svg === null ? null : svg.innerHTML.length;
                })
        JS);

        expect(array_unique(array_filter($icons)))->toHaveCount(2);

        $page->click('[data-slot="table-filters-trigger"] >> nth=0')
            ->assertSee('Save filters to table')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('paints an above-content filter form between the header region and the toolbar', function () {
    seedCrossMatchingUsers();

    // Rule 3(c): a placement is a LAYOUT claim, so the assertion is a painted
    // position rather than the block's presence. Presence passes just as
    // happily on a filter form rendered in the wrong region entirely, which is
    // the failure this rule exists to catch.
    $geometry = visit('/oriel-filter-placement')->inLightMode()->script(
        <<<'JS'
        (function () {
            var block = document.querySelector('[data-slot="table-filters-block"][data-placement="above-content"]');

            if (!block) { return 'no-block'; }

            var table = block.parentElement.querySelector('[data-slot="table"]');
            var toolbar = block.parentElement.querySelector('[data-slot="table-toolbar-actions"]');

            if (!table || !toolbar) { return 'missing:' + (!table ? 'table' : 'toolbar'); }

            return JSON.stringify({
                blockTop: Math.round(block.getBoundingClientRect().top),
                toolbarTop: Math.round(toolbar.getBoundingClientRect().top),
                tableTop: Math.round(table.getBoundingClientRect().top),
                blockHeight: Math.round(block.getBoundingClientRect().height),
            });
        })()
        JS
    );

    $raw = is_array($geometry) ? ($geometry[0] ?? '') : (string) $geometry;
    $painted = json_decode($raw, true);

    expect($painted)->toBeArray("expected geometry, got: {$raw}")
        // The block occupies real vertical space, so this is a rendered form
        // rather than a collapsed empty div that would satisfy every ordering
        // assertion below by being zero-high.
        ->and($painted['blockHeight'])->toBeGreaterThan(0)
        ->and($painted['blockTop'])->toBeLessThan($painted['toolbarTop'])
        ->and($painted['toolbarTop'])->toBeLessThan($painted['tableTop']);
});

it('paints an after-content filter form below the pagination bar, not between the rows and their own pager', function () {
    seedCrossMatchingUsers();

    // The property a visual review actually observed: the width-bounded
    // after-content block was painting BETWEEN the rows and their pagination,
    // because Oriel renders one flat container and the DOM order IS the
    // distinction from below-content. v5 puts below-content inside the content
    // container after the pager and after-content outside it altogether, so
    // after-content is last. Nothing failed when it was wrong: every ordering
    // assertion in the suite compared it against the table, not the pager.
    $geometry = visit('/oriel-filter-placement')->inLightMode()->script(
        <<<'JS'
        (function () {
            var block = document.querySelector('[data-slot="table-filters-block"][data-placement="after-content"]');

            if (!block) { return 'no-block'; }

            var pager = block.parentElement.querySelector('[data-slot="table-pagination-summary"]');

            if (!pager) { return 'no-pager'; }

            return JSON.stringify({
                blockTop: Math.round(block.getBoundingClientRect().top),
                pagerTop: Math.round(pager.getBoundingClientRect().top),
                blockWidth: Math.round(block.getBoundingClientRect().width),
                containerWidth: Math.round(block.parentElement.getBoundingClientRect().width),
            });
        })()
        JS
    );

    $raw = is_array($geometry) ? ($geometry[0] ?? '') : (string) $geometry;
    $painted = json_decode($raw, true);

    expect($painted)->toBeArray("expected geometry, got: {$raw}")
        ->and($painted['pagerTop'])->toBeLessThan($painted['blockTop'])
        // And the width bound is real rather than nominal: this layout is the
        // one filtersFormWidth() exists for, so a block as wide as its own
        // container would mean the width never reached the DOM.
        ->and($painted['blockWidth'])->toBeLessThan($painted['containerWidth']);
});
