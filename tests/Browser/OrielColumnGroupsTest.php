<?php

declare(strict_types=1);

use App\Models\Project;

// Column groups (v5's ColumnGroup), measured rather than looked at. Each group heading is asserted
// by painted geometry against the leaf headings it spans, so a heading whose colspan drifted from
// what is drawn fails here even while every cell is present.

function seedColumnGroupProjects(): void
{
    foreach ([
        ['name' => 'Alpha', 'code' => 'AL-01', 'status' => 'active', 'due_date' => '2026-11-01', 'budget' => 1000, 'description' => 'The first project'],
        ['name' => 'Bravo', 'code' => 'BR-02', 'status' => 'planned', 'due_date' => '2026-12-01', 'budget' => 4000, 'description' => 'The second project'],
        ['name' => 'Charlie', 'code' => 'CH-03', 'status' => 'done', 'due_date' => '2027-01-01', 'budget' => 2500, 'description' => 'The third project'],
    ] as $attributes) {
        Project::factory()->create($attributes);
    }
}

function columnGroupsPage(int $width, string $mode = 'light')
{
    seedColumnGroupProjects();

    $page = withoutMotion(visit('/oriel-column-groups')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
    $page->resize($width, 900);
    $page->wait(0.4);

    return $page;
}

/**
 * Each group heading's colspan, the leaf headings under it by position, and whether its painted
 * box starts at its first member's left edge and ends at its last member's right edge.
 */
const COLUMN_GROUPS_GEOMETRY = <<<'JS'
    (function () {
        var row = document.querySelector('[data-slot="table-header-groups-row"]');
        var leaf = document.querySelector('th[data-oriel-col-key]').parentElement;
        if (!row) { return { groups: [], spanned: 0, leafCount: leaf.children.length }; }
        var heads = Array.from(leaf.children);
        var at = 0;
        var groups = [];
        Array.from(row.children).forEach(function (cell) {
            var span = cell.colSpan;
            if (cell.tagName === 'TH') {
                var box = cell.getBoundingClientRect();
                var first = heads[at].getBoundingClientRect();
                var last = heads[at + span - 1].getBoundingClientRect();
                groups.push({
                    label: cell.textContent.trim(),
                    colspan: span,
                    members: heads.slice(at, at + span).map(function (th) { return th.getAttribute('data-oriel-col-key'); }),
                    spans: Math.abs(box.left - first.left) < 1.5 && Math.abs(box.right - last.right) < 1.5,
                });
            }
            at += span;
        });
        return { groups: groups, spanned: at, leafCount: heads.length };
    })()
    JS;

it('spans each heading over exactly its drawn members at desktop width', function () {
    $geometry = columnGroupsPage(1280)->script(COLUMN_GROUPS_GEOMETRY);

    expect($geometry)->toBe([
        'groups' => [
            ['label' => 'Schedule', 'colspan' => 2, 'members' => ['status', 'due_date'], 'spans' => true],
            ['label' => 'Money', 'colspan' => 2, 'members' => ['budget', 'code'], 'spans' => true],
            ['label' => 'Notes', 'colspan' => 1, 'members' => ['description'], 'spans' => true],
        ],
        'spanned' => 7,
        'leafCount' => 7,
    ]);
});

it('narrows a heading over a member the phone takes off, and drops a group whose own flag does', function () {
    $geometry = columnGroupsPage(390)->script(COLUMN_GROUPS_GEOMETRY);

    // The due date is visibleFrom md and Notes visibleFrom lg; the selection cell and the project
    // name are the two leaf cells no heading spans.
    expect($geometry)->toBe([
        'groups' => [
            ['label' => 'Schedule', 'colspan' => 1, 'members' => ['status'], 'spans' => true],
            ['label' => 'Money', 'colspan' => 2, 'members' => ['budget', 'code'], 'spans' => true],
        ],
        'spanned' => 5,
        'leafCount' => 5,
    ]);
});

it('narrows a heading as the reader toggles its members off, and drops it with the last', function () {
    $page = columnGroupsPage(1280);
    $toggle = function (string $label) use ($page): void {
        $page->click('[data-slot="table-column-manager-trigger"]');
        $page->wait(0.3);
        $page->click('[aria-label="Toggle '.$label.'"]');
        $page->wait(0.2);
        $page->script('(function () { var apply = document.querySelector(\'[data-slot="table-column-manager-apply"]\'); if (apply) { apply.click(); } })()');
        $page->wait(0.3);
    };

    $toggle('Status');
    $groups = $page->script(COLUMN_GROUPS_GEOMETRY)['groups'];

    expect($groups[0])->toBe(['label' => 'Schedule', 'colspan' => 1, 'members' => ['due_date'], 'spans' => true]);

    $toggle('Due');
    $geometry = $page->script(COLUMN_GROUPS_GEOMETRY);

    // Schedule has nothing on screen and draws nothing; Money is the positive control.
    expect(array_column($geometry['groups'], 'label'))->toBe(['Money', 'Notes'])
        ->and($geometry['groups'][0]['spans'])->toBeTrue()
        ->and($geometry['spanned'])->toBe($geometry['leafCount']);
});

it('sorts by a member from its own heading under the group, and keeps the group over the answer', function () {
    $page = columnGroupsPage(1280);
    $sorted = <<<'JS'
        (function () {
            return window.performance.getEntriesByType('resource').some(function (e) {
                return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest') && decodeURIComponent(e.name).indexOf('sort=budget') !== -1;
            }) ? 'yes' : 'no';
        })()
        JS;

    $page->assertScript($sorted, 'no');
    $page->click('th[data-oriel-col-key="budget"] [data-slot="table-sort-column"]');
    $page->wait(0.6);

    $page->assertScript($sorted, 'yes')
        ->assertScript('document.querySelector(\'th[data-oriel-col-key="budget"]\').getAttribute("aria-sort")', 'ascending');

    expect($page->script(COLUMN_GROUPS_GEOMETRY)['groups'][1])->toBe(['label' => 'Money', 'colspan' => 2, 'members' => ['budget', 'code'], 'spans' => true]);
});

it('reorders a member inside its group by keyboard, and stops it at the group\'s edge', function () {
    $page = columnGroupsPage(1280);

    $page->keys('[aria-label="Reorder Code"]', 'Space');
    $page->keys('[aria-label="Reorder Code"]', 'ArrowLeft');
    $page->wait(0.2);
    // A second step would carry Code out of Money, past the due date, so it is refused.
    $page->keys('[aria-label="Reorder Code"]', 'ArrowLeft');
    $page->keys('[aria-label="Reorder Code"]', 'Space');
    $page->wait(0.2);

    expect($page->script(COLUMN_GROUPS_GEOMETRY)['groups'])->toBe([
        ['label' => 'Schedule', 'colspan' => 2, 'members' => ['status', 'due_date'], 'spans' => true],
        ['label' => 'Money', 'colspan' => 2, 'members' => ['code', 'budget'], 'spans' => true],
        ['label' => 'Notes', 'colspan' => 1, 'members' => ['description'], 'spans' => true],
    ]);
});

it('steps an ungrouped column past a group whose member the phone took off', function () {
    $page = columnGroupsPage(390);

    // The due date is off this screen but keeps its slot inside Schedule; Project still passes the
    // whole group in one press.
    $page->keys('[aria-label="Reorder Project"]', 'Space');
    $page->keys('[aria-label="Reorder Project"]', 'ArrowRight');
    $page->keys('[aria-label="Reorder Project"]', 'Space');
    $page->wait(0.2);

    $geometry = $page->script(COLUMN_GROUPS_GEOMETRY);
    $heads = $page->script('Array.from(document.querySelectorAll("th[data-oriel-col-key]")).map(function (th) { return th.getAttribute("data-oriel-col-key"); })');

    expect($heads)->toBe(['status', 'name', 'budget', 'code'])
        ->and($geometry['groups'][0])->toBe(['label' => 'Schedule', 'colspan' => 1, 'members' => ['status'], 'spans' => true])
        ->and($geometry['spanned'])->toBe($geometry['leafCount']);

    // Back at desktop width the due date returns inside its group, not stranded beside it.
    $page->resize(1280, 900);
    $page->wait(0.4);

    expect($page->script(COLUMN_GROUPS_GEOMETRY)['groups'][0])->toBe(['label' => 'Schedule', 'colspan' => 2, 'members' => ['status', 'due_date'], 'spans' => true]);
});

it('keeps the summary footer under its leaf column beneath the grouped header', function () {
    $footer = columnGroupsPage(1280)->script(<<<'JS'
        (function () {
            var head = document.querySelector('th[data-oriel-col-key="budget"]').getBoundingClientRect();
            var cell = document.querySelector('[data-oriel-summary-cell][data-oriel-summary-key="budget"]').getBoundingClientRect();
            return { aligned: Math.abs(head.left - cell.left) < 1.5 && Math.abs(head.right - cell.right) < 1.5, text: document.querySelector('[data-oriel-summary-cell][data-oriel-summary-key="budget"]').textContent.trim() };
        })()
        JS);

    expect($footer['aligned'])->toBeTrue()
        ->and($footer['text'])->toContain('7,500');
});

it('associates each data cell with its column heading and its group heading, as axe computes it', function () {
    $page = columnGroupsPage(1280)->assertNoAccessibilityIssues();

    $headers = $page->script(<<<'JS'
        (function () {
            window.axe.setup(document.documentElement);
            try {
                var row = document.querySelector('tbody tr[data-oriel-row-key]');
                var names = function (key) {
                    var th = document.querySelector('th[data-oriel-col-key="' + key + '"]');
                    var cell = row.children[Array.from(th.parentElement.children).indexOf(th)];
                    return window.axe.commons.table.getHeaders(cell).map(function (h) { return h.textContent.trim(); }).sort();
                };
                return { budget: names('budget'), status: names('status'), name: names('name') };
            } finally { window.axe.teardown(); }
        })()
        JS);

    expect($headers)->toBe(['budget' => ['Budget', 'Money'], 'status' => ['Schedule', 'Status'], 'name' => ['Project']]);
});

it('passes axe at both widths in both modes', function (string $mode, int $width) {
    columnGroupsPage($width, $mode)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark'])->with([390, 1280]);
