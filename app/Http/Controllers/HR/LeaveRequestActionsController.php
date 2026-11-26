<?php

namespace App\Http\Controllers\HR;

use App\Enums\HR\LeaveStatus;
use App\Http\Controllers\Controller;
use App\Models\HR\LeaveRequest;
use App\Resources\HR\LeaveRequestResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Notifications\Notification;

/**
 * The leave requests' own routes: Approve and Reject from a row or the view page's header, the status cell, and the three bulk actions. Approve and Reject refuse a request that is no longer pending, and every write asks the resource's `update` (or `deleteAny`).
 */
class LeaveRequestActionsController extends Controller
{
    public function approve(LeaveRequest $leaveRequest): RedirectResponse
    {
        LeaveRequestResource::authorizeMutation('update', $leaveRequest);
        abort_unless($leaveRequest->status === LeaveStatus::Pending, 409, "The request is {$leaveRequest->status->getLabel()}.");

        $leaveRequest->update(['status' => LeaveStatus::Approved, 'reviewed_at' => now()]);

        Notification::make()->title('Leave request approved')->success()->send();

        return back();
    }

    public function reject(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        LeaveRequestResource::authorizeMutation('update', $leaveRequest);
        abort_unless($leaveRequest->status === LeaveStatus::Pending, 409, "The request is {$leaveRequest->status->getLabel()}.");

        $leaveRequest->update([...$request->validate(self::REASON), 'status' => LeaveStatus::Rejected, 'reviewed_at' => now()]);

        Notification::make()->title('Leave request rejected')->danger()->send();

        return back();
    }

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
                'oriel' => ['notifications' => [Notification::make()->title('Could not save')->body((string) (collect($exception->errors())->flatten()->first() ?? 'That change was rejected.'))->danger()->toArray()]],
            ], 422);
        }

        // Safe as an attribute name only because validateEdit() resolved it against the declared columns.
        $leaveRequest->forceFill([$column => $value])->save();
        $table->completeEdit($column, $value, $leaveRequest);

        return response()->json(['cell' => $table->findColumn($column)?->serializeCell($leaveRequest->getAttribute($column), $leaveRequest)]);
    }

    /** As the demo's bulk Approve: only the pending requests of the selection move. */
    public function bulkApprove(Request $request): RedirectResponse
    {
        $request->validate(self::SELECTION);

        $this->pendingIn($request)->each->update(['status' => LeaveStatus::Approved, 'reviewed_at' => now()]);

        return back();
    }

    public function bulkReject(Request $request): RedirectResponse
    {
        $data = $request->validate([...self::SELECTION, ...self::REASON]);

        $this->pendingIn($request)->each->update(['status' => LeaveStatus::Rejected, 'reviewer_notes' => $data['reviewer_notes'], 'reviewed_at' => now()]);

        return back();
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate(self::SELECTION);

        LeaveRequestResource::authorizeMutation('deleteAny');

        $count = LeaveRequest::query()->whereKey(LeaveRequestResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 leave request deleted|:count leave requests deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }

    /** @return Collection<int, LeaveRequest> */
    private function pendingIn(Request $request): Collection
    {
        $requests = LeaveRequest::query()->whereKey(LeaveRequestResource::getTable()->selectedKeys($request))->where('status', LeaveStatus::Pending)->get();
        $requests->each(fn (LeaveRequest $leaveRequest) => LeaveRequestResource::authorizeMutation('update', $leaveRequest));

        return $requests;
    }

    private const array SELECTION = [
        'mode' => ['required', 'in:explicit,all'],
        'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
        'records.*' => ['string'],
        'deselected' => ['array'],
        'deselected.*' => ['string'],
    ];

    private const array REASON = ['reviewer_notes' => ['required', 'string', 'max:65535']];
}
