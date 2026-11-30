<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Resources\Shop\BrandResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The brands table's own routes: the drag reorder and the bulk delete. The visibility toggle is a closure on the resource. */
class BrandActionsController extends Controller
{
    public function reorder(Request $request): JsonResponse
    {
        BrandResource::authorizeMutation('reorder');

        $table = BrandResource::getTable();
        $table->applyReorder($table->validateReorder($request));

        return response()->json([]);
    }
}
