<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

/**
 * The ADR-0033 L2 cell action's handler. Unlike the inline cell edit beside it,
 * this is an ordinary Inertia visit (L2b): a cell action is the row-action
 * primitive at finer grain, so it redirects back and the re-serialized envelope
 * is the new truth, and its notification rides the normal ADR-0007 flash. The
 * non-navigating fetch stays scoped to inline edits, which is the only case
 * that justified introducing it.
 */
class ProjectArchiveController extends Controller
{
    public function __invoke(Project $project): RedirectResponse
    {
        $project->forceFill(['archived_at' => now()])->save();

        Notification::make()
            ->title('Project archived')
            ->body(sprintf('"%s" is archived.', $project->name))
            ->success()
            ->send();

        return back();
    }
}
