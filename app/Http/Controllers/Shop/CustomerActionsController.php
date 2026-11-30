<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Customer;
use App\Resources\Shop\CustomerResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/** The customers table's own route: the bulk delete. The send email action is a closure on the resource. */
class CustomerActionsController extends Controller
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

        CustomerResource::authorizeMutation('deleteAny');

        $count = Customer::query()->whereKey(CustomerResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 customer deleted|:count customers deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
