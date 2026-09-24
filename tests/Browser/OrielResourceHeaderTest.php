<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

/**
 * ADR-0100 D1 in the browser: the resource page header row and the two widget
 * bands. The header is a LAYOUT change (a Flex that stacks below `sm` and is a
 * row from it), so rule 3(c) makes painted positions the property under test,
 * never presence: v5's header puts the actions beside the heading from `sm`
 * and under it on a phone (`panels/resources/css/components/header.css:2`).
 */
function seedResourceHeaderDemo(): Project
{
    $apollo = Project::factory()->create(['name' => 'Apollo relaunch', 'status' => 'active', 'budget' => 120000]);
    Project::factory()->create(['name' => 'Borealis audit', 'status' => 'active', 'budget' => 30000]);
    Project::factory()->create(['name' => 'Cobalt sweep', 'status' => 'planned', 'budget' => 5000]);

    Project::factory()->create(['name' => 'Dormant idea', 'status' => 'planned'])->delete();

    Task::factory()->count(3)->create(['project_id' => $apollo->id, 'done' => false]);
    Task::factory()->count(2)->create(['project_id' => $apollo->id, 'done' => true]);

    return $apollo;
}

/**
 * The painted boxes the assertions compare, read in one pass.
 *
 * @return array<string, mixed>
 */
function resourceHeaderBoxes(mixed $page, string $actionLabel): array
{
    return (array) $page->script(<<<JS
        (() => {
            const box = (el) => { if (!el) return null; const r = el.getBoundingClientRect(); return { top: r.top, bottom: r.bottom, left: r.left, right: r.right }; };
            const h1 = document.querySelector('main h1') || document.querySelector('h1');
            const header = h1.closest('[data-slot="flex"]');
            const action = [...(header ? header.querySelectorAll('a, button') : [])].find((el) => el.textContent.trim() === '{$actionLabel}');
            const stats = [...document.querySelectorAll('[data-slot="stat"]')];
            const search = document.querySelector('[data-slot="table-search"]');
            const table = document.querySelector('[data-slot="table-container"]');
            return {
                h1: box(h1),
                header: box(header),
                headerDirection: header ? getComputedStyle(header).flexDirection : null,
                action: box(action),
                stats: stats.map((el) => ({ label: el.querySelector('[data-slot="stat-label"]').textContent.trim(), value: el.querySelector('[data-slot="stat-value"]').textContent.trim(), box: box(el) })),
                statTracks: stats[0] ? getComputedStyle(stats[0].closest('.grid')).gridTemplateColumns.split(' ').length : 0,
                search: box(search),
                table: box(table),
            };
        })()
    JS);
}

it('draws the list page Create action beside the heading from sm and under it on a phone', function () {
    seedResourceHeaderDemo();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode())->resize(1280, 900);
    $page->assertSee('Apollo relaunch');

    $wide = resourceHeaderBoxes($page, 'New project');

    // Beside: one row, the button at the row's far edge and level with the heading.
    expect($wide['headerDirection'])->toBe('row')
        ->and($wide['action'])->not->toBeNull()
        ->and($wide['action']['top'])->toBeLessThan($wide['h1']['bottom'])
        ->and($wide['action']['bottom'])->toBeGreaterThan($wide['h1']['top'])
        ->and($wide['action']['left'])->toBeGreaterThan($wide['h1']['right'])
        ->and(abs($wide['action']['right'] - $wide['header']['right']))->toBeLessThan(1.0);

    // The table toolbar no longer carries it (the other half of the move):
    // the header's is the only one on the page.
    expect($page->script('[...document.querySelectorAll("a, button")].filter((el) => el.textContent.trim() === "New project").length'))->toBe(1);

    $page->resize(390, 844);

    $narrow = resourceHeaderBoxes($page, 'New project');

    // Under: a column, the button below the heading and flush with its start.
    expect($narrow['headerDirection'])->toBe('column')
        ->and($narrow['action']['top'])->toBeGreaterThanOrEqual($narrow['h1']['bottom'])
        ->and(abs($narrow['action']['left'] - $narrow['h1']['left']))->toBeLessThan(1.0)
        ->and($narrow['action']['right'])->toBeLessThan($narrow['header']['right']);
});

