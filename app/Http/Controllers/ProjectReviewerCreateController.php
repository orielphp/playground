<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;

/**
 * The create-option endpoint at cell scale: a reviewer minted from inside a table cell. Validate,
 * create, flash the pair, redirect back; the correlation token routes the answer, and
 * CreatedOption::make() refuses a request carrying none.
 *
 * The row is in the url (`{key}` in createOptionUrl) and names the project in the toast. The new
 * reviewer is a demo person with a random password, so a guest mints no account (decision D1).
 */
class ProjectReviewerCreateController extends Controller
{
    public function __invoke(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'unique:users,email'],
        ]);

        $user = User::forceCreate([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make(Str::random(40)),
            'demo' => true,
        ]);

        CreatedOption::make($user->id, $user->name)->send();

        Notification::make()
            ->title('Reviewer created')
            ->body("{$user->name} can review {$project->name}.")
            ->success()
            ->send();

        return back();
    }
}
