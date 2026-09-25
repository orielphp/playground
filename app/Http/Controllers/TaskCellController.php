<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Resources\RelationManagers\TasksRelationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;

/**
 * The task inline-cell edit handler, with ProjectCellController's posture (the table rebuilt from
 * the rendering declaration validates the edit) plus parent scoping: the task resolves through the
 * project's relation, so another project's task 404s.
 *
 * An inline edit returns one cell and navigates nowhere, so the table's Completed summary would
 * keep the old count. The response carries `Effect::refresh('tasks')` in its inline bag, reloading
 * that one region: the summary recomputes and the parent form's unsaved edits are untouched.
 */
class TaskCellController extends Controller
{
    public function __invoke(Request $request, Project $project, Task $task): JsonResponse
    {
        // Parent scoping first: a child that is not this parent's is not found, before anything
        // reads the body.
        $task = $project->tasks()->whereKey($task->getKey())->firstOrFail();

        $column = $request->string('column')->toString();
        // The editable variant, the declaration that rendered the page: the read-only one has no
        // writable column, so validateEdit would refuse every edit.
        $table = TasksRelationManager::editableTable($project);

        try {
            // The parent-scoped record: the row whose whitelist the edit is checked against is the
            // one this route resolved, never one the request named.
            $value = $table->validateEdit($column, $request->input('value'), $task);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
                'oriel' => [
                    'notifications' => [
                        Notification::make()
                            ->title('Could not save')
                            ->body(collect($exception->errors())->flatten()->first() ?? 'That change was rejected.')
                            ->danger()
                            ->toArray(),
                    ],
                ],
            ], 422);
        }

        $task->forceFill([$column => $value])->save();

        // The same completion call the projects handler makes. This table declares no column hook
        // today, but whether a column has one is the table's business, so adding one later must
        // not require editing this controller.
        $table->completeEdit($column, $value, $task);

        return response()->json([
            'cell' => $table->findColumn($column)?->serializeCell($task->getAttribute($column), $task),
            // The region name is derived, never typed: getQueryStringIdentifier()
            // is the same value the region is declared under, so this cannot be
            // misspelled into an effect the client silently drops.
            'oriel' => [
                'effects' => [
                    Effect::refresh(TasksRelationManager::getQueryStringIdentifier())->toArray(),
                ],
            ],
        ]);
    }
}
