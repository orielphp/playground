<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Actions\BulkProcessingReport;

/**
 * The ADR-0080 D3 demo handler: one route per bulk twin, and the point of it is
 * the ARITHMETIC rather than the writes.
 *
 * Oriel does not send a bulk action's notification, because the outcome is
 * decided inside this route (the standing rejection, ADR-0072). What ADR-0080
 * ships is the counting v5 does inside its own pipeline through
 * `reportBulkProcessingFailure()`: `BulkProcessingReport` holds how many of the
 * selection were actually processed and derives success, partial or failure
 * from it, so a run that skipped half its records announces that rather than
 * flashing a bare success. The handler still decides when to send.
 *
 * The selection envelope and its validation are the ADR-0019 D3 / ADR-0022 D5
 * shape unchanged, re-resolved through the same table definition the page
 * rendered so the two cannot drift.
 *
 * WHY THE QUERY DROPS THE GLOBAL SCOPE HERE. `selectedKeys()` answers with keys,
 * and the models behind them are fetched below; a restore or a force delete
 * operates on rows Eloquent's default scope hides, so this query has to see
 * them. That is the same removal `ProjectResource::recordRouteBindingWithoutScopes()`
 * makes for a single record, made once more for a set.
 */
class ProjectSoftDeleteBulkController extends Controller
{
    public function restore(Request $request): RedirectResponse
    {
        // A project that is not trashed cannot be restored, and saying so is
        // what makes a mixed selection report honestly. `restore()` on a live
        // model would happily save and return true, so the guard is here rather
        // than left to Eloquent.
        return $this->process($request, static fn (Project $project): bool => $project->trashed() && $project->restore() === true);
    }

    public function forceDelete(Request $request): RedirectResponse
    {
        return $this->process($request, static fn (Project $project): bool => $project->forceDelete() === true);
    }

    public function delete(Request $request): RedirectResponse
    {
        // Already-trashed rows are the same case from the other side: deleting
        // one again is a no-op Eloquent reports as success.
        return $this->process($request, static fn (Project $project): bool => ! $project->trashed() && $project->delete() === true);
    }

    /**
     * @param  callable(Project): bool  $operation
     */
    private function process(Request $request, callable $operation): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        $keys = ProjectResource::getTable()->selectedKeys($request);

        $report = BulkProcessingReport::for(count($keys));

        $projects = Project::query()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->whereIn('id', $keys)
            ->get()
            ->keyBy(static fn (Project $project): string => (string) $project->getKey());

        foreach ($keys as $key) {
            $project = $projects->get((string) $key);

            // A key with no row behind it is a real per-record failure rather
            // than something to skip quietly: it is exactly what the count
            // exists to notice.
            if ($project === null || ! $operation($project)) {
                $report->reportFailure();
            }
        }

        $report->notify();

        return back();
    }
}
