<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Notifications\Notification;

/**
 * The inline-cell edit handler, app-owned because who may write and what the value must satisfy
 * are the application's to decide.
 *
 * The wire is never the authority. The client sends a column name and a value; this rebuilds the
 * resource's table from the declaration that rendered the page and asks it to validate the edit.
 * Table::validateEdit() refuses an undeclared column, a non-editable column and a SelectColumn
 * value outside the declared options before running the column's rules, so a forged name or option
 * cannot reach the model.
 *
 * Success answers the re-serialized cell, so a closure-computed decoration (the status badge's
 * colour) is right at once; failure answers the Laravel error bag. Both may carry an inline
 * `oriel` bag, since there is no Inertia response for a flash to ride.
 */
class ProjectCellController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $column = $request->string('column')->toString();
        $table = ProjectResource::getTable();

        try {
            // One call, four refusals, all read from the builder. The record is required, because
            // a SelectColumn may declare options per row: the whitelist is that declaration re-run
            // against this project, so a value another row was offered is refused.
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

        // Fires whatever afterStateUpdated() the column declared, so per-column post-write logic
        // lives beside the column. Nothing is caught: the write has happened, and the package
        // cannot roll back a save it did not perform.
        $table->completeEdit($column, $value, $project);

        return response()->json([
            // Re-read after the hook, not before it: an afterStateUpdated() may
            // legitimately touch the record, and a cell serialized from a stale
            // attribute would report the value the hook replaced.
            'cell' => $table->findColumn($column)?->serializeCell($project->getAttribute($column), $project),
        ]);
    }

    /**
     * Serializes a notification into the inline bag shape. send() would flash it for the next
     * Inertia response, which for a non-navigating edit could be on an unrelated page.
     *
     * @return array{notifications: list<array<string, mixed>>}
     */
    private function bag(Notification $notification): array
    {
        return ['notifications' => [$notification->toArray()]];
    }
}
