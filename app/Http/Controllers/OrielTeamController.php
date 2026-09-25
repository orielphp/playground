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
 * The create-option endpoint: an ordinary app-owned route reached by an ordinary Inertia visit.
 * Validate, create, flash the pair, redirect back; the handler never learns which select opened
 * it. The route serves create-option alone, because CreatedOption::make() refuses a request
 * carrying no correlation token.
 *
 * The edit pair below is two methods on the url `editOptionUrl('/oriel-teams/{key}')` describes:
 * the GET answers the values the modal opens with, and the POST applies the change and flashes
 * UpdatedOption.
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
     * The prefill half, reached by the modal's GET on open. The body is the field values flat,
     * keyed by field name, the shape the prefill seam speaks. A fresh read: v5's
     * `getSelectedRecord()?->attributesToArray()` lands here once the work moves to an app-owned
     * route.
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
