<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateTeamRequest;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;
use Oriel\Oriel\Results\UpdatedOption;

/**
 * The create-option endpoint (ADR-0046). It is an ordinary app-owned route
 * reached by an ordinary Inertia visit: validate, create, flash the pair, and
 * redirect back. There is no Oriel-specific plumbing beyond the one
 * CreatedOption line, and the handler never learns which select opened it or how
 * deep in the modal stack that select was sitting.
 *
 * The route exists for the create-option flow alone. A route shared with a plain
 * page form would need to branch, because CreatedOption::make() refuses a
 * request carrying no correlation token rather than flashing a pair that nothing
 * can consume.
 *
 * The EDIT pair below (ADR-0053 D2) is two methods on one url, which is what the
 * field's `editOptionUrl('/oriel-teams/{key}')` describes: the GET answers with the
 * values the modal opens filled with, and the POST applies the change and flashes
 * UpdatedOption. Nothing about either handler knows which select asked.
 */
class OrielTeamController extends Controller
{
    public function store(CreateTeamRequest $request): RedirectResponse
    {
        $team = Team::create($request->validated());

        CreatedOption::make($team->getKey(), $team->name)->send();

        Notification::make()
            ->title('Team created')
            ->body("{$team->name} is ready to assign.")
            ->success()
            ->send();

        return back();
    }

    /**
     * The prefill half, reached by the modal's own GET on open (ADR-0018 A2). The
     * body is the field values FLAT, keyed by field name, which is the shape the
     * prefill seam speaks (the same shape the row action's own prefill returns from
     * OrielUserController::show). It is a fresh read: this is where v5's
     * `getSelectedRecord()?->attributesToArray()` ends up once the work moves to a
     * route the application owns.
     */
    public function edit(Team $team): JsonResponse
    {
        return new JsonResponse(['name' => $team->name]);
    }

    public function update(CreateTeamRequest $request, Team $team): RedirectResponse
    {
        $team->update($request->validated());

        // The KEY is unchanged and the label is new, which is exactly what an edit
        // means: the select keeps its selection and re-reads what it says.
        UpdatedOption::make($team->getKey(), $team->name)->send();

        Notification::make()
            ->title('Team renamed')
            ->body("It is called {$team->name} now.")
            ->success()
            ->send();

        return back();
    }
}
