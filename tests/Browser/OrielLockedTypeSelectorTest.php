<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;

/*
 * The polymorphic picker whose type half is a plain searchable select, disabled on edit. The
 * reader cannot change the kind, so the record selector's search takes its type from the
 * record's stored one: the request still carries `type`, and the path carries the record. What
 * the client does is send the url the server wrote, so each behaviour is asserted on the
 * REQUESTS the page made.
 */

const LOCKED_TYPE = '[data-oriel-select="assignable_type"] input';
const LOCKED_KEY = '[data-oriel-select="assignable_id"] input';

/** The record selector's options requests, path and decoded query, off the performance timeline. */
function lockedRequests(): string
{
    return <<<'JS'
    JSON.stringify(window.performance.getEntriesByType('resource').filter(function (e) {
        return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
            && decodeURIComponent(e.name).indexOf('/options/assignable_id') !== -1;
    }).map(function (e) { var u = new URL(e.name); return u.pathname + decodeURIComponent(u.search); }))
    JS;
}

function lockedInputDisabled(string $selector): string
{
    return "document.querySelector('{$selector}').disabled";
}

function seedLockedPersonTask(): Task
{
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.test']);
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.test']);
    $stored = User::factory()->create(['name' => 'Zzed Stored']);
    Team::factory()->create(['name' => 'Platform']);

    return Task::factory()->create([
        'project_id' => Project::factory()->create()->id,
        'assignable_type' => User::class,
        'assignable_id' => $stored->id,
    ]);
}

it('locks the type of a stored person, keeps the record selector live and searches with the stored type', function () {
    $task = seedLockedPersonTask();

    $page = withoutMotion(visit("/oriel-tasks-locked/{$task->id}/edit")->inLightMode());

    $page->assertValue(LOCKED_TYPE, 'Person')
        ->assertScript(lockedInputDisabled(LOCKED_TYPE), true)
        ->assertScript(lockedInputDisabled(LOCKED_KEY), false)
        ->assertValue(LOCKED_KEY, 'Zzed Stored')
        ->assertScript(lockedRequests(), '[]');

    $page->fill(LOCKED_KEY, 'ada')
        ->assertVisible('[data-oriel-select-option]:has-text("Ada Lovelace")')
        ->assertDontSee('Grace Hopper')
        ->assertScript(lockedRequests(), json_encode(["/oriel-tasks-locked/options/assignable_id/{$task->id}?type=".User::class.'&search=ada'], JSON_UNESCAPED_SLASHES));

    $ada = User::query()->where('name', 'Ada Lovelace')->value('id');

    $page->click('[data-oriel-select-option]:has-text("Ada Lovelace")')
        ->submit()
        ->assertSee('Saved')
        ->assertNoJavaScriptErrors();

    expect($task->refresh()->assignable_id)->toBe($ada)->and($task->assignable_type)->toBe(User::class);
});

it('keeps a stored team on an embedded record selector, with no options request', function () {
    $platform = Team::factory()->create(['name' => 'Platform']);
    Team::factory()->create(['name' => 'Design']);
    $task = Task::factory()->create([
        'project_id' => Project::factory()->create()->id,
        'assignable_type' => Team::class,
        'assignable_id' => $platform->id,
    ]);

    $page = withoutMotion(visit("/oriel-tasks-locked/{$task->id}/edit")->inLightMode());

    // The wait below is bounded on purpose: no options request inside the 1000ms search debounce
    // IS the behaviour, and the pick that follows closes the search, so no later request can
    // stand in for the window.
    $page->assertValue(LOCKED_TYPE, 'Team')
        ->assertScript(lockedInputDisabled(LOCKED_TYPE), true)
        ->assertScript(lockedInputDisabled(LOCKED_KEY), false)
        ->assertValue(LOCKED_KEY, 'Platform')
        ->fill(LOCKED_KEY, 'des')
        ->assertVisible('[data-oriel-select-option]:has-text("Design")')
        ->wait(1.5);

    $page->assertScript(lockedRequests(), '[]')
        ->click('[data-oriel-select-option]:has-text("Design")')
        ->submit()
        ->assertSee('Saved')
        ->assertNoJavaScriptErrors();

    $design = Team::query()->where('name', 'Design')->value('id');

    expect($task->refresh()->assignable_id)->toBe($design)->and($task->assignable_type)->toBe(Team::class);
});

// The control: the same picker on the create page has no record, so its type is open and its search
// carries the chosen type and no record segment.
it('leaves the type open on the create page, where the search has no record', function () {
    seedLockedPersonTask();

    $page = withoutMotion(visit('/oriel-tasks-locked/create')->inLightMode());

    // The pick is not idempotent: each click attempt has a one-second budget, and one that spends
    // it waiting for the list and runs out after the pick retries against a closed list. The
    // assertion is the retried wait, so the click starts on an option already drawn.
    $page->assertScript(lockedInputDisabled(LOCKED_TYPE), false)
        ->click(LOCKED_TYPE)
        ->assertVisible('[data-oriel-select-option]:has-text("Person")')
        ->click('[data-oriel-select-option]:has-text("Person")')
        ->fill(LOCKED_KEY, 'grace')
        ->assertVisible('[data-oriel-select-option]:has-text("Grace Hopper")')
        ->assertScript(lockedRequests(), json_encode(['/oriel-tasks-locked/options/assignable_id?type='.User::class.'&search=grace'], JSON_UNESCAPED_SLASHES))
        ->assertNoJavaScriptErrors();
});

it('scans the locked picker in both modes, at rest and with server results open', function () {
    $task = seedLockedPersonTask();

    foreach (['light', 'dark'] as $mode) {
        $visit = visit("/oriel-tasks-locked/{$task->id}/edit");
        $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

        $page->assertNoAccessibilityIssues()
            ->fill(LOCKED_KEY, 'ada')
            ->assertVisible('[data-oriel-select-option]:has-text("Ada Lovelace")')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }

    foreach (['light', 'dark'] as $mode) {
        $visit = visit('/oriel-tasks-locked/create');
        $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    }
});
