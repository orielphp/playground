<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\ProductCategory;
use App\Resources\Shop\CategoryResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/** The categories table's bulk delete. The visibility toggle is a closure on the resource. */
class CategoryActionsController extends Controller
{
    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        CategoryResource::authorizeMutation('deleteAny');

        $count = ProductCategory::query()->whereKey(CategoryResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 category deleted|:count categories deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
