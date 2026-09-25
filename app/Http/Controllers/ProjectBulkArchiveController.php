<?php

namespace App\Http\Controllers;

use App\Resources\ProjectResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * A plain toolbar action that carries the selection: the projects table has no bulk action, so the
 * checkbox column exists because it called selectable(), and this route reads the envelope a bulk
 * action would post. It validates the same body and re-resolves both modes through
 * `selectedKeys()` on the table the page rendered.
 *
 * Its own endpoint parameter (`?source=`) is read here, which proves the client merges the page's
 * query string onto the url without clobbering the author's parameter.
 */
class ProjectBulkArchiveController extends Controller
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

        $keys = ProjectResource::getTable()->selectedKeys($request);
        $source = $request->query('source');

        Notification::make()
            ->title('Projects archived')
            ->body(sprintf(
                '%d %s archived from %s. This is a demo, so no change is saved.',
                count($keys),
                count($keys) === 1 ? 'project' : 'projects',
                is_string($source) && $source !== '' ? $source : 'an unnamed surface',
            ))
            ->success()
            ->send();

        return back();
    }
}
