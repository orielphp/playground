<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Http\Requests\HR\DepartmentRequest;
use App\Models\HR\Department;
use App\Resources\HR\DepartmentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Oriel\Oriel\Notifications\Notification;

/**
 * The departments list's modal writes: create, edit, Adjust budget, the active toggle, Replicate,
 * Delete and the bulk delete, with the reads that prefill the edit and budget modals. Each asks the
 * resource's policy hook for its ability.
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

    public function budget(Department $department): JsonResponse
    {
        DepartmentResource::authorizeMutation('update', $department);

        return response()->json($department->only(['budget']));
    }

    public function adjustBudget(Request $request, Department $department): RedirectResponse
    {
        DepartmentResource::authorizeMutation('update', $department);

        $department->update($request->validate(['budget' => ['required', 'numeric', 'min:0', 'max:9999999999.99']]));

        Notification::make()->title('Budget adjusted')->success()->send();

        return back();
    }

    public function deactivate(Department $department): RedirectResponse
    {
        return $this->setActive($department, false);
    }

    public function activate(Department $department): RedirectResponse
    {
        return $this->setActive($department, true);
    }

    /** The demo's ReplicateAction: every attribute but the key, under a fresh unique slug. */
    public function replicate(Department $department): RedirectResponse
    {
        DepartmentResource::authorizeMutation('replicate', $department);

        $replica = $department->replicate();
        $replica->slug = Str::slug($department->name).'-'.Str::lower(Str::random(5));
        $replica->save();

        Notification::make()->title('Replicated')->success()->send();

        return back();
    }

    public function destroy(Department $department): RedirectResponse
    {
        DepartmentResource::authorizeMutation('delete', $department);

        $department->delete();

        Notification::make()->title('Deleted')->success()->send();

        return back();
    }

    /** A forged request for a department already in the state is refused, as the row draws no such action. */
    private function setActive(Department $department, bool $active): RedirectResponse
    {
        DepartmentResource::authorizeMutation('update', $department);

        abort_if($department->is_active === $active, 409);

        $department->update(['is_active' => $active]);

        Notification::make()->title($active ? 'Department activated' : 'Department deactivated')->success()->send();

        return back();
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        DepartmentResource::authorizeMutation('deleteAny');

        $count = Department::query()->whereKey(DepartmentResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 department deleted|:count departments deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
