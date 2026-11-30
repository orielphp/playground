<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Resources\HR\RelationManagers\ProjectTasksRelationManager;
use App\Resources\HR\TaskResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;

/**
 * The tasks' own routes, drawn by the tasks list and by a project's tasks manager: Assign, the bulk Assign and the bulk delete, each asking the resource's `update` (or `deleteAny`). Start, Send to review, Complete, Set priority, Replicate and the bulk Set status are closures on the resource.
 */
class TaskActionsController extends Controller
{
    public function assign(Request $request, Task $task): RedirectResponse
    {
        TaskResource::authorizeMutation('update', $task);

        $task->update($request->validate(self::assignee()));

        return back();
    }

    public function bulkAssign(Request $request, ?Project $project = null): RedirectResponse
    {
        $data = $request->validate([...self::SELECTION, ...self::assignee()]);

        $this->selected($request, $project)->each->update(['assigned_to' => $data['assigned_to']]);

        return back();
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate(self::SELECTION);

        TaskResource::authorizeMutation('deleteAny');

        $count = Task::query()->whereKey(TaskResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 task deleted|:count tasks deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }

    /**
     * From a project's tasks manager the selection resolves over that project's tasks only.
     *
     * @return Collection<int, Task>
     */
    private function selected(Request $request, ?Project $project): Collection
    {
        $table = $project === null ? TaskResource::getTable() : ProjectTasksRelationManager::getTable($project);
        $tasks = Task::query()->whereKey($table->selectedKeys($request))->get();
        $tasks->each(fn (Task $task) => TaskResource::authorizeMutation('update', $task));

        return $tasks;
    }

    /** @return array<string, list<mixed>> The assignee the field offers: an employee not deleted. */
    private static function assignee(): array
    {
        return ['assigned_to' => ['required', 'integer', Rule::exists(Employee::class, 'id')->withoutTrashed()]];
    }

    private const array SELECTION = [
        'mode' => ['required', 'in:explicit,all'],
        'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
        'records.*' => ['string'],
        'deselected' => ['array'],
        'deselected.*' => ['string'],
    ];
}
