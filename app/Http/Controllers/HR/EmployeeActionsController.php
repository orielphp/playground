<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Resources\HR\EmployeeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The employees table's own routes: Change department with the read that prefills it, and the bulk
 * delete. Each write asks the resource's policy hook, and the bulk route resolves the selection
 * through the table the page drew. The active toggle and the bulk Change department and Toggle
 * active are closures on the resource.
 */
class EmployeeActionsController extends Controller
{
    /** What Change department opens with, read under the write's ability. */
    public function department(Employee $employee): JsonResponse
    {
        EmployeeResource::authorizeMutation('update', $employee);

        return response()->json($employee->only(['department_id']));
    }

    public function changeDepartment(Request $request, Employee $employee): RedirectResponse
    {
        EmployeeResource::authorizeMutation('update', $employee);

        $employee->update($request->validate(self::DEPARTMENT));

        Notification::make()->title('Department changed')->success()->send();

        return back();
    }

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

    private const array DEPARTMENT = ['department_id' => ['required', 'integer', 'exists:'.Department::class.',id']];
}
