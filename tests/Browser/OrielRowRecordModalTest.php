<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use Oriel\Oriel\Page;

/**
 * A row action's modal drawn against its row's record, on a project's tasks relation manager.
 *
 * The title's helper text reads `$record`, so the table sends the Edit modal without its fields and
 * opening it asks the page for them. That request is something the client does, so its url and
 * payload are asserted, not only the fields that come back. The round trip is a CSRF-bearing POST,
 * which neither Pest layer can see, so it is also clicked live against the .test site.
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
    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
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

it('draws another row\'s record for another row, and nothing of the first', function () {
    [$project, $open] = rowRecordProject();

    $page = openTaskEdit($project, $open)
        ->assertValue('[data-slot="dialog-content"] [placeholder="What needs doing"]', 'Draft the brief')
        ->assertDontSeeIn('[data-slot="dialog-content"]', 'Completed. Saving keeps it completed.');

    expect(rowRecordRoundTrips($page)[0]['payload'][Page::REACTIVE_RECORD_KEY])->toBe((string) $open->id);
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

it('passes accessibility with the record-drawn modal open, in both modes', function (string $mode) {
    [$project, , $done] = rowRecordProject();

    openTaskEdit($project, $done, $mode)
        ->assertSeeIn('[data-slot="dialog-content"]', 'Completed. Saving keeps it completed.')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);
