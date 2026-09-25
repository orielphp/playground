<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\RelationManagers\TasksRelationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;

/**
 * The app-owned reorder handler for a project's tasks, with TaskCellController's posture: the
 * table is rebuilt from the declaration that rendered the page, so a claim is checked against the
 * reader's view, and parent scoping runs before the body is read.
 *
 * `validateReorder()` resolves the filtered set from the request's query parameters, so the client
 * posts to a URL carrying the live filter, search and page state: a reorder under an active filter
 * is legal, and a claim naming a row the filter excludes is a 422.
 */
class TaskReorderController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $table = TasksRelationManager::editableTable($project);

        try {
            $keys = $table->validateReorder($request);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
                'oriel' => [
                    'notifications' => [
                        Notification::make()
                            ->title('Could not save the new order')
                            ->body(collect($exception->errors())->flatten()->first() ?? 'That order was rejected.')
                            ->danger()
                            ->toArray(),
                    ],
                ],
            ], 422);
        }

        $table->applyReorder($keys);

        return response()->json([
            // The region refresh, for the cell edit's reason: a reorder navigates nowhere, so the
            // summary would keep its old value. The region name is derived from the manager, so it
            // cannot be misspelled into an effect the client drops.
            'oriel' => [
                'effects' => [
                    Effect::refresh(TasksRelationManager::getQueryStringIdentifier())->toArray(),
                ],
            ],
        ]);
    }
}
