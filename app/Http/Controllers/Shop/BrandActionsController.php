<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Brand;
use App\Resources\Shop\BrandResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/** The brands table's own routes: the visibility toggle, the drag reorder and the bulk delete. */
class BrandActionsController extends Controller
{
    public function toggleVisibility(Brand $brand): RedirectResponse
    {
        BrandResource::authorizeMutation('update', $brand);

        $brand->update(['is_visible' => ! $brand->is_visible]);

        Notification::make()->title($brand->is_visible ? 'Brand shown' : 'Brand hidden')->success()->send();

        return back();
    }

    public function reorder(Request $request): JsonResponse
    {
        BrandResource::authorizeMutation('reorder');

        $table = BrandResource::getTable();
        $table->applyReorder($table->validateReorder($request));

        return response()->json([]);
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        BrandResource::authorizeMutation('deleteAny');

        $count = Brand::query()->whereKey(BrandResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 brand deleted|:count brands deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
