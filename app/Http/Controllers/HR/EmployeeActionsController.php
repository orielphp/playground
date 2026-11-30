<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\Employee;
use App\Resources\HR\EmployeeResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The employees table's own route: the bulk delete, which asks the resource's policy hook and
 * resolves the selection through the table the page drew. The active toggle, Change department and
 * the bulk Change department and Toggle active are closures on the resource.
 */
class EmployeeActionsController extends Controller
{
    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate(self::SELECTION);

        EmployeeResource::authorizeMutation('deleteAny');

        $count = Employee::query()->whereKey(EmployeeResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 employee deleted|:count employees deleted', $count, ['count' => $count]))->success()->send();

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
