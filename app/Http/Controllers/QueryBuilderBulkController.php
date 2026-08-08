<?php

namespace App\Http\Controllers;

use App\Tables\QueryBuilderProjectsTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The ADR-0054 select-all-matching pin, as a real endpoint.
 *
 * In tracking mode the client posts an exclude list and NOT a key list, so the
 * matching set is resolved here, off the query string the ride-along carried —
 * which for this table includes the whole rule tree under `qb[filter][...]`.
 * Resolving it through the shared table factory is what makes the count in the
 * toast evidence: it is the number of rows the reader's tree matched, produced
 * by the same boundary that produced the rows on screen, so a ride-along that
 * dropped the tree would report the unfiltered total and say so out loud.
 */
class QueryBuilderBulkController extends Controller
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

        $keys = QueryBuilderProjectsTable::make()->selectedKeys($request);

        Notification::make()
            ->title('Projects archived')
            ->body(sprintf('%d %s archived. This is a demo, so no change is saved.', count($keys), count($keys) === 1 ? 'project' : 'projects'))
            ->success()
            ->send();

        return back();
    }
}
