<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Pages\OrielSelectCellsPage;
use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Columns\Column;

/**
 * The select-cells demo's two app-owned routes. The edit is ProjectCellController's shape against
 * this page's declaration; the owner options route answers from the relationship column, with no
 * record, because the related set does not depend on the row.
 */
class SelectCellsController extends Controller
{
    public function update(Request $request, Project $project): JsonResponse
    {
        ProjectResource::authorizeMutation('update', $project);

        // Re-read after the write, so the cell carries the stored type and the relation the new key names.
        return OrielSelectCellsPage::table()->respondToEdit(
            $request,
            $project,
            static function (Project $record, mixed $state, Column $column): void {
                $record->forceFill([$column->key => $state])->save();
                $record->refresh();
            },
        );
    }

    public function ownerOptions(Request $request): JsonResponse
    {
        $search = $request->query('search');

        return response()->json(OrielSelectCellsPage::table()->editOptions('owner_id', null, is_string($search) ? trim($search) : ''));
    }
}
