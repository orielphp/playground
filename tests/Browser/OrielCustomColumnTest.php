<?php

declare(strict_types=1);

use App\Models\HR\Project;

// A CustomColumn's cell where only a browser proves it: the application's Vue component is drawn in
// the Projects list's Progress column, one per row with that row's key, and the page still passes
// axe. The serialised column is tests/Feature/Projects/ProjectsTest.php.

it('draws the registered progress bar in each row of the Progress column', function () {
    $over = Project::factory()->create(['name' => 'Over', 'estimated_hours' => 10, 'actual_hours' => 12, 'start_date' => '2026-10-01']);
    $half = Project::factory()->create(['name' => 'Half', 'estimated_hours' => 10, 'actual_hours' => 5, 'start_date' => '2026-09-01']);

    $page = withoutMotion(visit('/projects'))->assertSee('Over');

    $drawn = (array) $page->script(<<<'JS'
        [...document.querySelectorAll('[data-slot="playground-progress-bar"]')].map((bar) => ({
            key: bar.dataset.rowKey,
            text: bar.textContent.trim(),
            now: bar.querySelector('[role="progressbar"]').getAttribute('aria-valuenow'),
            fill: bar.querySelector('[role="progressbar"] > div').style.width,
        }))
    JS);

    expect($drawn)->toBe([
        ['key' => (string) $over->id, 'text' => '120%', 'now' => '120', 'fill' => '100%'],
        ['key' => (string) $half->id, 'text' => '50%', 'now' => '50', 'fill' => '50%'],
    ]);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});
