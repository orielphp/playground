<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Brand;
use App\Resources\Shop\BrandResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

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
