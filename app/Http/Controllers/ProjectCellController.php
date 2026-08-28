<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Notifications\Notification;

/**
 * The ADR-0033 inline-cell edit handler. This is deliberately app-owned rather
 * than something the package routes for you, because the two things that
 * matter here are the application's to decide: who may write, and what the
 * value must satisfy.
 *
 * The security posture (ADR-0033 D2) is that the WIRE IS NEVER THE AUTHORITY.
 * The client sends a column name and a value; this rebuilds the resource's own
 * table from the same declaration that rendered the page and asks it to
 * validate the edit. Table::validateEdit() then refuses a column the table
 * never declared, refuses a declared column the author never made editable,
 * refuses a SelectColumn value outside the declared options, and only then runs
 * the column's rules. A forged column name cannot reach a database column, and
 * a forged option value cannot reach the model.
 *
 * The response follows D4: the re-serialized cell on success, so a decoration
 * computed by a server closure (the status badge's colour) is right immediately
 * rather than after the next navigation, and the standard Laravel error bag on
 * failure. Both may carry an inline `oriel` bag, because a non-navigating
 * request produces no Inertia response for a flashed notification to ride on.
 */
class ProjectCellController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $column = $request->string('column')->toString();
        $table = ProjectResource::getTable();

        try {
            // One call, four refusals. Everything it checks is read from the
            // builder; nothing is taken on trust from the request.
            // The RECORD is the third argument since ADR-0061 V1, and it is
            // required: a SelectColumn may declare its options per row, so the
            // whitelist is that declaration re-run against THIS project. A value
            // another row was offered is refused here.
            $value = $table->validateEdit($column, $request->input('value'), $project);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
                'oriel' => $this->bag(
                    Notification::make()
                        ->title('Could not save')
                        ->body(collect($exception->errors())->flatten()->first() ?? 'That change was rejected.')
                        ->danger(),
                ),
            ], 422);
        }

        // The column name is safe to use as an attribute only because
        // validateEdit resolved it against the table's declared columns.
        $project->forceFill([$column => $value])->save();

        // The completion side of the same pair (ADR-0071 completion, D2). It
        // fires whatever afterStateUpdated() the COLUMN declared, so per-column
        // post-write logic lives beside the column instead of becoming a
        // match($column) here. Nothing is caught: the write above has already
        // happened, and this package cannot roll back a save it did not perform.
        $table->completeEdit($column, $value, $project);

        return response()->json([
            // Re-read after the hook, not before it: an afterStateUpdated() may
            // legitimately touch the record, and a cell serialized from a stale
            // attribute would report the value the hook replaced.
            'cell' => $table->findColumn($column)?->serializeCell($project->getAttribute($column), $project),
        ]);
    }

    /**
     * Serializes a notification into the inline bag shape the renderer reads
     * (ADR-0033 D4). send() would flash it for the NEXT Inertia response, which
     * for a non-navigating edit could be minutes later on an unrelated page.
     *
     * @return array{notifications: list<array<string, mixed>>}
     */
    private function bag(Notification $notification): array
    {
        return ['notifications' => [$notification->toArray()]];
    }
}
