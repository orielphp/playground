<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;

// The attach form's picker as a table: the picker's table is withheld and filled by the follow-up,
// inside an action modal that sits on a table's header action, and the attach writes what was chosen.

it('attaches the person chosen from the picker\'s table', function () {
    $project = Project::factory()->create(['name' => 'Apollo']);
    $grace = User::factory()->create(['name' => 'Grace Hopper', 'demo' => true]);
    User::factory()->create(['name' => 'Alan Turing', 'demo' => true]);

    $page = withoutMotion(visit("/oriel-attach-picker/{$project->id}")->inLightMode());

    $page->click('Attach')
        ->assertVisible('[role="dialog"]:has-text("Attach Collaborator")')
        ->click('[role="dialog"] [data-oriel-table-select-trigger]')
        ->assertSeeIn('[data-oriel-table-select-modal]', 'Grace Hopper')
        ->type('[data-oriel-table-select-modal] [data-slot="table-search"] input', 'Grace')
        ->assertDontSeeIn('[data-oriel-table-select-modal]', 'Alan Turing')
        ->click('[data-oriel-table-select-modal] tr:has-text("Grace Hopper") [data-slot="table-select-row"]')
        ->click('[data-oriel-table-select-modal] [data-oriel-table-select-submit]')
        ->assertMissing('[data-oriel-table-select-modal]')
        ->assertSeeIn('[role="dialog"]', 'Grace Hopper')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertMissing('[role="dialog"]')
        // The manager's write redirects to the parent's edit page.
        ->assertSee('Edit Apollo')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    expect($project->collaborators()->pluck('users.id')->all())->toBe([$grace->id]);
});

it('passes axe with the picker stacked over the attach form, in both modes', function (string $mode) {
    $project = Project::factory()->create();
    User::factory()->create(['name' => 'Grace Hopper', 'demo' => true]);

    $page = withoutMotion(visit("/oriel-attach-picker/{$project->id}")->{$mode}());

    $page->click('Attach')
        ->assertVisible('[role="dialog"]:has-text("Attach Collaborator")')
        ->click('[role="dialog"] [data-oriel-table-select-trigger]')
        ->assertSeeIn('[data-oriel-table-select-modal]', 'Grace Hopper')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['inLightMode', 'inDarkMode']);
