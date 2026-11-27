<?php

namespace App\Http\Controllers\HR;

use App\Enums\HR\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\HR\Project;
use App\Resources\HR\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;

/**
 * The projects' own routes: Change status with the read that prefills it, Put on hold, Resume and Complete from a row or the view page's header, and the bulk delete. Each status action refuses a project not in a status its button is drawn for, and asks the resource's `update`.
 */
class ProjectActionsController extends Controller
{
    public function status(Project $project): JsonResponse
    {
        ProjectResource::authorizeMutation('update', $project);

        return response()->json(['status' => $project->status->value]);
    }

    public function changeStatus(Request $request, Project $project): RedirectResponse
    {
        ProjectResource::authorizeMutation('update', $project);

        $project->update($request->validate(['status' => ['required', Rule::enum(ProjectStatus::class)]]));

        return back();
    }

    public function hold(Project $project): RedirectResponse
    {
        $this->authorizeFrom($project, ProjectStatus::Active);

        $project->update(['status' => ProjectStatus::OnHold]);

        Notification::make()->title('Project put on hold')->warning()->send();

        return back();
    }

    public function resume(Project $project): RedirectResponse
    {
        $this->authorizeFrom($project, ProjectStatus::OnHold);

        $project->update(['status' => ProjectStatus::Active]);

        Notification::make()->title('Project resumed')->success()->send();

        return back();
    }

    public function complete(Project $project): RedirectResponse
    {
        $this->authorizeFrom($project, ProjectStatus::Active, ProjectStatus::OnHold);

        $project->update(['status' => ProjectStatus::Completed, 'end_date' => now()->toDateString()]);

        Notification::make()->title('Project completed')->success()->send();

        return back();
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate(self::SELECTION);

        ProjectResource::authorizeMutation('deleteAny');

        $count = Project::query()->whereKey(ProjectResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 project deleted|:count projects deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }

    private function authorizeFrom(Project $project, ProjectStatus ...$statuses): void
    {
        ProjectResource::authorizeMutation('update', $project);

        abort_unless(in_array($project->status, $statuses, true), 409, "The project is {$project->status->getLabel()}.");
    }

    private const array SELECTION = [
        'mode' => ['required', 'in:explicit,all'],
        'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
        'records.*' => ['string'],
        'deselected' => ['array'],
        'deselected.*' => ['string'],
    ];
}
