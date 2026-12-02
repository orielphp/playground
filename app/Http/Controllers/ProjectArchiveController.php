<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The archive handler for both the cell action and the global search result action: one
 * capability, one endpoint, with the reply negotiated per caller.
 *
 * The cell action is an ordinary Inertia visit, so it redirects back and its notification rides
 * the normal flash. The search result action is a non-visit write from a host-mounted component
 * outside the envelope, with no Inertia response to ride and nowhere to redirect, so it answers
 * JSON carrying the inline `oriel` bag.
 */
class ProjectArchiveController extends Controller
{
    public function __invoke(Request $request, Project $project): RedirectResponse|JsonResponse
    {
        ProjectResource::authorizeMutation('update', $project);

        $project->forceFill(['archived_at' => now()])->save();

        $notification = Notification::make()
            ->title('Project archived')
            ->body(sprintf('"%s" is archived.', $project->name))
            ->success();

        if ($request->wantsJson()) {
            return response()->json([
                'oriel' => ['notifications' => [$notification->toArray()]],
            ]);
        }

        $notification->send();

        return back();
    }
}
