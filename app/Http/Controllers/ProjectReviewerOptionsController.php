<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The ADR-0061 V1 per-row options endpoint: the whole server side of a lazy
 * editable select, and deliberately one line of work.
 *
 * WHY IT IS ONE LINE, which is the design rather than a coincidence. The column
 * declares the source; this route resolves the record (route model binding, the
 * same gate the cell edit uses) and asks the table for that row's options. Both
 * the list a reader is offered and the list `validateEdit()` will accept come out
 * of that one closure, so there is no second declaration to keep in step and no
 * way for the offered set to drift wider than the accepted one.
 *
 * A read-only GET, so it is CSRF-exempt by verb (`isReading()`) and adds no
 * mutating surface. What it does add is a route the application authorizes: v5's
 * equivalent is a Livewire RPC that bypasses Model Policies by its own
 * admission, where anything reachable here (a Gate, a Policy, middleware) is the
 * app's to apply.
 */
class ProjectReviewerOptionsController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $search = $request->query('search');

        return response()->json(ProjectResource::getTable()->editOptions(
            'reviewer_id',
            $project,
            is_string($search) ? trim($search) : '',
        ));
    }
}
