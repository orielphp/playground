<?php

declare(strict_types=1);

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;

// ADR-0009 layer 4 for ADR-0029: the resource screens (List, Create, Edit)
// served by the generic shipped pages. DB-backed, so the file opts back into
// RefreshDatabase like the users suite; the browser plugin's in-process
// server shares this app container and sees the factory rows.
uses(RefreshDatabase::class);

// No selection column here (the projects table declares no bulk actions), so
// the name is the first body cell.
const FIRST_PROJECT_CELL = '[data-slot="table-body"] tr:first-child td:nth-child(1)';

function seedTwoProjects(): void
{
    Project::factory()->create([
        'name' => 'Wire protocol v2',
        'status' => 'active',
        'due_date' => '2026-09-15',
        'tags' => ['sdui', 'wire'],
        'created_at' => now()->subDay(),
    ]);
    Project::factory()->create([
        'name' => 'Renderer audit',
        'status' => 'planned',
        'due_date' => '2026-10-01',
        'tags' => ['vue'],
        'created_at' => now()->subDays(2),
    ]);
}

it('lists the seeded projects with the status badge and the default create action, axe-clean in light', function () {
    seedTwoProjects();

    visit('/oriel-projects')->inLightMode()
        ->assertSee('Projects')
        ->assertSee('Wire protocol v2')
        ->assertSee('Renderer audit')
        // The badge decoration survives the resource path (ADR-0024).
        ->assertVisible('[data-slot="table-body"] [data-slot="badge"] >> nth=0')
        // The R5 default Create action, labelled with the v5 literal.
        ->assertSee('New project')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the list dark and axe-clean', function () {
    seedTwoProjects();

    visit('/oriel-projects')->inDarkMode()
        ->assertSee('Wire protocol v2')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('creates a project: invalid submit shows errors, a valid one toasts Created and lands on edit', function () {
    visit('/oriel-projects')->inLightMode()
        ->click('text=New project')
        ->assertPathIs('/oriel-projects/create')
        ->assertSee('Create project')
        // Invalid first: empty name (required is a UI hint only, so the submit
        // reaches the FormRequest and comes back with the error bag).
        ->submit()
        ->assertVisible('[data-slot="field-error"]')
        ->assertSee('The name field is required.')
        // Then valid: the redirect lands on the new record's edit page (R3),
        // prefilled, with the Created toast riding the flash.
        ->fill('[placeholder="Project name"]', 'Fresh initiative')
        ->submit()
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Created')
        ->assertPathEndsWith('/edit')
        ->assertSee('Edit project')
        ->assertValue('[placeholder="Project name"]', 'Fresh initiative')
        ->assertNoJavaScriptErrors();

    // The new row is visible on the index afterwards.
    visit('/oriel-projects')
        ->assertSee('Fresh initiative')
        ->assertNoJavaScriptErrors();
});

it('opens edit from a row click, shows the prefilled compound state, saves, and toasts Saved', function () {
    seedTwoProjects();

    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();

    visit('/oriel-projects')->inLightMode()
        ->click(FIRST_PROJECT_CELL.' a')
        ->assertPathIs("/oriel-projects/{$project->id}/edit")
        ->assertValue('[placeholder="Project name"]', 'Wire protocol v2')
        // The tags array prefill renders as removable pills (the compound
        // fill contract, ADR-0029 R4 over the ADR-0027 wire shape).
        ->assertVisible('[aria-label="Remove sdui"]')
        ->assertVisible('[aria-label="Remove wire"]')
        ->fill('[placeholder="Project name"]', 'Wire protocol v3')
        ->submit()
        // Update redirects to the index (R3) with the Saved toast, and the
        // edited cell shows the new value by construction.
        ->assertPathIs('/oriel-projects')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Saved')
        ->assertSee('Wire protocol v3')
        ->assertNoJavaScriptErrors();
});

it('deletes a project through the confirmation dialog and toasts Deleted', function () {
    seedTwoProjects();

    withoutMotion(visit('/oriel-projects')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child >> text=Delete')
        ->assertSee('Are you sure?')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Deleted')
        ->assertDontSee('Wire protocol v2')
        ->assertSee('Renderer audit')
        ->assertNoJavaScriptErrors();
});

it('passes axe on the create screen in both modes, including the open calendar (the non-default DatePicker render)', function () {
    // withoutMotion so the popover opens instantly at full opacity: axe scans
    // the settled calendar, not the fade-in transient (ADR-0009 open-state rule).
    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->assertSee('Create project')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-projects/create')->inDarkMode())
        ->click('[data-slot="popover-trigger"]')
        ->assertVisible('[data-slot="calendar"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes axe on the edit screen in both modes', function () {
    seedTwoProjects();

    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();

    visit("/oriel-projects/{$project->id}/edit")->inLightMode()
        ->assertSee('Edit project')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    visit("/oriel-projects/{$project->id}/edit")->inDarkMode()
        ->assertVisible('[aria-label="Remove sdui"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ADR-0031: the select breadth on the resource screens — the stack multiple()
// chips, the owner relationship search through the resource options route,
// and the edit-value guarantee with zero option fetches.

it('renders stack chips from the record, removes one, adds one from the list, and round-trips the save (ADR-0031 D4)', function () {
    seedTwoProjects();

    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();
    $project->update(['stack' => ['laravel', 'vue']]);

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertVisible('[data-oriel-select-chip="laravel"]')
        ->assertVisible('[data-oriel-select-chip="vue"]')
        // Remove one chip through its interpolated aria.
        ->click('[aria-label="Remove Vue"]')
        ->assertMissing('[data-oriel-select-chip="vue"]')
        // Add one from the browse-all list (static options show while the
        // query is empty, E2).
        ->click('[data-oriel-select="stack"] input')
        ->click('[data-oriel-select-option="pest"]')
        ->assertVisible('[data-oriel-select-chip="pest"]')
        ->submit()
        ->assertPathIs('/oriel-projects')
        ->assertSee('Saved')
        ->assertNoJavaScriptErrors();

    expect($project->refresh()->stack)->toBe(['laravel', 'pest']);
});

it('renders the truncated-preload owner label with zero option fetches (ADR-0031 D5)', function () {
    seedTwoProjects();
    App\Models\User::factory()->count(6)->create();
    $owner = App\Models\User::factory()->create(['name' => 'Amara Okafor']);

    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();
    $project->update(['owner_id' => $owner->id]);

    visit("/oriel-projects/{$project->id}/edit")->inLightMode()
        // The single combobox input displays the selected pair's label, which
        // rode selectedOptions because the optionsLimit(5) preload missed it.
        ->assertValue('[data-oriel-select="owner_id"] input', 'Amara Okafor')
        // Zero option fetches: the label came from the wire, not the endpoint.
        ->assertScript("window.performance.getEntriesByType('resource').filter(function (e) { return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest') && /options/.test(e.name); }).length", 0)
        ->assertNoJavaScriptErrors();
});

it('searches owners through the resource options route, picks a result, and saves it (ADR-0031 D1/D2)', function () {
    seedTwoProjects();
    App\Models\User::factory()->count(6)->create();
    $priya = App\Models\User::factory()->create(['name' => 'Priya Verma']);

    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->fill('[data-oriel-select="owner_id"] input', 'priya')
        // The debounced fetch lands and the result replaces the list (the
        // assertion's own retry rides out the 1000ms default debounce).
        ->assertVisible('[data-oriel-select-option="'.$priya->id.'"]')
        ->click('[data-oriel-select-option="'.$priya->id.'"]')
        ->assertValue('[data-oriel-select="owner_id"] input', 'Priya Verma')
        ->submit()
        ->assertPathIs('/oriel-projects')
        ->assertSee('Saved')
        ->assertNoJavaScriptErrors();

    expect($project->refresh()->owner_id)->toBe($priya->id);
});

it('passes axe with the stack and owner lists open (settled) in both modes (ADR-0031)', function () {
    seedTwoProjects();
    App\Models\User::factory()->count(3)->create();

    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->click('[data-oriel-select="stack"] input')
        ->assertVisible('[data-oriel-select-listbox]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-projects/create')->inDarkMode())
        ->click('[data-oriel-select="owner_id"] input')
        ->assertVisible('[data-oriel-select-listbox]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
