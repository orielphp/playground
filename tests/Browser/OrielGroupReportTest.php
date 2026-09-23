<?php

declare(strict_types=1);

use App\Models\Project;

/**
 * ADR-0098 end to end: the groupsOnly() report and the selectGroupsOnly() table
 * on /oriel-group-report. The page holds two tables, so every selector is scoped
 * to its card by the card's heading.
 */
const GROUP_REPORT_CARD = '[data-slot="card"]:has-text("Budget by group")';
const GROUP_SELECTION_CARD = '[data-slot="card"]:has-text("Archive whole groups")';

/** Records every XHR body, the transport Inertia's post rides; prefixed for the suite-wide const namespace. */
const GROUP_REPORT_RECORD_BODIES_JS = <<<'JS'
    window.__orielGroupReportBodies = [];

    if (!window.__orielGroupReportSendProbe) {
        window.__orielGroupReportSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielGroupReportBodies.push(body);
            }
            return window.__orielGroupReportSendProbe.call(this, body);
        };
    }
JS;

function groupReportBrowserSeed(): void
{
    // Six active projects against the selection table's five-row page, so the
    // active group runs onto page 2.
    for ($i = 1; $i <= 6; $i++) {
        Project::factory()->create(['name' => sprintf('Active %02d', $i), 'status' => 'active', 'budget' => 1000 * $i]);
    }

    Project::factory()->create(['name' => 'Planned one', 'status' => 'planned', 'budget' => 500]);
}

/** The report card's layout, measured: row slots, headings, and each summary cell against its column header. */
const GROUP_REPORT_LAYOUT_JS = <<<'JS'
(() => {
    const card = [...document.querySelectorAll('[data-slot="card"]')].find((c) => c.textContent.includes('Budget by group'));
    const body = card.querySelector('[data-slot="table-body"]');
    const rows = [...body.querySelectorAll(':scope > tr')];
    const offsets = (key) => {
        const header = card.querySelector(`thead [data-oriel-col-key="${key}"]`).getBoundingClientRect();

        return rows.map((row) => {
            const cell = row.querySelector(`[data-oriel-summary-key="${key}"]`).getBoundingClientRect();

            return [Math.round(cell.left - header.left), Math.round(cell.width - header.width)];
        });
    };

    return {
        slots: rows.map((row) => row.getAttribute('data-slot')),
        headings: rows.map((row) => row.querySelector('th[scope="row"]')?.textContent.trim() ?? null),
        budgets: rows.map((row) => row.querySelector('[data-oriel-summary-key="budget"]').textContent.replace(/\s+/g, ' ').trim()),
        budgetOffsets: offsets('budget'),
        taskOffsets: offsets('tasks_count'),
        sortButtons: card.querySelectorAll('[data-slot="table-sort-column"]').length,
        checkboxes: card.querySelectorAll('[role="checkbox"]').length,
        pager: card.querySelectorAll('[data-slot="table-pagination-summary"]').length,
        footer: card.querySelector('tfoot')?.textContent.replace(/\s+/g, ' ').trim() ?? '',
        clientWidth: document.documentElement.clientWidth,
    };
})()
JS;

it('reports one row per group, each total under its own column, and no record', function () {
    groupReportBrowserSeed();

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = withoutMotion(visit('/oriel-group-report')->{$mode}()->resize(1400, 900));

        $layout = $page->script(GROUP_REPORT_LAYOUT_JS);

        expect($layout['clientWidth'])->toBe(1400)
            ->and($layout['slots'])->toBe(['table-group-summary', 'table-group-summary'])
            ->and($layout['headings'])->toBe(['Status: active', 'Status: planned'])
            ->and($layout['budgets'][0])->toContain('$21,000.00')->toContain('$3,500.00')
            ->and($layout['budgets'][1])->toContain('$500.00')
            // No sort, no selection, no pager: there is no record for any of them.
            ->and($layout['sortButtons'])->toBe(0)
            ->and($layout['checkboxes'])->toBe(0)
            ->and($layout['pager'])->toBe(0)
            ->and($layout['footer'])->toContain('$21,500.00');

        // Under their own columns, to the pixel, in every row.
        foreach ([...$layout['budgetOffsets'], ...$layout['taskOffsets']] as [$left, $width]) {
            expect(abs($left))->toBeLessThanOrEqual(1)
                ->and(abs($width))->toBeLessThanOrEqual(1);
        }

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    }
});

