<?php

declare(strict_types=1);

use App\Models\Project;

// A table with a query scope (ADR-0120). The scope is server-side, so the page shows what it
// keeps and nothing else; the search box is the reader's route to the rows, and it stays inside.

function seedScopeBrowserDemo(): void
{
    Project::factory()->create(['name' => 'Alpha live', 'status' => 'active']);
    Project::factory()->create(['name' => 'Charlie shipped', 'status' => 'done']);
}

it('shows only what the scope keeps and passes axe in both modes', function (string $mode) {
    seedScopeBrowserDemo();

    withoutMotion(visit('/oriel-table-scope')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}())
        ->assertSee('Alpha live')
        ->assertDontSee('Charlie shipped')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);

it('cannot reach a project outside the scope by searching for it', function () {
    seedScopeBrowserDemo();

    $page = visit('/oriel-table-scope?search=Charlie')->inLightMode();
    $page->assertDontSee('Charlie shipped')->assertNoJavaScriptErrors();

    visit('/oriel-table-scope?search=Alpha')->inLightMode()
        ->assertSee('Alpha live')
        ->assertNoJavaScriptErrors();
});
