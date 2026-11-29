<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\Expense;
use App\Resources\HR\ExpenseResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Uploads\Upload;

/**
 * The expenses' own routes: the bulk delete and the receipt upload. The status actions are closures on the resource (ExpenseResource::statusActions()).
 */
class ExpenseActionsController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $file = ExpenseResource::receiptField()->validateUpload($request);

        return response()->json(Upload::receive($file, 'receipt_path')->toArray());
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

        ExpenseResource::authorizeMutation('deleteAny');

        $count = Expense::query()->whereKey(ExpenseResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 expense deleted|:count expenses deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
