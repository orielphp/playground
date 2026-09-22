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
        // The interesting assertion is which KEYS survive validation: a field the
        // schema hid never submits, and the rules the FormRequest composes from
        // that same schema derive `exclude` for it (ADR-0073, superseding the
        // hand-written Rule::excludeIf of ADR-0048 D2), so validated() is the
        // branch the reader actually filled in and nothing else — including,
        // per row, the hours of the lines that are charged by the hour.
        $validated = $request->validated();

        Notification::make()
            ->title('Account saved')
            ->body(sprintf('Stored %d field%s for %s account.',
                count($validated),
                count($validated) === 1 ? '' : 's',
                // "an individual" / "a company": the article follows the word, which
                // the first visual pass caught reading "a individual".
                match ($validated['type'] ?? null) {
                    'individual' => 'an individual',
                    'company' => 'a company',
                    default => 'a new',
                },
            ))
            ->success()
            ->send();

        // NOT back(): Illuminate\Routing\UrlGenerator::previous() prefers the
        // request's Referer header over the session's stored previous URL, and
        // this page's own live round trip (ADR-0048) visits its reactive
        // re-evaluation endpoint (Page::route()'s POST-only
        // "{uri}/_oriel/reactive"), which becomes the browser's location and
        // therefore the Referer on every request after it, including this
        // submit. back() then redirects there, and following a POST-only route
        // with a GET is exactly the reported MethodNotAllowedHttpException.
        // Naming the page's own route sidesteps Referer trust entirely.
        return redirect()->route('oriel-reactive');
    }

    /**
     * ADR-0074 Part 0c. Its own request, so its own schema's rules.
     */
    /**
     * ADR-0092's half of the demo, and the whole of it: the field stores two
     * ordinary columns, so the application validates two ordinary keys. The
     * `in` rule on the type is the point — the picker offered two classes and
     * nothing else may be stored, which is the same reasoning the option
     * whitelist applies to any other choice field, written by hand here
     * because a morph type is a class name rather than an option value.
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
     * ADR-0074. Reachable only on the branch where the request and the schema
     * agree, which is the point: on the other branch this method is never
     * entered, because the 422 the notice draws is raised before it.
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
