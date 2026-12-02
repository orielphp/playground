<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Resources\ProjectResource;
use App\Resources\RelationManagers\TasksRelationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Effects\Effect;

/**
 * The task inline-cell edit handler, with ProjectCellController's posture (the table rebuilt from
 * the rendering declaration validates the edit) plus parent scoping: the task resolves through the
 * project's relation, so another project's task 404s.
 *
 * An inline edit returns one cell and navigates nowhere, so the table's Completed summary would
 * keep the old count. The answer carries `Effect::refresh('tasks')`, reloading that one region:
 * the summary recomputes and the parent form's unsaved edits are untouched. The region name is
 * derived from the manager, so it cannot be misspelled into an effect the client drops.
 */
class TaskCellController extends Controller
{
    public function __invoke(Request $request, Project $project, Task $task): JsonResponse
    {
        // Parent scoping first: a child that is not this parent's is not found, before anything
        // reads the body.
        $task = $project->tasks()->whereKey($task->getKey())->firstOrFail();

        // The owner first, then the task, as a manager's own writes ask (ADR-0155).
        ProjectResource::authorizeMutation('update', $project);
        TasksRelationManager::authorizeMutation($project, 'update', $task);

        // The editable variant, the declaration that rendered the page: the read-only one has no
        // writable column, so validateEdit would refuse every edit.
        return TasksRelationManager::getTable($project)->respondToEdit(
            $request,
            $task,
            with: [Effect::refresh(TasksRelationManager::getQueryStringIdentifier())],
        );
    }
}
