<?php

declare(strict_types=1);

use App\Models\Project;
use Illuminate\Support\Facades\Storage;

// File uploads in a real browser against a real endpoint and real storage.
//
// The stored-value render, the remove path, keyboard reach and axe. A real upload through attach()
// and the multipart round trip is ShopProductImagesTest; the endpoint, its pre-storage refusals and
// the persistence are Feature-tested (ProjectUploadTest); the request's progress, cancel and failure
// classification are renderer unit tests over a stubbed XMLHttpRequest.
//
// The CSRF-bearing upload cannot be proven by either Pest layer, so it is clicked live.

beforeEach(function (): void {
    Storage::fake('public');
});

it('renders both drop zones, so a single and a multiple field coexist on one form', function () {
    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->assertSee('Brief')
        ->assertSee('Attachments')
        ->assertScript("document.querySelectorAll('[data-slot=\"oriel-file-drop\"]').length", 2)
        // The multiple() field's input carries the attribute; the single one
        // does not. A positive control for the negative assertion beside it.
        ->assertScript("document.querySelectorAll('input[type=file][multiple]').length", 1)
        ->assertNoJavaScriptErrors();
});

it('renders a stored file on the edit form without fetching anything', function () {
    Storage::disk('public')->put('project-briefs/brief.pdf', 'bytes');
    $project = Project::factory()->create(['name' => 'Has a brief', 'brief_path' => 'project-briefs/brief.pdf']);

    // The DOM would look the same whether the filename came off the wire or off a fetch, so the
    // assertion is that no request was made for it. The upload endpoint is the only thing this
    // page would call.
    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertSee('brief.pdf')
        ->assertScript(
            "performance.getEntriesByType('resource').filter(e => e.name.includes('/upload')).length",
            0,
        )
        ->assertNoJavaScriptErrors();
});

it('removes a file from the field without asking the server to delete it', function () {
    Storage::disk('public')->put('project-briefs/brief.pdf', 'bytes');
    $project = Project::factory()->create(['name' => 'Removable', 'brief_path' => 'project-briefs/brief.pdf']);

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertSee('brief.pdf')
        ->click('[aria-label="Remove brief.pdf"]')
        ->assertDontSee('brief.pdf')
        ->submit()
        ->assertNoJavaScriptErrors();

    // The record lets go of the file; the file itself is still on disk, because
    // removing is a form-state edit and deleting is the prune command's job.
    eventually(fn () => expect($project->fresh()->brief_path)->toBeNull());
    expect(Storage::disk('public')->exists('project-briefs/brief.pdf'))->toBeTrue();
});

it('keeps the file input reachable by keyboard, not only by drop', function () {
    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        // The drop zone is a label around a real input. The input must be a real control in the
        // tab order: sr-only, never display:none, never tabindex=-1, because drag and drop is the
        // accelerator and this is the control.
        // Scoped to the upload field: the page has a second file input, the markdown editor's
        // attachment picker, which is deliberately sr-only and tabindex=-1 because its keyboard
        // path is the toolbar button that opens it. An unscoped querySelector finds that one
        // first.
        ->assertScript(
            "(() => { const i = document.querySelector('[data-slot=\"oriel-file-drop\"] input[type=file]'); return i !== null && i.tabIndex >= 0 && getComputedStyle(i).display !== 'none'; })()",
            true,
        )
        ->assertNoJavaScriptErrors();
});

it('passes axe with an uploaded file present, in both modes', function () {
    Storage::disk('public')->put('project-briefs/brief.pdf', 'bytes');
    $project = Project::factory()->create(['name' => 'Axe brief', 'brief_path' => 'project-briefs/brief.pdf']);

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertSee('brief.pdf')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inDarkMode())
        ->assertSee('brief.pdf')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
