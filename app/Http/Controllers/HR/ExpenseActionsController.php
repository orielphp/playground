<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Resources\HR\ExpenseResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
}
