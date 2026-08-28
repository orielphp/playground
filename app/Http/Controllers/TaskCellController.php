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
 * The inline-cell edit handler for a task, and the ADR-0039 R5 demo.
 *
 * It follows ProjectCellController's posture exactly (the wire is never the
 * authority: the table is rebuilt from the same declaration that rendered the
 * page and asked to validate the edit), plus the parent scoping ADR-0037
 * requires: the task is resolved through the project's own relation, so a task
 * belonging to another project 404s rather than being writable.
 *
 * What makes this the refresh effect's consumer is the staleness it creates. An
 * inline edit returns one re-serialized cell and navigates nowhere, so flipping
 * a task's Done toggle updated that toggle and left the table's "Completed"
 * summary showing the old count, because a summary is derived from the whole
 * filtered query and there is no navigation to recompute it. The response
 * therefore carries `Effect::refresh('tasks')` in its inline bag, which reloads
 * that one region: the summary recomputes, the parent form's unsaved edits are
 * untouched, and nothing else on the page is re-serialized.
 */
class TaskCellController extends Controller
{
    public function __invoke(Request $request, Project $project, Task $task): JsonResponse
    {
        // Parent scoping first (ADR-0037 R5): a child that is not this parent's
        // is not found, checked before anything reads the request body.
        $task = $project->tasks()->whereKey($task->getKey())->firstOrFail();

        $column = $request->string('column')->toString();
        // The EDITABLE variant, which is the declaration that rendered the page:
        // the read-only one has no writable column at all, so validateEdit would
        // refuse every edit (ADR-0033 D2, and exactly what it is there for).
        $table = TasksRelationManager::editableTable($project);

        try {
            // The parent-scoped record, per ADR-0061 V1's required third
            // argument: the row whose whitelist this edit is checked against is
            // the one this route resolved, never one the request named.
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

        // ADR-0071 completion, D2: the same completion call the projects handler
        // makes. This table declares no column hook today, and the call still
        // belongs here, because whether a column has one is the TABLE's business
        // rather than the handler's; adding one later must not also require
        // remembering to edit this controller.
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
