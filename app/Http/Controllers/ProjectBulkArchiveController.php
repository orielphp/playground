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
 *
 * IT ALSO DEMONSTRATES AN ENDPOINT PARAMETER OF ITS OWN (`?source=`), added
 * 2026-09-16, and that is the case the toolbar-state repair turns on rather than
 * decoration. Until that repair the client SPLICED the page's query string onto
 * the action url, so an endpoint that already carried a parameter gained a
 * second "?" in the middle of a value and both the author's parameter and the
 * reader's filter arrived as one corrupted string. The merge that replaced the
 * splice keeps each intact and lets the endpoint's own parameter win over an
 * inherited one of the same name. This handler READS it, so the demo cannot
 * quietly become a parameter nothing consults.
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
