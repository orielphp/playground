<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Http\Requests\HR\DepartmentRequest;
use App\Models\HR\Department;
use App\Resources\HR\DepartmentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

/**
 * The departments list's modal writes: create, edit, Delete and the bulk delete, with the read that
 * prefills the edit modal. Each asks the resource's policy hook for its ability. Adjust budget, the
 * active toggle and Replicate are closures on the resource.
 */
class DepartmentActionsController extends Controller
{
    public function store(DepartmentRequest $request): RedirectResponse
    {
        DepartmentResource::authorizeMutation('create');

        Department::query()->create($request->validated());

        Notification::make()->title('Created')->success()->send();

        return back();
    }

    /** What the edit modal opens with, read under the write's ability. */
    public function show(Department $department): JsonResponse
    {
        DepartmentResource::authorizeMutation('update', $department);

        return response()->json($department->only(['name', 'slug', 'parent_id', 'description', 'budget', 'headcount_limit', 'color', 'is_active']));
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        DepartmentResource::authorizeMutation('update', $department);

        $department->update($request->validated());

        Notification::make()->title('Saved')->success()->send();

        return back();
    }

    public function destroy(Department $department): RedirectResponse
    {
        DepartmentResource::authorizeMutation('delete', $department);

        $department->delete();

        Notification::make()->title('Deleted')->success()->send();

        return back();
    }
}
