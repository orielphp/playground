<?php

namespace App\Http\Controllers;

use App\Resources\ProjectResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The ADR-0040 S1 demo handler: a PLAIN toolbar action that carries the
 * selection. There is no bulk action on the projects table at all, so the
 * checkbox column exists because the table called selectable(), and the
 * envelope this route reads is exactly the one a bulk action would have posted.
 *
 * The route therefore validates the same body ADR-0019 D3 and ADR-0022 D5 lock,
 * and re-resolves both modes through the same table definition the page rendered
 * (ADR-0022 D2, through the ADR-0050 `selectedKeys()` accessor), which is what
 * keeps the two from drifting.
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

        Notification::make()
            ->title('Projects archived')
            ->body(sprintf('%d %s archived. This is a demo, so no change is saved.', count($keys), count($keys) === 1 ? 'project' : 'projects'))
            ->success()
            ->send();

        return back();
    }
}
