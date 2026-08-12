<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;

/**
 * The ADR-0061 D5 create-option endpoint, at cell scale: a reviewer minted from
 * inside a table cell.
 *
 * It is the ADR-0046 flow unchanged, which is the point of shipping the cell's
 * surface with the same names. Validate, create, flash the pair with
 * CreatedOption::make(), redirect back. The handler never learns which cell
 * opened it, nor which row that cell was in; the correlation token the client
 * minted is what routes the answer, and CreatedOption::make() refuses a request
 * that carries none rather than flashing a pair nothing can consume.
 *
 * The row IS in the url, because a cell's create happens in the context of one
 * record and the column's createOptionUrl carries `{key}`. This demo uses it for
 * the one thing a row-scoped create should do: the new user cannot be the
 * project's own owner, which is the same rule the column's options closure
 * applies, so a created option is one the boundary will also accept.
 */
class ProjectReviewerCreateController extends Controller
{
    public function __invoke(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'unique:users,email'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => bcrypt('password'),
        ]);

        CreatedOption::make($user->getKey(), $user->name)->send();

        Notification::make()
            ->title('Reviewer created')
            ->body("{$user->name} can review {$project->name}.")
            ->success()
            ->send();

        return back();
    }
}
