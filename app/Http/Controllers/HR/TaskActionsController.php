<?php

namespace App\Http\Controllers\HR;

use App\Enums\HR\TaskPriority;
use App\Enums\HR\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Resources\HR\RelationManagers\ProjectTasksRelationManager;
use App\Resources\HR\TaskResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;

/**
 * The tasks' own routes, drawn by the tasks list and by a project's tasks manager: Start, Send to review and Complete (with the read that prefills it), Assign, Set priority, Replicate, and the three bulk actions. Each status action refuses a task not in a status its button is drawn for, and every write asks the resource's `update` (or `create`, `deleteAny`).
 */
class TaskActionsController extends Controller
{
    public function start(Task $task): RedirectResponse
    {
        $this->authorizeFrom($task, TaskStatus::Backlog, TaskStatus::Todo);

        $task->update(['status' => TaskStatus::InProgress]);

        Notification::make()->title('Task started')->success()->send();

        return back();
    }

    public function review(Task $task): RedirectResponse
    {
        $this->authorizeFrom($task, TaskStatus::InProgress);

        $task->update(['status' => TaskStatus::InReview]);

        Notification::make()->title('Task sent to review')->success()->send();

        return back();
    }

    public function completion(Task $task): JsonResponse
    {
        $this->authorizeFrom($task, TaskStatus::InProgress, TaskStatus::InReview);

        return response()->json(['actual_hours' => $task->actual_hours]);
    }

    public function complete(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeFrom($task, TaskStatus::InProgress, TaskStatus::InReview);

        $data = $request->validate(['actual_hours' => ['nullable', 'numeric', 'min:0', 'max:99999.9']]);

        $task->update(['status' => TaskStatus::Completed, 'completed_at' => now(), 'actual_hours' => $data['actual_hours'] ?? null]);

        Notification::make()->title('Task completed')->success()->send();

        return back();
    }

    public function assign(Request $request, Task $task): RedirectResponse
    {
        TaskResource::authorizeMutation('update', $task);

        $task->update($request->validate(self::assignee()));

        return back();
    }

    public function priority(Request $request, Task $task): RedirectResponse
    {
        TaskResource::authorizeMutation('update', $task);

        $task->update($request->validate(['priority' => ['required', Rule::enum(TaskPriority::class)]]));

        return back();
    }

    /** As the demo's ReplicateAction: every attribute but the completion and the sort. */
    public function replicate(Task $task): RedirectResponse
    {
        TaskResource::authorizeMutation('create');

        $task->replicate(['completed_at', 'actual_hours', 'sort'])->save();

        Notification::make()->title('Replicated')->success()->send();

        return back();
    }

    public function bulkStatus(Request $request, ?Project $project = null): RedirectResponse
    {
        $data = $request->validate([...self::SELECTION, 'status' => ['required', Rule::enum(TaskStatus::class)]]);

        $tasks = $this->selected($request, $project);
        $tasks->each->update(['status' => $data['status']]);

        Notification::make()->title("Updated {$tasks->count()} tasks to ".TaskStatus::from($data['status'])->getLabel())->success()->send();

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

    private function authorizeFrom(Task $task, TaskStatus ...$statuses): void
    {
        TaskResource::authorizeMutation('update', $task);

        abort_unless(in_array($task->status, $statuses, true), 409, "The task is {$task->status->getLabel()}.");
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
