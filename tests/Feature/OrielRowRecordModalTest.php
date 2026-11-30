<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\Task;
use Oriel\Oriel\Page;

// The mount answers a task row's edit modal and its content actions draw for that row, as the
// page sends them (the browser file asserts the request the client makes).

/** @return array{0: Project, 1: Task, 2: Task} */
function rowRecordFeatureProject(): array
{
    $project = Project::factory()->create(['name' => 'Wire protocol v2']);
    $open = Task::factory()->create(['project_id' => $project->id, 'title' => 'Draft the brief', 'done' => false, 'due_date' => '2026-10-15']);
    $done = Task::factory()->create(['project_id' => $project->id, 'title' => 'Book the room', 'done' => true, 'due_date' => '2026-10-15']);

    return [$project, $open, $done];
}

/** The scoped answer to one mount pass, encoded, so drawn text and action keys are both findable. */
function rowRecordMount(Project $project, string $action, Task $task): string
{
    $answer = test()->post("/oriel-projects/{$project->id}/edit/".Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => $action, Page::REACTIVE_REGION_KEY => 'tasks', Page::REACTIVE_RECORD_KEY => (string) $task->getKey()],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($answer)->toBeArray();

    return json_encode($answer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

it('draws the edit modal against the row it names: the finished task\'s helper text and no comparison, the open task the reverse', function () {
    [$project, $open, $done] = rowRecordFeatureProject();

    $finished = rowRecordMount($project, 'edit-task', $done);
    $unfinished = rowRecordMount($project, 'edit-task', $open);

    expect($finished)->toContain('Completed. Saving keeps it completed.')
        ->not->toContain('"compare-projects"')
        ->and($unfinished)->not->toContain('Completed. Saving keeps it completed.')
        ->toContain('"compare-projects"');
});

it('draws the reminder preview for a finished task without the follow-up its row hides', function () {
    [$project, $open, $done] = rowRecordFeatureProject();

    expect(rowRecordMount($project, 'preview-reminder', $done))->toContain('\\"Book the room\\" will be flagged on Oct 15, 2026.')
        ->not->toContain('"follow-up"')
        // Positive control: the same answer for an open task carries the opener.
        ->and(rowRecordMount($project, 'preview-reminder', $open))->toContain('"follow-up"');
});

it('draws the withheld reminder confirmation\'s content against its row', function () {
    [$project, $open] = rowRecordFeatureProject();

    expect(rowRecordMount($project, 'remind-task', $open))->toContain('\\"Draft the brief\\" is due Oct 15, 2026.');
});

it('runs a closure of the table inside the row modal on the page\'s call route, for the task row its chain names', function () {
    [$project, $open, $done] = rowRecordFeatureProject();
    $call = fn (Task $task): string => "/oriel-projects/{$project->id}/edit/".Page::CALL_SEGMENT."/shortlist-project/{$project->id}?region=tasks&outer=".rawurlencode(json_encode([(string) $task->id]));

    expect(rowRecordMount($project, 'edit-task', $open))->toContain('/oriel-projects/'.$project->id.'/edit/'.Page::CALL_SEGMENT.'/shortlist-project/{key}?region=tasks&outer={outer}');

    $this->post($call($open))->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => count($n) === 1 && $n[0]['title'] === 'Wire protocol v2 shortlisted');

    // The comparison is hidden for a finished task, so its table's action answers nothing for that row.
    $this->post($call($done))->assertNotFound();
});