it('places the header widgets between the header and the table and the footer widget after it', function () {
    seedResourceHeaderDemo();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode())->resize(1280, 900);
    $page->assertSee('Apollo relaunch');

    $boxes = resourceHeaderBoxes($page, 'New project');
    $byLabel = array_column(array_map(static fn (mixed $stat): array => (array) $stat, $boxes['stats']), null, 'label');

    expect(array_keys($byLabel))->toBe(['Projects in view', 'Active in view', 'Budget in view', 'In the bin'])
        ->and($boxes['statTracks'])->toBe(3);

    foreach (['Projects in view', 'Active in view', 'Budget in view'] as $label) {
        $box = (array) $byLabel[$label]['box'];

        expect($box['top'])->toBeGreaterThan($boxes['header']['bottom'])
            ->and($box['bottom'])->toBeLessThan($boxes['search']['top']);
    }

    expect(((array) $byLabel['In the bin']['box'])['top'])->toBeGreaterThan($boxes['table']['bottom'])
        ->and($byLabel['In the bin']['value'])->toBe('1')
        ->and($byLabel['Projects in view']['value'])->toBe('3')
        ->and($byLabel['Active in view']['value'])->toBe('2')
        ->and($byLabel['Budget in view']['value'])->toBe('$155,000');
});

it('moves the header counts with a search the reader types into the table', function () {
    seedResourceHeaderDemo();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());
    $page->assertSee('Borealis audit');

    $page->type('[data-slot="table-search"] input', 'Apollo')
        ->assertQueryStringHas('search', 'Apollo')
        ->assertDontSee('Borealis audit');

    $stats = array_column(array_map(static fn (mixed $stat): array => (array) $stat, resourceHeaderBoxes($page, 'New project')['stats']), 'value', 'label');

    expect($stats['Projects in view'])->toBe('1')
        ->and($stats['Active in view'])->toBe('1')
        ->and($stats['Budget in view'])->toBe('$120,000');
});

it('draws the view page Edit action beside the heading and the record counts under it', function () {
    $apollo = seedResourceHeaderDemo();

    $page = withoutMotion(visit("/oriel-projects/{$apollo->id}")->inLightMode())->resize(1280, 900);
    $page->assertSee('View project');

    $boxes = resourceHeaderBoxes($page, 'Edit');
    $stats = array_column(array_map(static fn (mixed $stat): array => (array) $stat, $boxes['stats']), 'value', 'label');

    expect($boxes['headerDirection'])->toBe('row')
        ->and($boxes['action']['left'])->toBeGreaterThan($boxes['h1']['right'])
        ->and($boxes['action']['top'])->toBeLessThan($boxes['h1']['bottom'])
        ->and($stats)->toMatchArray(['Tasks' => '5', 'Open tasks' => '3', 'Collaborators' => '0']);

    $page->click('Edit')->assertPathIs("/oriel-projects/{$apollo->id}/edit");
});

it('passes axe on the list and view headers in both modes', function () {
    $apollo = seedResourceHeaderDemo();

    foreach (['/oriel-projects', "/oriel-projects/{$apollo->id}"] as $url) {
        withoutMotion(visit($url)->inLightMode())->assertSee('Apollo relaunch')->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
        withoutMotion(visit($url)->inDarkMode())->assertSee('Apollo relaunch')->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    }
});

// The docs visual ADR-0100 owed: the docs/15-pages.md recipe had never been rendered,
// and as written it split the row in half and painted its button mid-page.
// The dashboard carries the corrected recipe verbatim, so this pins the docs.
it('draws the docs page-header recipe with its action at the row edge and the subheading under the heading', function () {
    $page = withoutMotion(visit('/oriel-dashboard')->inLightMode())->resize(1280, 900);
    $page->assertSee('Everything your team is working on.');

    $boxes = resourceHeaderBoxes($page, 'View projects');
    $subheading = (array) $page->script('(() => { const r = [...document.querySelectorAll("h1 ~ *")].find((el) => el.textContent.trim() === "Everything your team is working on.").getBoundingClientRect(); return { top: r.top, left: r.left }; })()');

    expect($boxes['headerDirection'])->toBe('row')
        ->and(abs($boxes['action']['right'] - $boxes['header']['right']))->toBeLessThan(1.0)
        ->and($boxes['action']['left'])->toBeGreaterThan($boxes['h1']['right'])
        ->and($subheading['top'])->toBeGreaterThan($boxes['h1']['bottom'])
        ->and(abs($subheading['left'] - $boxes['h1']['left']))->toBeLessThan(1.0);

    $page->resize(390, 844);

    $narrow = resourceHeaderBoxes($page, 'View projects');

    expect($narrow['headerDirection'])->toBe('column')
        ->and(abs($narrow['action']['left'] - $narrow['h1']['left']))->toBeLessThan(1.0);
});
