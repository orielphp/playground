<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;

/**
 * The create-option endpoint at cell scale: a reviewer minted from inside a table cell. Validate,
 * create, flash the pair, redirect back; the correlation token routes the answer, and
 * CreatedOption::make() refuses a request carrying none.
 *
 * The row is in the url (`{key}` in createOptionUrl), used for what a row-scoped create should
 * check: the new user cannot be the project's own owner, the rule the column's options closure
 * applies, so a created option is one the boundary accepts.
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
