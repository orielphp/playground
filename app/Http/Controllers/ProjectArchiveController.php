<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The ADR-0033 L2 cell action's handler, and since ADR-0078 the global search
 * result action's handler too. One endpoint, two callers, because archiving is
 * one capability and two routes for it would be two truths.
 *
 * The two callers differ only in what they can absorb as a reply, so the reply
 * is negotiated rather than duplicated:
 *
 * - The CELL ACTION is an ordinary Inertia visit (ADR-0033 L2b): a cell action
 *   is the row-action primitive at finer grain, so it redirects back, the
 *   re-serialized envelope is the new truth, and its notification rides the
 *   normal ADR-0007 flash.
 * - The SEARCH RESULT ACTION is a non-visit write (ADR-0078) issued from a
 *   host-mounted component that is outside the envelope entirely. There is no
 *   Inertia response for a flashed notification to ride on and nothing to
 *   redirect back TO, so it answers JSON carrying the inline `oriel` bag, which
 *   is the shape ADR-0033 D4 established and OrielToaster consumes wherever it
 *   is mounted.
 */
class ProjectArchiveController extends Controller
{
    public function __invoke(Request $request, Project $project): RedirectResponse|JsonResponse
    {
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
