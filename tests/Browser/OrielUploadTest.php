<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

// ADR-0042 in a real browser against a real endpoint and real storage.
//
// WHAT THIS LAYER CANNOT DO, verified rather than assumed. The Pest browser
// plugin exposes Playwright's setInputFiles as attach(), and it exists — but
// this harness drives a NON-LOCAL Playwright client, which refuses a local path
// outright: "localPaths are not allowed when the client is not local". So
// choosing a real file cannot be driven here at all, and the two tests that
// would are skipped rather than rewritten into something weaker that passes.
//
// What still holds the feature up: the endpoint, the pre-storage refusals, the
// persistence and the claim are Feature-tested against a real request
// (ProjectUploadTest); the request the CLIENT makes, its progress, its cancel
// and its failure classification are renderer unit tests over a stubbed
// XMLHttpRequest, so Inertia's own client runs; and the stored-value render,
// the remove path, keyboard reach and axe are driven here, below.
//
// CSRF is the separate rule 6 gap: both Pest layers sit inside
// PreventRequestForgery's testing exemption, so the upload endpoint's token
// handling is verified live and the gap is recorded with the feature.

const BRIEF = __DIR__.'/fixtures/brief.pdf';

const UPLOAD_INPUT = '[data-slot="oriel-file-drop"] >> nth=0 >> input[type=file]';

beforeEach(function (): void {
    Storage::fake('public');
});

it('uploads a chosen file, shows it, and persists it on submit', function () {
    // See the header: setInputFiles is refused by a non-local Playwright client.
    // Held instead by ProjectUploadTest (endpoint plus persistence) and by the
    // renderer's own request assertions, and driven by hand in the live pass.
    User::factory()->create(['name' => 'Owner']);

    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->assertSee('Brief')
        ->fill('[placeholder="Project name"]', 'Uploaded project')
        ->attach(UPLOAD_INPUT, BRIEF)
        // The row appears with the file's own name, which only happens once the
        // endpoint has answered with a descriptor.
        ->assertSee('brief.pdf')
        ->submit()
        ->assertPathEndsWith('/edit')
        ->assertNoJavaScriptErrors();

    $project = Project::where('name', 'Uploaded project')->firstOrFail();

    expect($project->brief_path)->toStartWith('project-briefs/')
        ->and(Storage::disk('public')->exists($project->brief_path))->toBeTrue();
})->skip('setInputFiles is refused by this harness: the Playwright client is not local.');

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

    // Rule 9: the DOM would look the same whether the filename came off the wire
    // or off a fetch, so the assertion is that NO request was made for it. The
    // upload endpoint is the only thing this page would call.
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
    expect($project->fresh()->brief_path)->toBeNull()
        ->and(Storage::disk('public')->exists('project-briefs/brief.pdf'))->toBeTrue();
});

it('keeps the file input reachable by keyboard, not only by drop', function () {
    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        // The drop zone is a label around a real input. The input must be a real
        // control in the tab order: sr-only, never display:none, never
        // tabindex=-1, because drag and drop is the accelerator and this is the
        // control.
        // SCOPED TO THE UPLOAD FIELD, which the bare `input[type=file]` selector
        // was not. ADR-0056 put a second file input on this page — the markdown
        // editor's attachment picker, which is deliberately sr-only and
        // tabindex=-1 because its keyboard path is the toolbar button that opens
        // it, not the input itself. An unscoped querySelector found that one
        // first and read this assertion against the wrong control. What is
        // asserted is unchanged; only which input it means is now stated.
        ->assertScript(
            "(() => { const i = document.querySelector('[data-slot=\"oriel-file-drop\"] input[type=file]'); return i !== null && i.tabIndex >= 0 && getComputedStyle(i).display !== 'none'; })()",
            true,
        )
        ->assertNoJavaScriptErrors();
});

it('uploads into the multiple() field too, which is a second drop zone on the same form', function () {
    // Same harness limitation as above.
    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->attach('[data-slot="oriel-file-drop"] >> nth=1 >> input[type=file]', BRIEF)
        ->assertSee('brief.pdf')
        ->assertNoJavaScriptErrors();
})->skip('setInputFiles is refused by this harness: the Playwright client is not local.');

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