it('gives the projects back, paginated and sortable, when the reader turns grouping off', function () {
    groupReportBrowserSeed();

    $page = withoutMotion(visit('/oriel-group-report')->inLightMode());

    // Rule 9: the client writes the explicit empty value, namespaced to this
    // table, and the server reads it as "off" despite Laravel turning it into
    // null on the way in (fixed with this record).
    // Pest's assertQueryStringHas() parses a bracketed key into a nested array
    // and cannot name it, so the settled URL is read directly once the ungrouped
    // rows have painted.
    $page->click(GROUP_REPORT_CARD.' >> [data-slot="table-group-key"]')
        ->click('[role="option"] >> text="No grouping"')
        ->assertSeeIn(GROUP_REPORT_CARD, 'Active 01');

    expect($page->script('decodeURIComponent(window.location.search)'))->toContain('report[group]=&');

    $layout = $page->script(<<<'JS'
    (() => {
        const card = [...document.querySelectorAll('[data-slot="card"]')].find((c) => c.textContent.includes('Budget by group'));

        return {
            records: card.querySelectorAll('[data-slot="table-body"] > [data-slot="table-row"]').length,
            summaries: card.querySelectorAll('[data-slot="table-group-summary"]').length,
            sortButtons: card.querySelectorAll('[data-slot="table-sort-column"]').length,
            pager: card.querySelectorAll('[data-slot="table-pagination-summary"]').length,
        };
    })()
    JS);

    // The positive control for every absence the report asserts.
    expect($layout['records'])->toBe(7)
        ->and($layout['summaries'])->toBe(0)
        ->and($layout['sortButtons'])->toBeGreaterThan(0)
        ->and($layout['pager'])->toBe(1);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('removes the page checkbox and the Select all offer, keeps the row and group checkboxes, and archives the whole group', function () {
    groupReportBrowserSeed();

    $page = withoutMotion(visit('/oriel-group-report')->inLightMode());
    $page->script(GROUP_REPORT_RECORD_BODIES_JS);

    $controls = fn (): array => $page->script(<<<'JS'
    (() => {
        const card = [...document.querySelectorAll('[data-slot="card"]')].find((c) => c.textContent.includes('Archive whole groups'));

        return {
            groups: card.querySelectorAll('[data-slot="table-group-select"]').length,
            rows: card.querySelectorAll('[data-slot="table-select-row"]').length,
            page: card.querySelectorAll('[data-slot="table-select-page"]').length,
            selectAll: card.querySelectorAll('[data-slot="table-select-all-matching"]').length,
            records: card.querySelectorAll('[data-slot="table-body"] > [data-slot="table-row"]').length,
        };
    })()
    JS);

    // Page 1 shows five of the six active projects under one heading. The two
    // controls that select across groups are gone and the row checkboxes stay,
    // which is v5's reading of the flag: its row checkbox never reads it.
    expect($controls())->toBe(['groups' => 1, 'rows' => 5, 'page' => 0, 'selectAll' => 0, 'records' => 5]);

    $page->click(GROUP_SELECTION_CARD.' >> [data-slot="table-group-select"]')
        ->assertSeeIn(GROUP_SELECTION_CARD.' >> [data-slot="table-selection-count"]', '6 selected');

    // No "Select all" offer appears once something is selected, either.
    expect($controls()['selectAll'])->toBe(0);

    $page->click(GROUP_SELECTION_CARD.' >> text=Archive selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertSee('6 projects archived');

    $bodies = array_map(static fn (string $body): mixed => json_decode($body, true), $page->script('window.__orielGroupReportBodies'));
    $posted = array_values(array_filter($bodies, static fn (mixed $body): bool => is_array($body) && ($body['mode'] ?? null) === 'explicit'));

    expect($posted)->toHaveCount(1)
        ->and(array_map('intval', $posted[0]['records']))->toEqualCanonicalizing(Project::query()->where('status', 'active')->pluck('id')->all());

    $page->assertNoJavaScriptErrors();

    // The positive control for both absences: the projects table, grouped the
    // same way without the flag, draws the page checkbox and, once a row is
    // ticked, the "Select all" offer.
    $control = withoutMotion(visit('/oriel-projects?group=status')->inLightMode());

    $control->assertVisible('[data-slot="table-select-page"]')
        ->click('[data-slot="table-select-row"] >> nth=0')
        ->assertVisible('[data-slot="table-select-all-matching"]')
        ->assertNoJavaScriptErrors();
});

it('passes axe with a whole group selected, in both modes', function () {
    groupReportBrowserSeed();

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = withoutMotion(visit('/oriel-group-report')->{$mode}());

        $page->click(GROUP_SELECTION_CARD.' >> [data-slot="table-group-select"]')
            ->assertSeeIn(GROUP_SELECTION_CARD.' >> [data-slot="table-selection-count"]', '6 selected')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
