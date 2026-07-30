<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Oriel\Oriel\Results\CreatedOption;

/**
 * The page-level half of the ADR-0046 demo: the project form's Owner select is
 * SEARCHABLE and async (its options come from the resource options route), and
 * the created pair still renders its label with no fetch, because the pair is
 * itself the ADR-0031 D5 display contract.
 *
 * The handler is identical in shape to the team one, which is the property
 * worth showing: the channel does not care whether the select that asked was in
 * a modal, on a page, or inside a wizard step.
 */
class OrielProjectOwnerController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2'],
            'email' => ['required', 'email', 'unique:users,email'],
        ]);

        $user = User::create([
            ...$data,
            'role' => 'member',
            'password' => Hash::make(Str::random(40)),
        ]);

        CreatedOption::make($user->getKey(), $user->name)->send();

        return back();
    }
}
