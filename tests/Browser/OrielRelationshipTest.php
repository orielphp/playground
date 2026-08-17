<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

// ADR-0067, layer 4, rule 9. The server renders a relationship repeater and a
// plain one identically, so the DOM cannot tell them apart and only the
// SUBMITTED BODY can: the assertion surface here is the raw request, recorded by
// the same idempotent XHR probe the other repeater suites use.
//
// The constant carries a REL_ prefix because a Pest browser test's file-scope
// constants share one global namespace across the whole suite, and a generic
// name collides silently — the first definition wins, so the test installs
// another file's probe and reads a window variable nothing wrote (ADR-0066).

const REL_RECORD_BODIES_JS = <<<'JS'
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

/** The first recorded body carrying the given form key, raw and decoded. */
function relSubmittedBody(mixed $page, string $key): array
{
    $raw = collect($page->script('window.__orielBodies'))
        ->first(fn (mixed $body): bool => is_string($body) && json_validate($body)
            && is_array(json_decode($body, true))
            && array_key_exists($key, json_decode($body, true)));

    expect($raw)->toBeString();

    return ['raw' => $raw, 'decoded' => json_decode($raw, true)];
}

/**
 * The demo's parent, named as the page resolves it, plus a second project whose
 * task is the cross-parent control.
 *
 * @return array{0: Project, 1: Project, 2: Task, 3: Task, 4: Task}
 */
function relBrowserSeed(): array
{
    $ours = Project::factory()->create(['name' => 'Renderer audit']);
    $theirs = Project::factory()->create(['name' => 'Somebody else']);

    $a = Task::factory()->create(['project_id' => $ours->id, 'title' => 'Alpha', 'position' => 10]);
    $b = Task::factory()->create(['project_id' => $ours->id, 'title' => 'Beta', 'position' => 20]);
    $foreign = Task::factory()->create(['project_id' => $theirs->id, 'title' => 'Not ours', 'position' => 10]);

    return [$ours, $theirs, $a, $b, $foreign];
}

it('submits each existing row with its own record key, and a new row with none', function () {
    [$ours, , $a, $b] = relBrowserSeed();

    $page = withoutMotion(visit('/oriel-relationship')->inLightMode());

    $page->script(REL_RECORD_BODIES_JS);

    $page->click('[data-slot="oriel-repeater-add"]')
        ->type('[data-oriel-repeater="tasks"] [data-slot="oriel-repeater-item"]:nth-of-type(3) input', 'Added in the browser')
        ->click('form >> text="Save tasks"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    $body = relSubmittedBody($page, 'tasks');

    // THE IDENTITY AT THE RAW BODY: the two seeded rows claim their own tasks,
    // the added row claims nothing, and absence is what marks it a create.
    expect($body['decoded']['tasks'][0]['__key'])->toBe($a->id)
        ->and($body['decoded']['tasks'][1]['__key'])->toBe($b->id)
        ->and($body['decoded']['tasks'][2])->not->toHaveKey('__key');

    // And the join agrees: two updated in place, one created.
    expect($ours->tasks()->orderBy('position')->pluck('title')->all())
        ->toBe(['Alpha', 'Beta', 'Added in the browser'])
        ->and(Task::find($a->id)?->title)->toBe('Alpha');
});

it('submits nothing extra from a repeater that is not relationship-backed', function () {
    // THE POSITIVE CONTROL for the suppression above, on a different page: a
    // plain repeater's body must be exactly what it always was, so "no key" on
    // the added row means absent rather than the feature being inert.
    $project = Project::factory()->create([
        'name' => 'Plain repeater',
        'checklist' => ['items' => [['label' => 'Solo', 'state' => 'Todo']]],
    ]);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->script(REL_RECORD_BODIES_JS);

    $page->click('form >> text="Save changes"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    $body = relSubmittedBody($page, 'checklist_items');

    expect($body['raw'])->not->toContain('__key')
        ->and($body['decoded']['checklist_items'][0])->not->toHaveKey('__key');
});

it('removes a row and deletes exactly that task, leaving the other project alone', function () {
    [$ours, $theirs, $a, $b, $foreign] = relBrowserSeed();

    $page = withoutMotion(visit('/oriel-relationship')->inLightMode());

    $page->script(REL_RECORD_BODIES_JS);

    $page->click('[aria-label="Remove item 1"]')
        ->click('form >> text="Save tasks"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    $body = relSubmittedBody($page, 'tasks');

    expect($body['decoded']['tasks'])->toHaveCount(1)
        ->and($body['decoded']['tasks'][0]['__key'])->toBe($b->id);

    // Read back through the relation: the removed one is gone, the kept one
    // survives IN PLACE, and the other parent's row never moved.
    expect(Task::find($a->id))->toBeNull()
        ->and(Task::find($b->id)?->title)->toBe('Beta')
        ->and($theirs->tasks()->count())->toBe(1)
        ->and($foreign->fresh()->position)->toBe(10);
});

it('has no accessibility issues in either mode', function () {
    relBrowserSeed();

    withoutMotion(visit('/oriel-relationship')->inLightMode())->assertNoAccessibilityIssues();
    withoutMotion(visit('/oriel-relationship')->inDarkMode())->assertNoAccessibilityIssues();
});
