<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The per-row options endpoint for a lazy editable select, one line by design. The column declares
 * the source; this route resolves the record (the same gate the cell edit uses) and asks the table
 * for that row's options. The offered list and the list `validateEdit()` accepts come from the one
 * closure, so they cannot drift.
 *
 * A read-only GET, CSRF-exempt by verb, and a route the application authorizes, where v5's
 * equivalent is a Livewire RPC that bypasses Model Policies.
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
