<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use Illuminate\Pagination\Cursor;

/**
 * A simple table and a cursor table on one page. The property under test is the page key each
 * control writes, read off the address bar the visit leaves, beside the rows that come back for
 * it.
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

/** The same section as a DOM expression, since `:has-text` is Playwright's alone. */
function paginationCard(string $heading): string
{
    return '[...document.querySelectorAll(\'[data-slot="card"]\')].find((card) => card.textContent.includes("'.$heading.'"))';
}

it('keeps both controls inside the section at a phone width', function () {
    seedPaginationModesDemo();

    $page = resizeAndSettle(withoutMotion(visit('/oriel-pagination?activity%5Bpage%5D=2')->inLightMode()), 390, 844);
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
