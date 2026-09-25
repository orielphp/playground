<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrphanNoticeRequest;
use App\Http\Requests\ReactiveAccountRequest;
use App\Http\Requests\SavedOrderRequest;
use App\Models\Team;
use App\Models\User;
use App\Pages\OrielReactivePage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;

class OrielReactiveController extends Controller
{
    public function store(ReactiveAccountRequest $request): RedirectResponse
    {
        // Which keys survive validation is the point: a field the schema hid never submits, and
        // the composed rules derive `exclude` for it, so validated() is the branch the reader
        // filled in, including, per row, the hours of lines charged by the hour.
        $validated = $request->validated();

        Notification::make()
            ->title('Account saved')
            ->body(sprintf('Stored %d field%s for %s account.',
                count($validated),
                count($validated) === 1 ? '' : 's',
                // "an individual" / "a company": the article follows the word.
                match ($validated['type'] ?? null) {
                    'individual' => 'an individual',
                    'company' => 'a company',
                    default => 'a new',
                },
            ))
            ->success()
            ->send();

        // Not back(): UrlGenerator::previous() prefers the Referer, and this page's live round
        // trip visits its POST-only reactive endpoint ("{uri}/_oriel/reactive"), which then
        // becomes the Referer. back() would redirect there, and a GET on a POST-only route is a
        // MethodNotAllowedHttpException. Naming the page's route avoids trusting the Referer.
        return redirect()->route('oriel-reactive');
    }

    /**
     * The morph picker's handler: the field stores two ordinary columns, so the application
     * validates two ordinary keys. The `in` rule on the type is written by hand because a morph
     * type is a class name rather than an option value; only the two offered classes may be
     * stored.
     */
    public function assign(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'assignable_type' => ['nullable', Rule::in([User::class, Team::class])],
            'assignable_id' => ['nullable', 'integer', 'required_with:assignable_type'],
        ]);

        $task = OrielReactivePage::assignedTask();

        if ($task === null) {
            Notification::make()->title('There is no task to assign')->warning()->send();

            return back();
        }

        $task->forceFill([
            'assignable_type' => $validated['assignable_type'] ?? null,
            'assignable_id' => $validated['assignable_type'] === null ? null : ($validated['assignable_id'] ?? null),
        ])->save();

        // The assigned record is a User or a Team, and both carry a `name`, but
        // Eloquent types a MorphTo's result as a bare Model, so the name is
        // read through the two classes the picker actually offers rather than
        // off a property no shared parent declares.
        $assignee = $task->assignable;
        $name = $assignee instanceof User || $assignee instanceof Team ? $assignee->name : null;

        Notification::make()
            ->title('Assignment saved')
            ->body($name === null
                ? 'The task is assigned to nobody.'
                : sprintf('The task is assigned to %s.', $name))
            ->success()
            ->send();

        return back();
    }

    /** Its own request, so its own schema's rules. */
    public function storeOrder(SavedOrderRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Notification::make()
            ->title('Order saved')
            ->body(sprintf('Stored %d line%s.',
                count($validated['saved_lines'] ?? []),
                count($validated['saved_lines'] ?? []) === 1 ? '' : 's',
            ))
            ->success()
            ->send();

        return redirect()->route('oriel-reactive');
    }

    /**
     * Reachable only when the request and the schema agree: otherwise the 422 the notice draws is
     * raised first.
     */
    public function storeOrphan(OrphanNoticeRequest $request): RedirectResponse
    {
        $request->validated();

        Notification::make()
            ->title('Filing saved')
            ->success()
            ->send();

        return redirect()->route('oriel-reactive');
    }
}
