<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Customer;
use App\Resources\Shop\CustomerResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/** The customers table's own routes: the send email action (row and edit header) and the bulk delete. */
class CustomerActionsController extends Controller
{
    /** What the Send email modal opens with, read under the send's ability. */
    public function emailRecipient(Customer $customer): JsonResponse
    {
        CustomerResource::authorizeMutation('update', $customer);

        return response()->json(['to' => $customer->email]);
    }

    /** The demo validates the modal and sends nothing; neither does this. */
    public function sendEmail(Request $request, Customer $customer): RedirectResponse
    {
        CustomerResource::authorizeMutation('update', $customer);

        $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ]);

        Notification::make()->title("Email sent to {$customer->name}")->success()->send();

        return back();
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

        CustomerResource::authorizeMutation('deleteAny');

        $count = Customer::query()->whereKey(CustomerResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 customer deleted|:count customers deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
