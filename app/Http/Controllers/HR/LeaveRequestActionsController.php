<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\LeaveRequest;
use App\Resources\HR\LeaveRequestResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Notifications\Notification;

/**
 * The leave requests' own routes: the status cell and the bulk delete, each asking the resource's `update` (or `deleteAny`). Approve and Reject, single and bulk, are closures on the resource.
 */
class LeaveRequestActionsController extends Controller
{
    /** The status cell: the column's own declaration validates the value, as the projects cell does. */
    public function cell(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        LeaveRequestResource::authorizeMutation('update', $leaveRequest);

        $column = $request->string('column')->toString();
        $table = LeaveRequestResource::getTable();

        try {
            $value = $table->validateEdit($column, $request->input('value'), $leaveRequest);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
                'oriel' => ['notifications' => [Notification::make()->title('Could not save')->body($exception->validator->errors()->first() ?: 'That change was rejected.')->danger()->toArray()]],
            ], 422);
        }

        // Safe as an attribute name only because validateEdit() resolved it against the declared columns.
        $leaveRequest->forceFill([$column => $value])->save();
        $table->completeEdit($column, $value, $leaveRequest);

        return response()->json(['cell' => $table->findColumn($column)?->serializeCell($leaveRequest->getAttribute($column), $leaveRequest)]);
    }
}
