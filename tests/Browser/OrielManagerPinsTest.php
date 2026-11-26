<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

// One relation manager's table, in its deferred region, under the stacked mobile layout: computed
// geometry either side of the breakpoint, and axe. The saved view inside the region is
// tests/Feature/OrielManagerPinsTest.php.

function managerPinsPage(int $width, string $query = '', string $mode = 'light')
{
    $project = Project::factory()->create(['name' => 'Pinned']);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Open mine', 'done' => false]);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Done mine', 'done' => true]);

    $page = withoutMotion(visit("/oriel-manager-pins/{$project->id}{$query}")->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
    resizeAndSettle($page, $width);
    $page->assertSee('Open mine');

    return $page;
}

it('stacks the manager table below sm and is a table again above it', function (int $width, string $rowDisplay, int $headCells): void {
    $page = managerPinsPage($width);
    $read = static fn (): array => $page->script(<<<'JS'
        (function () {
            var row = document.querySelector('tbody tr[data-oriel-row-key]');
            return {
                rowDisplay: getComputedStyle(row).display,
                heads: document.querySelectorAll('th[data-oriel-col-key]').length,
                pageFits: document.documentElement.scrollWidth <= window.innerWidth,
            };
        })()
        JS);

    // The table restacks on the viewport's media query change, which lands in a rendering step
    // after the resize, so the read waits on the row's display.
    $geometry = eventually(function () use ($read, $rowDisplay): array {
        $geometry = $read();

        expect($geometry['rowDisplay'])->toBe($rowDisplay);

        return $geometry;
    });

    expect($geometry['rowDisplay'])->toBe($rowDisplay)
        ->and($geometry['heads'] > 0)->toBe($headCells > 0)
        ->and($geometry['pageFits'])->toBeTrue();
})->with([
    'phone' => [390, 'block', 0],
    'desktop' => [1100, 'table-row', 1],
]);

it('keeps the manager table accessible in both modes', function (string $mode): void {
    managerPinsPage(1100, '', $mode)->assertNoAccessibilityIssues();
})->with(['light', 'dark']);
