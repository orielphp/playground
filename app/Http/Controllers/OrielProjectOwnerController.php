<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Oriel\Oriel\Results\CreatedOption;
use Oriel\Oriel\Results\UpdatedOption;

/**
 * The page-level create-option demo: the project form's Owner select is searchable and async, and
 * the created pair still renders its label with no fetch, because the pair is the display
 * contract. The handler matches the team one: the channel does not care whether the asking select
 * was in a modal, on a page or in a wizard step.
 */
class OrielProjectOwnerController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2'],
            'email' => ['required', 'email', 'unique:users,email'],
        ]);

        $user = User::forceCreate([
            ...$data,
            'role' => 'member',
            'password' => Hash::make(Str::random(40)),
            'demo' => true,
        ]);

        CreatedOption::make($user->id, $user->name)->send();

        return back();
    }

    /** The edit modal's fill, read fresh on open: field values flat. */
    public function edit(Request $request, User $user): JsonResponse
    {
        abort_unless($user->isOpenTo($request->user()), 403);

        return new JsonResponse(['name' => $user->name, 'email' => $user->email]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isOpenTo($request->user()), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
        ]);

        $user->update($data);

        UpdatedOption::make($user->id, $user->name)->send();

        return back();
    }
}
