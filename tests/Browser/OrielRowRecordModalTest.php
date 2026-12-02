<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use Oriel\Oriel\Page;

/**
 * A row action's modal drawn against its row's record, on a project's tasks relation manager.
 *
 * The title's helper text reads `$record`, so the table sends the Edit modal without its fields
 * and opening it asks the page for them. That request is something the client does, so its url
 * and payload are asserted, not only the fields that come back. The CSRF-bearing POST cannot be
 * proven by either Pest layer, so it is clicked live.
 */
const ROW_RECORD_PROBE_JS = <<<'JS'
(function () {
    if (window.__rowRecordProbe) { return; }
    window.__rowRecordProbe = true;
    window.__rowRecordCalls = [];

    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this.__rowRecordCall = { method: method, url: String(url), body: null };
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        if (this.__rowRecordCall) {
            this.__rowRecordCall.body = typeof body === 'string' ? body : null;
            window.__rowRecordCalls.push(this.__rowRecordCall);
        }
        return send.apply(this, arguments);
    };
})();
JS;

/** @return array{0: Project, 1: Task, 2: Task} */
function rowRecordProject(): array
{
    $project = Project::factory()->create(['name' => 'Wire protocol v2']);
    $open = Task::factory()->create(['project_id' => $project->id, 'title' => 'Draft the brief', 'done' => false, 'due_date' => null]);
    $done = Task::factory()->create(['project_id' => $project->id, 'title' => 'Book the room', 'done' => true, 'due_date' => null]);

    return [$project, $open, $done];
}

/** @return list<array<string, mixed>> the modal round trips, decoded */
function rowRecordRoundTrips(mixed $page): array
{
    $calls = array_values((array) ($page->script('window.__rowRecordCalls') ?? []));

    return array_values(array_map(
        static fn (array $call): array => ['url' => $call['url'], 'payload' => json_decode((string) $call['body'], true)[Page::REACTIVE_KEY] ?? null],
        array_filter($calls, static fn (array $call): bool => str_contains($call['url'], Page::REACTIVE_SEGMENT)),
    ));
}

function openTaskEdit(Project $project, Task $task, string $mode = 'light'): mixed
{
    $page = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit")->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}()));
    $page->script(ROW_RECORD_PROBE_JS);

    return $page->click('[data-slot="table-body"] tr:has-text("'.$task->title.'") >> text="Edit"')
        ->assertVisible('[data-slot="dialog-content"] [placeholder="What needs doing"]');
}

it('draws a row\'s edit modal against that row\'s record, asking for it by the row\'s key', function () {
    [$project, $open, $done] = rowRecordProject();

    $page = openTaskEdit($project, $done)
        ->assertValue('[data-slot="dialog-content"] [placeholder="What needs doing"]', 'Book the room')
        ->assertSeeIn('[data-slot="dialog-content"]', 'Completed. Saving keeps it completed.')
        ->assertNoJavaScriptErrors();

    $trips = rowRecordRoundTrips($page);

    expect($trips)->not->toBeEmpty()
        ->and($trips[0]['url'])->toContain("/oriel-projects/{$project->id}/edit/".Page::REACTIVE_SEGMENT)
        ->and($trips[0]['payload'][Page::REACTIVE_ACTION_KEY])->toBe('edit-task')
        ->and($trips[0]['payload'][Page::REACTIVE_RECORD_KEY])->toBe((string) $done->id);
});

it('closes the row\'s edit modal, with no retry panel and no toast, when the row was deleted after the page drew', function () {
    [$project, $open] = rowRecordProject();

    $page = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode()));
    $page->script(ROW_RECORD_PROBE_JS);
    $page->assertSee('Draft the brief');

    // Another reader deletes the row while this page is open.
    $open->delete();

    $page->click('[data-slot="table-body"] tr:has-text("Draft the brief") >> text="Edit"');

    // The modal asked for the row's record and was told it is gone: nothing is left open to retry.
    eventually(fn () => expect(array_column((array) $page->script('window.__rowRecordCalls'), 'url'))->toContain("/oriel-projects/{$project->id}/tasks/{$open->id}"));

    awaitDialogClosed($page)->assertMissing('[data-slot="dialog-content"]')
        ->assertMissing('[data-sonner-toast]')
        ->assertNoJavaScriptErrors();

    // The positive control: the row that still exists opens its modal.
    $page->click('[data-slot="table-body"] tr:has-text("Book the room") >> text="Edit"')
        ->assertVisible('[data-slot="dialog-content"] [placeholder="What needs doing"]');
});

