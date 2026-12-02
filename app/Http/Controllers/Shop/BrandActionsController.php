<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Resources\Shop\BrandResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The brands table's own routes: the drag reorder. The visibility toggle and the bulk delete are on the resource. */
class BrandActionsController extends Controller
{
    public function reorder(Request $request): JsonResponse
    {
        BrandResource::authorizeMutation('reorder');

        return BrandResource::getTable()->respondToReorder($request);
    }
}
