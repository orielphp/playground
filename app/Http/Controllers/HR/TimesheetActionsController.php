<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\Timesheet;
use App\Resources\HR\TimesheetResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The timesheets table's own route: the bulk delete, which asks the resource's `deleteAny`. Toggle billable and the bulk Mark billable and Mark non billable are closures on the resource.
 */
class TimesheetActionsController extends Controller
{
    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate(self::SELECTION);

        TimesheetResource::authorizeMutation('deleteAny');

        $count = Timesheet::query()->whereKey(TimesheetResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 timesheet deleted|:count timesheets deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }

    private const array SELECTION = [
        'mode' => ['required', 'in:explicit,all'],
        'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
        'records.*' => ['string'],
        'deselected' => ['array'],
        'deselected.*' => ['string'],
    ];
}
