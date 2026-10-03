<?php

declare(strict_types=1);

use App\Models\Label;
use App\Models\Project;

/**
 * Creating a label from the project's Labels card: the modal's name makes the label and its note
 * is written to the pivot row of the attachment. The assertion that matters is the pivot value
 * landing, which Label's `$fillable` would have dropped silently before the split, so the table
 * showing the note and the database holding it are both asserted.
 */
const LABEL_CREATE_CARD = '[data-slot="card"]:has-text("Labels")';

/** Records the body of every write the client makes, over both transports. */
const LABEL_CREATE_BODIES_JS = <<<'JS'
    window.__labelCreateBodies = [];

    if (!window.__labelCreateXhr) {
        window.__labelCreateXhr = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__labelCreateBodies.push(body);
            } else if (body instanceof FormData) {
                window.__labelCreateBodies.push(JSON.stringify(Object.fromEntries(body.entries())));
            }
            return window.__labelCreateXhr.call(this, body);
        };
    }
JS;

it('creates a label with its note from the modal, the note landing on the pivot row', function () {
    $project = Project::factory()->create(['name' => 'Label host']);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());
    $page->script(LABEL_CREATE_BODIES_JS);

    $page->click(LABEL_CREATE_CARD.' >> text="New label"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Needs review')
        ->fill('[data-slot="dialog-content"] [placeholder="Why this label applies"]', 'Flagged by QA')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSee('Needs review')
        ->assertSee('Flagged by QA')
        ->assertNoJavaScriptErrors();

    // The request the client made carries both fields flat, which is what the route splits.
    $page->assertScript('window.__labelCreateBodies.some(function (b) { return b.indexOf("Needs review") !== -1 && b.indexOf("Flagged by QA") !== -1; })', true);

    $label = Label::where('name', 'Needs review')->firstOrFail();

    expect($project->fresh()->labels()->whereKey($label->id)->first()?->pivot->note)->toBe('Flagged by QA');
});

it('refuses a duplicate label name in the modal and keeps it open, writing nothing', function () {
    $project = Project::factory()->create();
    Label::create(['name' => 'Taken']);

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->click(LABEL_CREATE_CARD.' >> text="New label"')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Taken')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertSee('The name has already been taken.')
        ->assertVisible('[data-slot="dialog-content"]');

    expect(Label::where('name', 'Taken')->count())->toBe(1)
        ->and($project->fresh()->labels()->count())->toBe(0);
});

it('scans clean after the create, in light and dark', function (string $mode) {
    $project = Project::factory()->create(['name' => 'Label host']);

    $page = visit("/oriel-projects/{$project->id}/edit");
    $page = $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    withoutMotion($page)
        ->click(LABEL_CREATE_CARD.' >> text="New label"')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Scanned')
        ->fill('[data-slot="dialog-content"] [placeholder="Why this label applies"]', 'Settled row')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSee('Settled row')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);
