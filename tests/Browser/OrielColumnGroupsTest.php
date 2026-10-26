<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\SavedView;
use App\Models\User;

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
    resizeAndSettle($page, $width, 900);

    return $page->assertScript(COLUMN_GROUPS_DERIVED, true);
}

/** The width's derivation has reached the header: the due date is visibleFrom md and Notes lg. */
const COLUMN_GROUPS_DERIVED = <<<'JS'
    !!document.querySelector('th[data-oriel-col-key="due_date"]') === (window.innerWidth >= 768)
        && !!document.querySelector('th[data-oriel-col-key="description"]') === (window.innerWidth >= 1024)
    JS;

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
    $toggle = function (string $label, string $key) use ($page): void {
        $page->click('[data-slot="table-column-manager-trigger"]');
        $page->click('[aria-label="Toggle '.$label.'"]')
            ->assertAttribute('[aria-label="Toggle '.$label.'"]', 'aria-checked', 'false');
        $page->click('[data-slot="table-column-manager-apply"]')
            ->assertScript('document.querySelectorAll(\'th[data-oriel-col-key="'.$key.'"]\').length', 0);
    };

    $toggle('Status', 'status');
    $groups = $page->script(COLUMN_GROUPS_GEOMETRY)['groups'];

    expect($groups[0])->toBe(['label' => 'Schedule', 'colspan' => 1, 'members' => ['due_date'], 'spans' => true]);

    $toggle('Due', 'due_date');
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

    $page->assertScript($sorted, 'yes')
        ->assertScript('document.querySelector(\'th[data-oriel-col-key="budget"]\').getAttribute("aria-sort")', 'ascending');

    expect($page->script(COLUMN_GROUPS_GEOMETRY)['groups'][1])->toBe(['label' => 'Money', 'colspan' => 2, 'members' => ['budget', 'code'], 'spans' => true]);
});

