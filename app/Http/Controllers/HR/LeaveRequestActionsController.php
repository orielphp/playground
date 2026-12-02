<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\LeaveRequest;
use App\Resources\HR\LeaveRequestResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The leave requests' own routes: the status cell and the bulk delete, each asking the resource's `update` (or `deleteAny`). Approve and Reject, single and bulk, are closures on the resource.
 */
class LeaveRequestActionsController extends Controller
{
    /** The status cell: the column's own declaration validates the value, as the projects cell does. A refusal of `update` answers a bare 403, which the client reads as forbidden. */
    public function cell(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        LeaveRequestResource::authorizeMutation('update', $leaveRequest);

        return LeaveRequestResource::getTable()->respondToEdit($request, $leaveRequest);
    }
}
