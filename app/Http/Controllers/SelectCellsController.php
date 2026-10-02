<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Pages\OrielSelectCellsPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The select-cells demo's two app-owned routes. The edit is ProjectCellController's shape against
 * this page's declaration; the owner options route answers from the relationship column, with no
 * record, because the related set does not depend on the row.
 */
class SelectCellsController extends Controller
{
    public function update(Request $request, Project $project): JsonResponse
    {
        $column = $request->string('column')->toString();
        $table = OrielSelectCellsPage::table();

        try {
            $value = $table->validateEdit($column, $request->input('value'), $project);
        } catch (ValidationException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => $exception->errors()], 422);
        }

        $project->forceFill([$column => $value])->save();
        $table->completeEdit($column, $value, $project);

        // Re-read, so the cell carries the stored type and the relation the new key names.
        $written = $project->fresh(['owner', 'reviewer']) ?? $project;

        return response()->json([
            'cell' => $table->findColumn($column)?->serializeCell($written->getAttribute($column), $written),
        ]);
    }

    public function ownerOptions(Request $request): JsonResponse
    {
        $search = $request->query('search');

        return response()->json(OrielSelectCellsPage::table()->editOptions('owner_id', null, is_string($search) ? trim($search) : ''));
    }
}