it('reorders a member inside its group by keyboard, and stops it at the group\'s edge', function () {
    $page = columnGroupsPage(1280);

    $page->keys('[aria-label="Reorder Code"]', 'Space');
    $page->keys('[aria-label="Reorder Code"]', 'ArrowLeft');
    $page->assertScript(COLUMN_GROUPS_LIVE, 'Moved Code to position 4 of 6.');
    // A second step would carry Code out of Money, past the due date, so it is refused.
    $page->keys('[aria-label="Reorder Code"]', 'ArrowLeft');
    $page->keys('[aria-label="Reorder Code"]', 'Space');
    $page->assertScript(COLUMN_GROUPS_LIVE, 'Dropped Code at position 4 of 6.');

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

    eventually(function () use ($page): void {
        $geometry = $page->script(COLUMN_GROUPS_GEOMETRY);

        expect($page->script(COLUMN_GROUP_LEAF_ORDER))->toBe(['status', 'name', 'budget', 'code'])
            ->and($geometry['groups'][0])->toBe(['label' => 'Schedule', 'colspan' => 1, 'members' => ['status'], 'spans' => true])
            ->and($geometry['spanned'])->toBe($geometry['leafCount']);
    });

    // Back at desktop width the due date returns inside its group, not stranded beside it.
    resizeAndSettle($page, 1280, 900);
    $page->assertScript(COLUMN_GROUPS_DERIVED, true);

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

// ---- Moving a whole group, and the manager's group toggle ----

const COLUMN_GROUPS_LIVE = 'document.querySelector(\'[data-slot="table-reorder-live"]\').textContent';

const COLUMN_GROUP_LEAF_ORDER = 'Array.from(document.querySelectorAll("th[data-oriel-col-key]")).map(function (th) { return th.getAttribute("data-oriel-col-key"); })';

/**
 * Presses the keys, then waits on what the reader hears for the last of them: the live region's
 * announcement is drawn by the same handler that moves the columns.
 */
function pressOn(mixed $page, string $label, string $announced, string ...$keys): void
{
    foreach ($keys as $key) {
        $page->keys('[aria-label="'.$label.'"]', $key);
    }

    $page->assertScript(COLUMN_GROUPS_LIVE, $announced);
}

it('moves a whole group by its grip from the keyboard, its members together and its heading still over them', function () {
    $page = columnGroupsPage(1280);

    pressOn($page, 'Reorder Money', 'Moved Money to position 2 of 4.', 'Space', 'ArrowLeft');

    expect($page->script(COLUMN_GROUPS_GEOMETRY)['groups'])->toBe([
        ['label' => 'Money', 'colspan' => 2, 'members' => ['budget', 'code'], 'spans' => true],
        ['label' => 'Schedule', 'colspan' => 2, 'members' => ['status', 'due_date'], 'spans' => true],
        ['label' => 'Notes', 'colspan' => 1, 'members' => ['description'], 'spans' => true],
    ]);
    expect($page->script(COLUMN_GROUP_LEAF_ORDER))->toBe(['name', 'budget', 'code', 'status', 'due_date', 'description']);
    // The grip kept the focus through the re-render, and the live region said where the group went.
    $page->assertScript('document.activeElement.getAttribute("aria-label")', 'Reorder Money');

    pressOn($page, 'Reorder Money', 'Dropped Money at position 2 of 4.', 'Space');
});

it('stops a group at the run edge and carries a cancelled move back', function () {
    $page = columnGroupsPage(1280);

    // Notes is already last, so nothing moves, and the reader hears it is still where it was.
    pressOn($page, 'Reorder Notes', 'Grabbed Notes. Position 4 of 4. Use arrow keys to move, space to drop, escape to cancel.', 'Space', 'ArrowRight');

    expect($page->script(COLUMN_GROUP_LEAF_ORDER))->toBe(['name', 'status', 'due_date', 'budget', 'code', 'description']);

    pressOn($page, 'Reorder Notes', 'Reordering cancelled. Notes returned to position 4 of 4.', 'Escape');
    pressOn($page, 'Reorder Schedule', 'Reordering cancelled. Schedule returned to position 2 of 4.', 'Space', 'ArrowRight', 'ArrowRight', 'Escape');

    expect($page->script(COLUMN_GROUP_LEAF_ORDER))->toBe(['name', 'status', 'due_date', 'budget', 'code', 'description']);
});

it('moves a group whose member the phone took off, the member keeping its place inside the group', function () {
    $page = columnGroupsPage(390);

    pressOn($page, 'Reorder Schedule', 'Dropped Schedule at position 3 of 3.', 'Space', 'ArrowRight', 'Space');

    expect($page->script(COLUMN_GROUP_LEAF_ORDER))->toBe(['name', 'budget', 'code', 'status']);

    resizeAndSettle($page, 1280, 900);
    $page->assertScript(COLUMN_GROUPS_DERIVED, true);

    // The due date returns inside Schedule, after its sibling, rather than stranded beside it.
    expect($page->script(COLUMN_GROUPS_GEOMETRY)['groups'][1])->toBe(['label' => 'Schedule', 'colspan' => 2, 'members' => ['status', 'due_date'], 'spans' => true]);
});

it('keeps the pointer drag bound to the group row, and writes the group move as the flat order', function () {
    $page = columnGroupsPage(1280);

    // The pointer path cannot be driven by Playwright (SortableJS rides native drag and drop) and
    // was driven live through agent-browser; this reads the binding, and the keyboard test above
    // writes through the same applyBlockOrder.
    $page->assertScript('Object.keys(document.querySelector(\'[data-slot="table-header-groups-row"]\')).some(function (k) { return k.indexOf("Sortable") === 0; })', true);

    pressOn($page, 'Reorder Schedule', 'Dropped Schedule at position 3 of 4.', 'Space', 'ArrowRight', 'Space');

    $stored = $page->script('JSON.stringify(Object.keys(localStorage).filter(function (k) { return k.indexOf("oriel:columns:") === 0; }).map(function (k) { return JSON.parse(localStorage.getItem(k)); }))');

    expect(json_decode($stored, true))->toBe([['order' => ['name', 'budget', 'code', 'status', 'due_date', 'description'], 'hidden' => []]]);
});

function columnGroupViewFixture(array $order): array
{
    $owner = User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com', 'role' => 'admin']);
    seedColumnGroupProjects();

    $view = SavedView::create([
        'table_key' => 'grouped-projects',
        'user_id' => $owner->id,
        'label' => 'Money first',
        'parameters' => ['per_page' => '5'],
        'columns' => ['order' => $order, 'hidden' => []],
        'is_default' => false,
        'shared' => false,
    ]);

    return [$owner, $view];
}

it('applies a saved view that moved a group, and falls back to the declared order for one that splits a group', function () {
    [, $whole] = columnGroupViewFixture(['name', 'budget', 'code', 'status', 'due_date', 'description']);

    $applied = withoutMotion(visit('/oriel-column-groups?as=owner@example.com&view='.$whole->id)->inLightMode());
    resizeAndSettle($applied, 1280, 900);
    $applied->assertScript(COLUMN_GROUPS_DERIVED, true);

    expect($applied->script(COLUMN_GROUP_LEAF_ORDER))->toBe(['name', 'budget', 'code', 'status', 'due_date', 'description']);

    $split = SavedView::create([
        'table_key' => 'grouped-projects',
        'user_id' => $whole->user_id,
        'label' => 'Broken',
        'parameters' => ['per_page' => '5'],
        'columns' => ['order' => ['name', 'budget', 'status', 'code', 'due_date', 'description'], 'hidden' => []],
        'is_default' => false,
        'shared' => false,
    ]);

    $fallback = withoutMotion(visit('/oriel-column-groups?as=owner@example.com&view='.$split->id)->inLightMode());
    resizeAndSettle($fallback, 1280, 900);
    $fallback->assertScript(COLUMN_GROUPS_DERIVED, true);

    expect($fallback->script(COLUMN_GROUP_LEAF_ORDER))->toBe(['name', 'status', 'due_date', 'budget', 'code', 'description'])
        ->and($fallback->script(COLUMN_GROUPS_GEOMETRY)['groups'])->toHaveCount(3);
});

const COLUMN_MANAGER_GROUP_STATE = <<<'JS'
    (function () {
        var state = function (el) { return el.getAttribute('aria-checked'); };
        var group = function (label) {
            return Array.from(document.querySelectorAll('[data-slot="table-column-group-toggle"]')).find(function (el) { return el.textContent.trim() === label; });
        };
        var read = function (label) {
            var el = group(label);
            return { checked: state(el), members: Array.from(el.closest('[data-slot="table-column-group"]').querySelectorAll('[data-slot="table-column-toggle"]')).map(function (m) { return m.getAttribute('data-column-key') + ':' + state(m); }) };
        };
        return { Schedule: read('Schedule'), Money: read('Money'), Notes: read('Notes') };
    })()
    JS;

function openColumnManager(mixed $page): void
{
    $page->click('[data-slot="table-column-manager-trigger"]')
        ->assertVisible('[data-slot="table-column-manager-apply"]');
}

it('nests the members under their group in the manager, and the group checkbox reads and moves them all', function () {
    $page = columnGroupsPage(1280);
    openColumnManager($page);

    expect($page->script(COLUMN_MANAGER_GROUP_STATE))->toBe([
        'Schedule' => ['checked' => 'true', 'members' => ['status:true', 'due_date:true']],
        'Money' => ['checked' => 'true', 'members' => ['budget:true', 'code:true']],
        'Notes' => ['checked' => 'true', 'members' => ['description:true']],
    ]);

    $page->click('[aria-label="Toggle Status"]');

    // One member off reads mixed, and nothing is applied until Apply.
    eventually(fn () => expect($page->script(COLUMN_MANAGER_GROUP_STATE)['Schedule'])->toBe(['checked' => 'mixed', 'members' => ['status:false', 'due_date:true']]));
    $page->assertScript('document.querySelectorAll("th[data-oriel-col-key=\"status\"]").length', 1);

    // A mixed group turns fully on, and again fully off.
    $page->click('[aria-label="Toggle Schedule"]');

    eventually(fn () => expect($page->script(COLUMN_MANAGER_GROUP_STATE)['Schedule'])->toBe(['checked' => 'true', 'members' => ['status:true', 'due_date:true']]));

    $page->click('[aria-label="Toggle Schedule"]');

    eventually(fn () => expect($page->script(COLUMN_MANAGER_GROUP_STATE)['Schedule'])->toBe(['checked' => 'false', 'members' => ['status:false', 'due_date:false']]));

    $page->script('document.querySelector(\'[data-slot="table-column-manager-apply"]\').click()');

    // The group's whole run left, so its heading did with it, and Money is the positive control.
    eventually(fn () => expect(array_column($page->script(COLUMN_GROUPS_GEOMETRY)['groups'], 'label'))->toBe(['Money', 'Notes'])
        ->and($page->script(COLUMN_GROUP_LEAF_ORDER))->toBe(['name', 'budget', 'code', 'description']));
});

it('announces the mixed group as axe computes it, and passes axe with the manager open in both modes', function (string $mode) {
    $page = columnGroupsPage(1280, $mode);
    openColumnManager($page);
    $page->click('[aria-label="Toggle Code"]')
        ->assertAttribute('[aria-label="Toggle Money"]', 'aria-checked', 'mixed');

    $computed = $page->script(<<<'JS'
        (function () {
            window.axe.setup(document.documentElement);
            try {
                var el = Array.from(document.querySelectorAll('[data-slot="table-column-group-toggle"]')).find(function (n) { return n.textContent.trim() === 'Money'; });
                var node = window.axe.utils.getNodeFromTree(el);
                return {
                    role: window.axe.commons.aria.getRole(node),
                    name: window.axe.commons.text.accessibleTextVirtual(node).trim(),
                    checked: el.getAttribute('aria-checked'),
                    valid: window.axe.commons.aria.validateAttrValue(node, 'aria-checked'),
                };
            } finally { window.axe.teardown(); }
        })()
        JS);

    expect($computed)->toBe(['role' => 'menuitemcheckbox', 'name' => 'Toggle Money', 'checked' => 'mixed', 'valid' => true]);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light', 'dark']);
