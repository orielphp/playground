<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

/**
 * The confirmed "Schedule a reminder" in a task row's edit modal (ADR-0114 amendment). The row
 * arrives through the content link's {key}, parent-scoped as the cell edit is, and nothing is
 * written: the demo only reports the date it would remind on.
 */
class TaskReminderController extends Controller
{
    public function __invoke(Project $project, Task $task): RedirectResponse
    {
        $task = $project->tasks()->whereKey($task->getKey())->firstOrFail();

        abort_if($task->due_date === null, 422, 'A reminder needs a due date.');

        Notification::make()
            ->title('Reminder scheduled')
            ->body('"'.$task->title.'" will be flagged on '.Carbon::parse((string) $task->due_date)->format('M j, Y').'.')
            ->success()
            ->send();

        return back();
    }
}
