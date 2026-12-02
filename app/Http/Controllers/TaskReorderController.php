<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\ProjectResource;
use App\Resources\RelationManagers\TasksRelationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Effects\Effect;

/**
 * The app-owned reorder handler for a project's tasks, with TaskCellController's posture: the
 * table is rebuilt from the declaration that rendered the page, so a claim is checked against the
 * reader's view.
 *
 * `respondToReorder()` resolves the filtered set from the request's query parameters, so the
 * client posts to a URL carrying the live filter, search and page state: a reorder under an
 * active filter is legal, and a claim naming a row the filter excludes is a 422. The region
 * refresh rides the answer for the cell edit's reason: a reorder navigates nowhere, so the
 * summary would keep its old value.
 */
class TaskReorderController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        ProjectResource::authorizeMutation('update', $project);
        TasksRelationManager::authorizeMutation($project, 'reorder');

        return TasksRelationManager::getTable($project)->respondToReorder(
            $request,
            with: [Effect::refresh(TasksRelationManager::getQueryStringIdentifier())],
        );
    }
}
