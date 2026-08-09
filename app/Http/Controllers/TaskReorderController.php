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
 * The app-owned reorder handler for a project's tasks (ADR-0055 D4), and the
 * demo that shows what "Oriel routes nothing" costs an application: eleven lines
 * of controller, two of which are the boundary.
 *
 * IT FOLLOWS TaskCellController EXACTLY, because it is the same posture one
 * feature later. The table is rebuilt from the SAME declaration that rendered the
 * page, so the scope a claim is checked against is literally the view the reader
 * was looking at, and the wire is never the authority on anything. The parent
 * scoping runs first, before a single byte of the body is read: a task belonging
 * to another project is not found rather than reorderable.
 *
 * WHY THE QUERY STRING MATTERS HERE. `validateReorder()` resolves the filtered
 * set out of the request's own query parameters, so the client posts to a URL
 * carrying the table's live filter, search and page state. That is what makes a
 * reorder made under an active filter legal, and a claim naming a row the filter
 * excludes a 422.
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
            // The region refresh, for the same reason the cell edit sends one
            // (ADR-0039 R5): a reorder navigates nowhere, so the summary row and
            // anything else derived from the whole filtered query would keep
            // showing what it showed before. The region name is DERIVED from the
            // manager rather than typed, so it cannot be misspelled into an
            // effect the client silently drops.
            'oriel' => [
                'effects' => [
                    Effect::refresh(TasksRelationManager::getQueryStringIdentifier())->toArray(),
                ],
            ],
        ]);
    }
}
