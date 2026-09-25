<?php

namespace App\Http\Controllers;

use App\Tables\QueryBuilderProjectsTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * Select-all-matching over a query builder, as a real endpoint. In tracking mode the client posts
 * an exclude list, so the matching set is resolved here from the ride-along query string, which
 * includes the whole rule tree under `qb[filter][...]`. Resolving through the shared table factory
 * makes the toast's count evidence: a ride-along that dropped the tree would report the unfiltered
 * total.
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
