<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The inline-cell edit handler, app-owned because who may write and what the value must satisfy
 * are the application's to decide.
 *
 * The wire is never the authority. The client sends a column name and a value; this rebuilds the
 * resource's table from the declaration that rendered the page, and `respondToEdit()` validates
 * the edit against it (an undeclared column, a non-editable column and a SelectColumn value
 * outside the declared options are refused before the column's rules run, with the record
 * passed so a per-row options declaration is re-run against this project), writes it, fires the
 * column's afterStateUpdated() and answers: the settled cell on success, the Laravel error bag
 * and a toast on a refusal.
 */
class ProjectCellController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        ProjectResource::authorizeMutation('update', $project);

        return ProjectResource::getTable()->respondToEdit($request, $project);
    }
}