it('saves the edit through the row\'s own url after drawing it from the record', function () {
    [$project, , $done] = rowRecordProject();

    openTaskEdit($project, $done)
        ->fill('[data-slot="dialog-content"] [placeholder="What needs doing"]', 'Book the big room')
        ->click('[data-slot="dialog-content"] >> text="Save changes"')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSee('Book the big room')
        ->assertNoJavaScriptErrors();

    expect($done->fresh()->title)->toBe('Book the big room');
});

it('keeps the edit modal open with the typed title when its before() hook halts the save, showing the danger toast', function () {
    [$project, $open, $done] = rowRecordProject();
    $field = '[data-slot="dialog-content"] [placeholder="What needs doing"]';

    $page = openTaskEdit($project, $done)
        ->fill($field, $open->title)
        ->click('[data-slot="dialog-content"] >> text="Save changes"')
        ->assertSeeIn('[data-sonner-toast]', 'Another task of this project has that title');

    expect(collect($page->script('window.__rowRecordCalls'))->contains(fn (array $call): bool => $call['method'] === 'PUT' && str_ends_with(parse_url($call['url'], PHP_URL_PATH), "/oriel-projects/{$project->id}/tasks/{$done->id}")))->toBeTrue();

    $page->assertVisible($field)
        ->assertValue($field, $open->title)
        ->assertNoJavaScriptErrors();

    expect($done->fresh()->title)->toBe('Book the room');
});

