<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use Illuminate\Pagination\Cursor;

/**
 * ADR-0100 D4 in the browser: a simple table and a cursor table on one page.
 * Rule 9: the property under test is the page key each control writes, read off
 * the address bar the visit leaves, beside the rows that come back for it.
 */
function seedPaginationModesDemo(): void
{
    $project = Project::factory()->create(['name' => 'Anchor project', 'status' => 'active', 'budget' => 1000]);

    foreach (range(2, 12) as $n) {
        Project::factory()->create(['name' => sprintf('Ledger %02d', $n), 'status' => 'planned', 'budget' => $n * 1000]);
    }

    foreach (range(1, 8) as $n) {
        Task::factory()->create(['project_id' => $project->id, 'title' => "Step {$n}", 'done' => false]);
    }
}

/** A Playwright selector for the section a click lands in. */
function paginationSection(string $heading): string
{
    return '[data-slot="card"]:has-text("'.$heading.'")';
}

/** The same section as a DOM expression, since `:has-text` is Playwright's alone. */
function paginationCard(string $heading): string
{
    return '[...document.querySelectorAll(\'[data-slot="card"]\')].find((card) => card.textContent.includes("'.$heading.'"))';
}

/**
 * @return list<string>
 */
function paginationRowText(mixed $page, string $heading): array
{
    return array_map('strval', (array) $page->script(
        '[...'.paginationCard($heading).'.querySelectorAll(\'[data-slot="table-body"] tr\')].map((tr) => tr.querySelector("td").textContent.trim())',
    ));
}

function paginationHas(mixed $page, string $heading, string $selector): bool
{
    return (bool) $page->script(paginationCard($heading).'.querySelectorAll(\''.$selector.'\').length > 0');
}

it('pages the simple table by number with Previous and Next only', function () {
    seedPaginationModesDemo();

    $page = withoutMotion(visit('/oriel-pagination')->inLightMode());
    $page->assertSee('Step 8');

    $tasks = paginationSection('Recent tasks');

    expect(paginationHas($page, 'Recent tasks', '[data-slot="table-pagination-summary"], [data-slot="pagination-item"]'))->toBeFalse()
        ->and(paginationHas($page, 'Recent tasks', '[data-slot="table-pagination-previous"]'))->toBeFalse()
        ->and(paginationHas($page, 'Recent tasks', '[data-slot="table-pagination-next"]'))->toBeTrue()
        ->and(paginationRowText($page, 'Recent tasks'))->toBe(['Step 8', 'Step 7', 'Step 6', 'Step 5', 'Step 4']);

    $page->click($tasks.' [data-slot="table-pagination-next"]')->assertSee('Step 3');

    expect($page->script('location.search'))->toContain('activity%5Bpage%5D=2')
        ->and(paginationRowText($page, 'Recent tasks'))->toBe(['Step 3', 'Step 2', 'Step 1'])
        ->and(paginationHas($page, 'Recent tasks', '[data-slot="table-pagination-next"]'))->toBeFalse();

    $page->click($tasks.' [data-slot="table-pagination-previous"]')->assertSee('Step 8');

    expect($page->script('location.search'))->toContain('activity%5Bpage%5D=1');
});

it('pages the cursor table by an opaque token on its own page key, and back', function () {
    seedPaginationModesDemo();

    $page = withoutMotion(visit('/oriel-pagination')->inLightMode());
    $page->assertSee('Anchor project');

    $ledger = paginationSection('Project ledger');
    $first = paginationRowText($page, 'Project ledger');

    $page->click($ledger.' [data-slot="table-pagination-next"]')->assertSee('Ledger 06');

    $search = (string) $page->script('location.search');
    parse_str(ltrim($search, '?'), $query);

    // A token, not a number, and on the ledger's own key: the simple table's
    // page is untouched.
    expect($query['ledger']['page'] ?? null)->toBeString()->not->toMatch('/^\d+$/')
        ->and($query)->not->toHaveKey('activity')
        ->and(paginationRowText($page, 'Project ledger'))->toBe(['Ledger 06', 'Ledger 07', 'Ledger 08', 'Ledger 09', 'Ledger 10']);

    $page->click($ledger.' [data-slot="table-pagination-previous"]')->assertSee('Anchor project');

    expect(paginationRowText($page, 'Project ledger'))->toBe($first);
});

it('starts a hand-edited cursor at the first page instead of failing', function () {
    seedPaginationModesDemo();

    $edited = rawurlencode((new Cursor(['name' => 'Ledger 09'], true))->encode());

    withoutMotion(visit("/oriel-pagination?ledger%5Bpage%5D={$edited}")->inLightMode())
        ->assertSee('Anchor project')
        ->assertNoJavaScriptErrors();
});

it('starts the cursor over when the reader sorts', function () {
    seedPaginationModesDemo();

    $page = withoutMotion(visit('/oriel-pagination')->inLightMode());
    $ledger = paginationSection('Project ledger');

    $page->click($ledger.' [data-slot="table-pagination-next"]')->assertSee('Ledger 06');
    $page->click($ledger.' th button:has-text("Budget")')->assertSee('Anchor project');

    expect(paginationRowText($page, 'Project ledger'))->toBe(['Anchor project', 'Ledger 02', 'Ledger 03', 'Ledger 04', 'Ledger 05'])
        ->and(paginationHas($page, 'Project ledger', '[data-slot="table-pagination-previous"]'))->toBeFalse();
});

it('keeps both controls inside the section at a phone width', function () {
    seedPaginationModesDemo();

    $page = withoutMotion(visit('/oriel-pagination?activity%5Bpage%5D=2')->inLightMode())->resize(390, 844);
    $page->assertSee('Step 3');

    $boxes = (array) $page->script('(() => { const s = '.paginationCard('Recent tasks').'; const b = s.querySelector(\'[data-slot="table-pagination-previous"]\').getBoundingClientRect(); return { right: b.right, section: s.getBoundingClientRect().right, scroll: document.documentElement.scrollWidth, width: innerWidth }; })()');

    expect($boxes['right'])->toBeLessThanOrEqual($boxes['section'])
        ->and($boxes['scroll'])->toBeLessThanOrEqual($boxes['width']);
});

it('passes axe with both bars drawn, in both modes', function () {
    seedPaginationModesDemo();

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        withoutMotion(visit('/oriel-pagination?activity%5Bpage%5D=2')->{$mode}())
            ->assertSee('Step 3')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
