<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\HR\Project;
use App\Resources\HR\ProjectResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The projects' own route: the bulk delete. Change status, Put on hold, Resume and Complete are closures on the resource.
 */
class ProjectActionsController extends Controller
{
    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate(self::SELECTION);

        ProjectResource::authorizeMutation('deleteAny');

        $count = Project::query()->whereKey(ProjectResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 project deleted|:count projects deleted', $count, ['count' => $count]))->success()->send();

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
