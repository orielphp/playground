<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateTeamRequest;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;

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
}
