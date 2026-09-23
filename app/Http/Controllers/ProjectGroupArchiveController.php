<?php

namespace App\Http\Controllers;

use App\Tables\ProjectGroupsTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The ADR-0098 group checkbox, as a real endpoint. A group checkbox writes the
 * group's keys into the ordinary explicit envelope, so this route validates the
 * same body every bulk route does and resolves it through the shared factory:
 * the count in the toast is the server's, taken from the whole group rather
 * than from the rows the page happened to show.
 */
class ProjectGroupArchiveController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string', 'exists:projects,id'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        $keys = ProjectGroupsTable::selection()->selectedKeys($request);

        Notification::make()
            ->title('Projects archived')
            ->body(sprintf('%d %s archived. This is a demo, so no change is saved.', count($keys), count($keys) === 1 ? 'project' : 'projects'))
            ->success()
            ->send();

        return back();
    }
}
