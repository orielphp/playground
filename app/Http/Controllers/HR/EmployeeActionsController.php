<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Resources\HR\EmployeeResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The employees table's own routes: Deactivate and Activate, Change department with the read that
 * prefills it, and the three bulk actions. Each write asks the resource's policy hook, and the bulk
 * routes resolve the selection through the table the page drew.
 */
class EmployeeActionsController extends Controller
{
    public function deactivate(Employee $employee): RedirectResponse
    {
        return $this->setActive($employee, false);
    }

    public function activate(Employee $employee): RedirectResponse
    {
        return $this->setActive($employee, true);
    }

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

    public function bulkDepartment(Request $request): RedirectResponse
    {
        $data = $request->validate([...self::SELECTION, ...self::DEPARTMENT]);

        $employees = $this->selected($request, 'update');
        $employees->each->update(['department_id' => $data['department_id']]);

        Notification::make()->title(trans_choice('1 employee updated|:count employees updated', $employees->count(), ['count' => $employees->count()]))->success()->send();

        return back();
    }

    public function bulkActive(Request $request): RedirectResponse
    {
        $data = $request->validate([...self::SELECTION, 'is_active' => ['required', 'in:0,1']]);

        $employees = $this->selected($request, 'update');
        $employees->each->update(['is_active' => (bool) $data['is_active']]);

        Notification::make()->title(trans_choice('1 employee updated|:count employees updated', $employees->count(), ['count' => $employees->count()]))->success()->send();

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

    /** A forged request for an employee already in the state is refused, as the row draws no such action. */
    private function setActive(Employee $employee, bool $active): RedirectResponse
    {
        EmployeeResource::authorizeMutation('update', $employee);

        abort_if($employee->is_active === $active, 409);

        $employee->update(['is_active' => $active]);

        Notification::make()->title($active ? 'Employee activated' : 'Employee deactivated')->success()->send();

        return back();
    }

    /** @return Collection<int, Employee> */
    private function selected(Request $request, string $ability): Collection
    {
        $employees = Employee::query()->whereKey(EmployeeResource::getTable()->selectedKeys($request))->get();
        $employees->each(fn (Employee $employee) => EmployeeResource::authorizeMutation($ability, $employee));

        return $employees;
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
