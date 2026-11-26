<?php

declare(strict_types=1);

use App\Models\Project;

// An untouched compound field inside a server-expanded item must submit its own empty shape ({}
// for a map, [] for a tags list), as its top-level twin does, not "". The assertion surface is the
// request body at depth, recorded by the same idempotent XHR probe OrielRepeaterTest uses, never
// the DOM the server would render identically either way.
//
// The raw-string assertions are the point: after json_decode(assoc) an empty {} and an empty []
// are both PHP [], so only the raw body can tell the map shape from the list shape from a broken
// "".

const DEPTH_RECORD_BODIES_JS = <<<'JS'
    window.__orielBodies = [];

    if (!window.__orielSendProbe) {
        window.__orielSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielBodies.push(body);
            }
            return window.__orielSendProbe.call(this, body);
        };
    }
JS;

/** The first recorded body that carries the given form key, raw and decoded. */
function depthSubmittedBody(mixed $page, string $key): array
{
    $raw = collect($page->script('window.__orielBodies'))
        ->first(fn (mixed $body): bool => is_string($body) && json_validate($body)
            && is_array(json_decode($body, true))
            && array_key_exists($key, json_decode($body, true)));

    expect($raw)->toBeString();

    return ['raw' => $raw, 'decoded' => json_decode($raw, true)];
}

it('submits an untouched KeyValue at depth as {}, and a stored map rides intact', function () {
    $project = Project::factory()->create([
        'name' => 'Depth demo',
        'checklist' => [
            'items' => [
                // No meta key at all: the expanded KeyValue arrives with no default prop, the
                // shape that could seed "".
                ['label' => 'Solo', 'state' => 'Todo'],
                // The positive control: a stored map must ride through
                // unchanged, so "always {}" cannot pass as the fix.
                ['label' => 'Carried', 'state' => 'Done', 'meta' => ['owner' => 'Ana']],
            ],
        ],
    ]);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // The scan sits before the XHR probe so the recording below stays the submit's own, and it
    // targets the state this test alone builds: an expanded KeyValue with no default prop beside
    // one carrying a stored map.
    $page->assertNoAccessibilityIssues();

    $page->script(DEPTH_RECORD_BODIES_JS);

    $page->click('form >> text="Save changes"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    $body = depthSubmittedBody($page, 'checklist_items');

    // The map SHAPE at depth: braces, not brackets, not a string. This is the
    // literal byte-level contract the top-level KeyValue already meets.
    expect($body['raw'])->toContain('"meta":{}')
        ->and($body['raw'])->not->toContain('"meta":""')
        ->and($body['raw'])->not->toContain('"meta":[]');

    expect($body['decoded']['checklist_items'][1]['meta'])->toBe(['owner' => 'Ana']);

    expect($project->fresh()->checklist_items)->toBe([
        ['label' => 'Solo', 'state' => 'Todo', 'meta' => []],
        ['label' => 'Carried', 'state' => 'Done', 'meta' => ['owner' => 'Ana']],
    ]);
});
