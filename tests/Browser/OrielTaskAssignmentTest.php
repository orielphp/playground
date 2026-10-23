<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;

/*
 * The polymorphic picker with a server-searched type. What the client does here is send the url
 * the server wrote, so every behaviour is asserted on the REQUESTS the page made (rule 9): the
 * Person search carries the chosen type as `type`, and the embedded Team type makes none.
 */

/**
 * The options requests for the record selector, decoded, off the performance timeline.
 */
function assignmentRequests(): string
{
    return <<<'JS'
    JSON.stringify(window.performance.getEntriesByType('resource').filter(function (e) {
        return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
            && decodeURIComponent(e.name).indexOf('/options/assignable_id') !== -1;
    }).map(function (e) { var u = new URL(e.name); return decodeURIComponent(u.search); }))
    JS;
}

/**
 * Counts the type toggle's reactive round trips once their response has been applied: the count
 * moves a task after the request ends, past the microtasks that rebuild the key select. Typing
 * before that races the rebuild, which drops a search already on screen.
 */
const ASSIGNMENT_REACTIVE_PROBE = <<<'JS'
    window.__assignmentReactive = 0;
    if (!window.__assignmentReactiveProbe) {
        window.__assignmentReactiveProbe = true;
        const open = XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open = function (method, url) {
            if (String(url).includes('/_oriel/reactive')) {
                this.addEventListener('loadend', () => setTimeout(() => { window.__assignmentReactive++; }));
            }
            return open.apply(this, arguments);
        };
    }
JS;

function seedAssignment(): Task
{
    User::factory()->count(55)->create();
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.test']);
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.test']);
    $zed = User::factory()->create(['name' => 'Zzed Stored']);
    Team::factory()->create(['name' => 'Platform']);

    return Task::factory()->create([
        'project_id' => Project::factory()->create()->id,
        'assignable_type' => User::class,
        'assignable_id' => $zed->id,
    ]);
}

it('labels the stored person, searches people with the type on the request, and embeds teams', function () {
    $task = seedAssignment();
    $person = '?type='.User::class;

    $page = withoutMotion(visit("/oriel-tasks/{$task->id}/edit")->inLightMode());
    $page->script(ASSIGNMENT_REACTIVE_PROBE);

    // The stored key sits past any first page, so its label rode the wire, and nothing was fetched.
    $page->assertValue('[data-oriel-select="assignable_id"] input', 'Zzed Stored')
        ->assertScript(assignmentRequests(), '[]');

    $page->fill('[data-oriel-select="assignable_id"] input', 'ada')
        ->assertVisible('[data-oriel-select-option]:has-text("Ada Lovelace")')
        ->assertDontSee('Grace Hopper')
        ->assertScript(assignmentRequests(), json_encode(["{$person}&search=ada"]));

    // Team embeds its records: choosing it clears the key, and searching it makes no request. The
    // Person search above is the control that this same select does fetch. The wait is bounded on
    // purpose: no request inside the 1000ms search debounce IS the behaviour, and the toggle below
    // would rebuild the select and clear a pending timer, so no later request can stand in for it.
    $page->click('[data-slot="toggle-buttons"] label:has-text("Team")')
        ->assertScript('window.__assignmentReactive', 1)
        ->assertValue('[data-oriel-select="assignable_id"] input', '')
        ->fill('[data-oriel-select="assignable_id"] input', 'pla')
        ->assertVisible('[data-oriel-select-option]:has-text("Platform")')
        ->wait(1.5);
    $page->assertScript(assignmentRequests(), json_encode(["{$person}&search=ada"]));

    // Back to Person: the server writes the discriminator into the url again.
    $page->click('[data-slot="toggle-buttons"] label:has-text("Person")')
        ->assertScript('window.__assignmentReactive', 2)
        ->fill('[data-oriel-select="assignable_id"] input', 'grace')
        ->assertVisible('[data-oriel-select-option]:has-text("Grace Hopper")')
        ->assertScript(assignmentRequests(), json_encode(["{$person}&search=ada", "{$person}&search=grace"]))
        ->click('[data-oriel-select-option]:has-text("Grace Hopper")')
        ->submit()
        ->assertSee('Saved')
        ->assertNoJavaScriptErrors();

    expect($task->refresh()->assignable_id)->toBe(User::query()->where('name', 'Grace Hopper')->value('id'))
        ->and($task->assignable_type)->toBe(User::class);
});

it('scans the picker in both modes, at rest and with server results open', function () {
    $task = seedAssignment();

    foreach (['light', 'dark'] as $mode) {
        $visit = visit("/oriel-tasks/{$task->id}/edit");
        $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

        $page->assertNoAccessibilityIssues()
            ->fill('[data-oriel-select="assignable_id"] input', 'ada')
            ->assertVisible('[data-oriel-select-option]:has-text("Ada Lovelace")')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