it('passes accessibility with the record-drawn modal open, in both modes', function (string $mode) {
    [$project, , $done] = rowRecordProject();

    openTaskEdit($project, $done, $mode)
        ->assertSeeIn('[data-slot="dialog-content"]', 'Completed. Saving keeps it completed.')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

/*
 * An action in the row modal's CONTENT takes the row too. "Schedule a reminder" is a
 * confirmation there whose mountUsing() reads the row's task: one with no due date declines,
 * painted on the modal's own Due date field, and one with a due date asks, then posts to its
 * row's own url. The mount pass naming the row is something the client does, so it is read off
 * the wire.
 */
const REMINDER_DIALOG = '[role="alertdialog"]:has-text("Schedule a reminder?")';

it('declines a content action\'s confirmation for a row whose task has no due date, painting the modal\'s own field', function () {
    [$project, $open] = rowRecordProject();

    $page = openTaskEdit($project, $open)
        ->click('[data-slot="dialog-content"] button:has-text("Schedule a reminder")')
        ->assertSeeIn('[data-slot="dialog-content"]', 'Save a due date on the task before scheduling a reminder.')
        ->assertMissing(REMINDER_DIALOG)
        ->assertNoJavaScriptErrors();

    $mount = collect(rowRecordRoundTrips($page))->firstWhere('payload.'.Page::REACTIVE_MOUNTING_KEY, true);

    expect($mount['payload'])->toMatchArray([
        Page::REACTIVE_ACTION_KEY => 'remind-task',
        Page::REACTIVE_RECORD_KEY => (string) $open->id,
        Page::REACTIVE_MOUNTING_KEY => true,
    ]);
});

it('asks a content action\'s confirmation for a row with a due date, and posts to that row\'s own url', function () {
    [$project, $open] = rowRecordProject();
    $open->update(['due_date' => '2026-10-15']);

    $page = openTaskEdit($project, $open)
        ->click('[data-slot="dialog-content"] button:has-text("Schedule a reminder")')
        ->assertVisible(REMINDER_DIALOG)
        ->click(REMINDER_DIALOG.' button:has-text("Schedule")')
        ->assertMissing(REMINDER_DIALOG)
        ->assertSee('"Draft the brief" will be flagged on Oct 15, 2026.')
        ->assertNoJavaScriptErrors();

    $mount = collect(rowRecordRoundTrips($page))->firstWhere('payload.'.Page::REACTIVE_MOUNTING_KEY, true);
    $posted = collect((array) $page->script('window.__rowRecordCalls'))->pluck('url')->filter(fn (string $url): bool => str_contains($url, '/remind'));

    expect($mount['payload'][Page::REACTIVE_RECORD_KEY])->toBe((string) $open->id)
        ->and($posted->values()->all())->toHaveCount(1)
        ->and($posted->first())->toEndWith("/oriel-projects/{$project->id}/tasks/{$open->id}/remind");
});

it('passes accessibility with a content action\'s confirmation open over the row modal, in both modes', function (string $mode) {
    [$project, $open] = rowRecordProject();
    $open->update(['due_date' => '2026-10-15']);

    openTaskEdit($project, $open, $mode)
        ->click('[data-slot="dialog-content"] button:has-text("Schedule a reminder")')
        ->assertVisible(REMINDER_DIALOG)
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

/*
 * "Preview the reminder" is a content modal with no form in the same row modal's content. Its
 * mount reads the row, so it names the row on its mount pass, and `formless` tells it from a
 * withheld form, which also arrives as a record and no fields. The defect the bit settles was a
 * content modal drawn as an empty form with a submit, so the pins read what the reader sees:
 * the row's stored task and no submit.
 */
const PREVIEW_DIALOG = '[data-slot="dialog-content"]:has([data-slot="dialog-title"]:text-is("Reminder preview"))';

it('declines a formless content modal for a row whose task has no due date, painting the modal\'s own field', function () {
    [$project, $open] = rowRecordProject();

    $page = openTaskEdit($project, $open)
        ->click('[data-slot="dialog-content"] button:has-text("Preview the reminder")')
        ->assertSeeIn('[data-slot="dialog-content"]', 'Save a due date on the task before previewing its reminder.')
        ->assertMissing(PREVIEW_DIALOG)
        ->assertNoJavaScriptErrors();

    $mount = collect(rowRecordRoundTrips($page))->firstWhere('payload.'.Page::REACTIVE_MOUNTING_KEY, true);

    expect($mount['payload'])->toMatchArray([
        Page::REACTIVE_ACTION_KEY => 'preview-reminder',
        Page::REACTIVE_RECORD_KEY => (string) $open->id,
        Page::REACTIVE_MOUNTING_KEY => true,
    ]);
});

it('opens a formless content modal naming its row as content drawn against that row, with no submit', function () {
    [$project, $open] = rowRecordProject();
    $open->update(['due_date' => '2026-10-15']);

    $page = openTaskEdit($project, $open)
        ->click('[data-slot="dialog-content"] button:has-text("Preview the reminder")')
        ->assertVisible(PREVIEW_DIALOG)
        ->assertSeeIn(PREVIEW_DIALOG, '"Draft the brief" will be flagged on Oct 15, 2026.')
        ->assertNoJavaScriptErrors();

    $mount = collect(rowRecordRoundTrips($page))->firstWhere('payload.'.Page::REACTIVE_MOUNTING_KEY, true);

    $dialogs = $page->script(<<<'JS'
        [...document.querySelectorAll('[data-slot="dialog-content"]')].map((dialog) => ({
            title: dialog.querySelector('[data-slot="dialog-title"]')?.textContent.trim(),
            forms: dialog.querySelectorAll('form').length,
            submits: dialog.querySelectorAll('button[type="submit"]').length,
        }))
        JS);

    expect($mount['payload'][Page::REACTIVE_RECORD_KEY])->toBe((string) $open->id)
        ->and(collect($dialogs)->firstWhere('title', 'Reminder preview'))->toMatchArray(['forms' => 0, 'submits' => 0])
        // The positive control: the row modal behind it is a form and keeps its submit.
        ->and(collect($dialogs)->firstWhere('title', 'Edit task'))->toMatchArray(['forms' => 1, 'submits' => 1]);
});

it('lays the row modal\'s two content actions out side by side at their own width', function () {
    [$project, $open] = rowRecordProject();

    $page = openTaskEdit($project, $open);
    $boxes = $page->script(<<<'JS'
        ['Preview the reminder', 'Schedule a reminder'].map((label) => {
            const box = [...document.querySelectorAll('[data-slot="dialog-content"] button')].find((button) => button.textContent.trim() === label).getBoundingClientRect();
            return { left: box.left, right: box.right, top: box.top };
        })
        JS);

    // Adjacent on one line, the second starting within a gap of the first's end, not half a row
    // away.
    expect($boxes[1]['top'])->toBe($boxes[0]['top'])
        ->and($boxes[1]['left'] - $boxes[0]['right'])->toBeGreaterThan(0)
        ->and($boxes[1]['left'] - $boxes[0]['right'])->toBeLessThan(24);
});

it('passes accessibility with a formless content modal open over the row modal, in both modes', function (string $mode) {
    [$project, $open] = rowRecordProject();
    $open->update(['due_date' => '2026-10-15']);

    openTaskEdit($project, $open, $mode)
        ->click('[data-slot="dialog-content"] button:has-text("Preview the reminder")')
        ->assertVisible(PREVIEW_DIALOG)
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

/*
 * "About the project" holds the parent project as its own record, so what its modal draws takes
 * the project, not the task row, as v5's prepareModalAction() lends it; its closures are typed
 * to the project, so a task would fail. "Follow up" reads the task it is lent in its visible(),
 * so "Draft a follow-up" under it names the task's row on its mount pass. A table of projects
 * inside the "Compare projects" row modal names the outer task row beside its own. The
 * reminder's confirmation draws its content off its mount answer.
 */
function dialogTitled(string $title): string
{
    return '[data-slot="dialog-content"]:has([data-slot="dialog-title"]:text-is("'.$title.'"))';
}

it('hands what an opener holding the project draws the project, naming no row', function () {
    [$project, $open] = rowRecordProject();

    $page = openTaskEdit($project, $open)
        ->click('[data-slot="dialog-content"] button:has-text("About the project")')
        ->assertSeeIn(dialogTitled('About the project'), 'This task belongs to Wire protocol v2.')
        ->click(dialogTitled('About the project').' button:has-text("Count its tasks")')
        ->assertSeeIn(dialogTitled('Count its tasks'), 'Wire protocol v2 has 2 tasks.')
        ->assertNoJavaScriptErrors();

    $mount = collect(rowRecordRoundTrips($page))->firstWhere('payload.'.Page::REACTIVE_ACTION_KEY, 'count-project-tasks');

    expect($mount['payload'][Page::REACTIVE_MOUNTING_KEY] ?? null)->toBeTrue()
        ->and($mount['payload'])->not->toHaveKey(Page::REACTIVE_RECORD_KEY);
});

it('asks an opener reading the task it is lent again on the round trip under it, naming the row', function () {
    [$project, $open] = rowRecordProject();
    $open->update(['due_date' => '2026-10-15']);

    $page = openTaskEdit($project, $open)
        ->click('[data-slot="dialog-content"] button:has-text("Preview the reminder")')
        ->click(PREVIEW_DIALOG.' button:has-text("Follow up")')
        ->click(dialogTitled('Follow up').' button:has-text("Draft a follow-up")')
        ->assertSeeIn(dialogTitled('Draft a follow-up'), 'A follow-up is drafted here. Nothing is saved.')
        ->assertNoJavaScriptErrors();

    $mount = collect(rowRecordRoundTrips($page))->firstWhere('payload.'.Page::REACTIVE_ACTION_KEY, 'draft-follow-up');

    expect($mount['payload'])->toMatchArray([Page::REACTIVE_RECORD_KEY => (string) $open->id, Page::REACTIVE_MOUNTING_KEY => true]);
});

function openCompare(Project $project, Task $task, string $mode = 'light'): mixed
{
    return openTaskEdit($project, $task, $mode)
        ->click('[data-slot="dialog-content"] button:has-text("Compare projects")')
        ->assertVisible(dialogTitled('Compare with other projects'));
}

it('names the outer task row beside the inner project row from a table inside the row modal', function () {
    [$project, $open] = rowRecordProject();

    $page = openCompare($project, $open)
        ->click(dialogTitled('Compare with other projects').' tr:has-text("Wire protocol v2") button:has-text("Peek")')
        ->assertSeeIn(dialogTitled('Peek'), 'Wire protocol v2 has 2 tasks.')
        ->assertNoJavaScriptErrors();

    $mount = collect(rowRecordRoundTrips($page))->firstWhere('payload.'.Page::REACTIVE_ACTION_KEY, 'peek-project');

    expect($mount['payload'])->toMatchArray([
        Page::REACTIVE_RECORD_KEY => (string) $project->id,
        Page::REACTIVE_OUTER_RECORDS_KEY => [(string) $open->id],
        Page::REACTIVE_MOUNTING_KEY => true,
    ]);
});

// A row action of the inner table that fetches nothing, but whose live field round-trips under
// an opener reading the task, names both rows, so the page can lend the task.
it('answers a live field of a non-fetching row action in the inner table, naming the outer task row', function () {
    [$project, $open] = rowRecordProject();

    $page = openCompare($project, $open)
        ->click(dialogTitled('Compare with other projects').' tr:has-text("Wire protocol v2") button:has-text("Draft a pitch")')
        ->assertVisible(dialogTitled('Draft a pitch'))
        ->type(dialogTitled('Draft a pitch').' input >> nth=0', 'launch week');
    $page->keys(':focus', 'Tab');

    $pitch = dialogTitled('Draft a pitch').' input >> nth=1';
    $page->assertValue($pitch, 'Pitch: launch week')
        ->assertSeeIn(dialogTitled('Draft a pitch'), 'Angle')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    $trips = collect(rowRecordRoundTrips($page))->where('payload.'.Page::REACTIVE_ACTION_KEY, 'pitch-project');

    expect($trips)->not->toBeEmpty()
        ->and($trips->every(fn (array $trip): bool => ($trip['payload'][Page::REACTIVE_RECORD_KEY] ?? null) === (string) $project->id
            && ($trip['payload'][Page::REACTIVE_OUTER_RECORDS_KEY] ?? null) === [(string) $open->id]))->toBeTrue();
});

it('runs a row action of the table inside the row modal through its chain, naming the outer task row', function () {
    [$project, $open] = rowRecordProject();

    $page = openCompare($project, $open)
        ->click(dialogTitled('Compare with other projects').' tr:has-text("Wire protocol v2") button:has-text("Shortlist")')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Wire protocol v2 shortlisted')
        ->assertNoJavaScriptErrors();

    $calls = array_values(array_filter((array) $page->script('window.__rowRecordCalls'), static fn (array $call): bool => str_contains($call['url'], Page::CALL_SEGMENT.'/shortlist-project/')));

    expect($calls)->toHaveCount(1)
        ->and($calls[0]['method'])->toBe('POST')
        ->and(urldecode($calls[0]['url']))->toContain('/oriel-projects/'.$project->id.'/edit/'.Page::CALL_SEGMENT.'/shortlist-project/'.$project->id.'?region=tasks&outer=["'.$open->id.'"]');
});

it('passes accessibility with the new nested modals open, in both modes', function (string $mode) {
    [$project, $open] = rowRecordProject();
    $open->update(['due_date' => '2026-10-15']);

    openTaskEdit($project, $open, $mode)
        ->click('[data-slot="dialog-content"] button:has-text("About the project")')
        ->assertSeeIn(dialogTitled('About the project'), 'This task belongs to Wire protocol v2.')
        ->assertNoAccessibilityIssues();

    openCompare($project, $open, $mode)
        ->assertSeeIn(dialogTitled('Compare with other projects'), 'Wire protocol v2')
        ->assertNoAccessibilityIssues();

    openTaskEdit($project, $open, $mode)
        ->click('[data-slot="dialog-content"] button:has-text("Schedule a reminder")')
        ->assertSeeIn(REMINDER_DIALOG, 'is due Oct 15, 2026.')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

// Decision D5 (core ADR-0123 amendment of 2026-12-02): the manager declares its writes in table(), the
// edit page draws them and the view page, drawing the manager read only, draws none.
it('draws the tasks manager\'s writes on the project\'s edit page and none on its view page, where the rows still show', function () {
    [$project, $open] = rowRecordProject();
    // The tasks card on either page: the one listing the tasks.
    $tasks = '[data-slot="card"]:has([data-slot="table-body"]:has-text("Draft the brief"))';
    $writes = static fn (mixed $page): array => (array) $page->script(<<<'JS'
        (() => {
            const card = [...document.querySelectorAll('[data-slot="card"]')].filter((node) => node.querySelector('[data-slot="table-body"]')?.textContent.includes('Draft the brief')).at(-1);
            return {
                newTask: [...card.querySelectorAll('button')].some((button) => button.textContent.trim() === 'New task'),
                edit: card.querySelectorAll('[data-slot="table-body"] button').length > 0 && [...card.querySelectorAll('[data-slot="table-body"] button')].some((button) => button.textContent.trim() === 'Edit'),
                select: card.querySelector('[data-slot="table-select-page"]') !== null,
                rows: card.querySelectorAll('[data-slot="table-body"] tr').length,
            };
        })()
        JS);

    $edit = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit")))->assertSeeIn($tasks, $open->title);
    expect($writes($edit))->toBe(['newTask' => true, 'edit' => true, 'select' => true, 'rows' => 2]);

    $view = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}")))->assertSeeIn($tasks, $open->title);
    expect($writes($view))->toBe(['newTask' => false, 'edit' => false, 'select' => false, 'rows' => 2]);
    $view->assertNoAccessibilityIssues();
});
