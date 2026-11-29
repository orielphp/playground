<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Order;
use App\Resources\Shop\OrderResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The orders table's bulk delete. The status actions and the edit header's Replicate are closures
 * on the resource and the edit page.
 */
class OrderActionsController extends Controller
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

        OrderResource::authorizeMutation('deleteAny');

        $count = Order::query()->whereKey(OrderResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 order deleted|:count orders deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
