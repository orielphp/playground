<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\Timesheet;
use App\Resources\HR\TimesheetResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The timesheets table's own routes: the row's Toggle billable, refused on an entry over a week old as the row draws it disabled, and the three bulk actions. Each asks the resource's `update` (or `deleteAny`).
 */
class TimesheetActionsController extends Controller
{
    public function toggleBillable(Timesheet $timesheet): RedirectResponse
    {
        TimesheetResource::authorizeMutation('update', $timesheet);

        abort_if(TimesheetResource::isLocked($timesheet), 409, 'The entry is more than a week old.');

        $timesheet->update(['is_billable' => ! $timesheet->is_billable]);

        return back();
    }

    public function bulkBillable(Request $request): RedirectResponse
    {
        return $this->setBillable($request, true);
    }

    public function bulkNonBillable(Request $request): RedirectResponse
    {
        return $this->setBillable($request, false);
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate(self::SELECTION);

        TimesheetResource::authorizeMutation('deleteAny');

        $count = Timesheet::query()->whereKey(TimesheetResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 timesheet deleted|:count timesheets deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }

    private function setBillable(Request $request, bool $billable): RedirectResponse
    {
        $request->validate(self::SELECTION);

        $timesheets = Timesheet::query()->whereKey(TimesheetResource::getTable()->selectedKeys($request))->get();
        $timesheets->each(fn (Timesheet $timesheet) => TimesheetResource::authorizeMutation('update', $timesheet));
        $timesheets->each->update(['is_billable' => $billable]);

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
