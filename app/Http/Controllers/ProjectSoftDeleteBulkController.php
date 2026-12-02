<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Actions\BulkProcessingReport;
use Oriel\Oriel\Resources\PolicyCheck;

/**
 * The soft-delete bulk handlers, one route per bulk twin; the point is the arithmetic. Oriel does
 * not send a bulk action's notification, because the outcome is decided here.
 * `BulkProcessingReport` holds how many of the selection were processed and derives success,
 * partial or failure, as v5's `reportBulkProcessingFailure()` does, so a run that skipped half its
 * records says so.
 *
 * The query drops the global scope: a restore or force delete acts on rows Eloquent's default
 * scope hides, the same removal `ProjectResource::recordRouteBindingWithoutScopes()` makes for one
 * record.
 */
class ProjectSoftDeleteBulkController extends Controller
{
    public function restore(Request $request): RedirectResponse
    {
        // A project that is not trashed cannot be restored, and saying so keeps a mixed
        // selection's report honest; `restore()` on a live model would save and return true.
        return $this->process($request, 'restore', static fn (Project $project): bool => $project->trashed() && $project->restore() === true);
    }

    public function forceDelete(Request $request): RedirectResponse
    {
        return $this->process($request, 'forceDelete', static fn (Project $project): bool => $project->forceDelete() === true);
    }

    public function delete(Request $request): RedirectResponse
    {
        // Already-trashed rows are the same case from the other side: deleting
        // one again is a no-op Eloquent reports as success.
        return $this->process($request, 'delete', static fn (Project $project): bool => ! $project->trashed() && $project->delete() === true);
    }

    /**
     * @param  callable(Project): bool  $operation
     */
    private function process(Request $request, string $ability, callable $operation): RedirectResponse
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
            ->keyBy(static fn (Project $project): string => (string) $project->id);

        foreach ($keys as $key) {
            $project = $projects->get((string) $key);

            // A key with no row behind it is a real per-record failure rather
            // than something to skip quietly: it is exactly what the count
            // exists to notice.
            // A record the policy refuses counts as a failure and is left alone, as v5's authorizeIndividualRecords() does.
            if ($project === null || ! PolicyCheck::allows($ability, $project) || ! $operation($project)) {
                $report->reportFailure();
            }
        }

        $report->notify();

        return back();
    }
}
