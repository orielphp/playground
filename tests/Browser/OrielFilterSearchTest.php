<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;

/**
 * The per-column search's bulk ride-along end to end, and the filter placements' painted geometry
 * and axe. The input writing `column_search` is the renderer's
 * tests/retired-oriel-filter-search.test.ts; the server narrowing is
 * tests/Feature/OrielUsersSearchTest.php.
 *
 * Requests are read off the performance timeline over both transports, because Precognition rides
 * fetch rather than XHR.
 */

/** Three users on one team, so every placement table has rows to draw. */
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
        // The bulk POST must carry the column search on its query string, or the server
        // re-resolves a set the reader was not looking at.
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

        // Read once the modal is drawn, not after a fixed pause: null until it is.
        $modal = static fn (): ?string => $page->script(<<<'JS'
        (() => {
            const dialog = document.querySelector('[role="dialog"][data-slot="table-filters"]');
            if (dialog === null) return null;
            const reset = dialog.querySelector('[data-slot="table-filters-reset"]').getBoundingClientRect();
            const apply = dialog.querySelector('[data-slot="table-filters-apply"]').getBoundingClientRect();
            const grid = dialog.querySelector('[data-oriel-table-filters-grid]').getBoundingClientRect();

            return [
                dialog.querySelectorAll('[data-slot="table-filters-reset"]').length,
                dialog.querySelector('[data-slot="table-filters-header"]') === null,
                reset.top >= grid.bottom,
                Math.round((reset.top + reset.height / 2) - (apply.top + apply.height / 2)),
                reset.left > apply.right,
            ].join(',');
        })()
        JS);

        // One reset, no header row, beneath the controls, on Apply's row, after it.
        eventually(fn () => expect($modal())->toBe('1,true,true,0,true'));

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    }
});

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

    // A placement is a layout claim, so the assertion is a painted position rather than the
    // block's presence. Presence passes just as happily on a filter form rendered in the wrong
    // region entirely.
    $geometry = awaitMounted(visit('/oriel-filter-placement')->inLightMode())->script(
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

    // The width-bounded after-content block must paint after the pagination, not between the rows
    // and their pager: Oriel renders one flat container and the DOM order is the distinction from
    // below-content. v5 puts below-content inside the content container after the pager and
    // after-content outside it altogether, so after-content is last. An ordering assertion against
    // the table alone, not the pager, cannot see this.
    $geometry = awaitMounted(visit('/oriel-filter-placement')->inLightMode())->script(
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

// Round 24, R3-04. Typing navigates 400 ms after the last keystroke, so the answer to "app" can land
// while "appl" is still being typed and used to write "app" back over it. The first request is held
// inside the browser (rule 12) and released between the second keystroke and its debounce.
it('keeps what the reader typed when the answer to an earlier global search lands', function () {
    seedCrossMatchingUsers();

    $page = withoutMotion(visit('/oriel-users'));

    $page->script(<<<'JS'
        (function () {
        window.__sent = [];
        window.__held = null;
        window.__landed = false;
        if (window.__searchProbe) { return; }
        window.__searchProbe = true;
        var open = XMLHttpRequest.prototype.open;
        var send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) { this.__url = decodeURIComponent(String(url)); return open.apply(this, arguments); };
        XMLHttpRequest.prototype.send = function (body) {
            var xhr = this;
            var args = arguments;
            window.__sent.push(xhr.__url);
            if (window.__held === null && /search=app(&|$)/.test(xhr.__url)) {
                window.__held = function () { xhr.addEventListener('loadend', function () { window.__landed = true; }); send.apply(xhr, args); };
                return;
            }
            return send.apply(xhr, args);
        };
        })()
    JS);

    $page->type('[data-slot="table-search"] input', 'app');
    eventually(fn () => expect($page->script('window.__held !== null'))->toBeTrue());

    // The second keystroke, then the held answer, inside the debounce of the second term.
    $page->type('[data-slot="table-search"] input', 'appl');
    $page->script('window.__held()');
    eventually(fn () => expect($page->script('window.__landed'))->toBeTrue());
    // The answer is applied once the address carries its term, which is when the old box was reset.
    eventually(fn () => expect($page->script('/search=app(&|$)/.test(decodeURIComponent(location.search))'))->toBeTrue());

    expect($page->script('document.querySelector("[data-slot=table-search] input").value'))->toBe('appl');

    // The second term is still sent, and it is the one the server ends up applying.
    eventually(fn () => expect($page->script('window.__sent.some(function (u) { return /search=appl(&|$)/.test(u); })'))->toBeTrue());
    $page->assertValue('[data-slot="table-search"] input', 'appl')->assertNoJavaScriptErrors();
});
