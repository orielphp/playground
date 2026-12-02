<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Envelope;

class OrielUserController extends Controller
{
    /**
     * A minimal detail page the "View" row action navigates to, proving the
     * {key} placeholder reached a real, model-bound route.
     */
    public function show(Request $request, User $user): Response|JsonResponse
    {
        abort_unless($user->isOpenTo($request->user()), 403);

        // The modal prefill fetch asks for JSON: return the field values the edit form seeds from.
        // An ordinary visit wants HTML and falls through to the detail page.
        //
        // Authorized on its own: this GET reads the record while the PUT below writes it, so the
        // read asks UserPolicy its own question rather than inheriting the Edit action's answer.
        // Any application reusing one route this way owes the same second check.
        if ($request->wantsJson()) {
            Gate::authorize('prefill', $user);

            return response()->json([
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'team_id' => $user->team_id,
            ]);
        }

        $envelope = Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Heading::make($user->name)->level(1),
                    Text::make('Email: '.$user->email),
                    Text::make('Role: '.$user->role),
                    Action::make('Back to users')->url('/oriel-users'),
                ]),
        );

        // Rendered through the shared OrielPage component. Not a Page subclass, because this
        // action takes the {user} route model binding as a parameter; a Page reads a route
        // parameter through $this->request()->route() instead.
        return Inertia::render('OrielPage', ['envelope' => $envelope]);
    }

    /**
     * The "Send reminder" grouped row action target. A plain action inside the
     * kebab: it flashes a success notification and redirects, proving a grouped
     * action fires the same round trip as an inline one.
     */
    public function remind(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isOpenTo($request->user()), 403);

        Notification::make()
            ->title('Reminder sent to '.$user->name)
            ->body('This is a demo, so no email was sent.')
            ->success()
            ->send();

        return back();
    }

    /**
     * The "Deactivate" row action target. A demo action: it persists no change,
     * it only proves the confirm to POST to warning-toast to redirect round trip.
     */
    public function deactivate(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isOpenTo($request->user()), 403);

        Notification::make()
            ->title($user->name.' was deactivated')
            ->body('This is a demo, so no change was saved.')
            ->warning()
            ->send();

        return back();
    }

    /**
     * The Edit modal's target: validate, mutate, flash, redirect back. No closeModal effect: the
     * client closes the modal on success, and a validation failure takes Laravel's
     * redirect-back-with-errors path, which keeps the modal open with its errors. The same shape
     * serves a page form or a dialog.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isOpenTo($request->user()), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user)],
            'role' => ['required', 'in:admin,member'],
            // Preloaded options create no trust; a submitted team must exist.
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
        ]);

        $user->update($data);

        Notification::make()
            ->title($user->name.' was updated')
            ->success()
            ->send();

        return back();
    }

    /**
     * The New user toolbar action's target, a modal-mode create form: validate, create, flash,
     * redirect back, so the new row shows behind the modal the client closes. Like update() it
     * carries no modal-specific code.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2'],
            'email' => ['required', 'email', 'unique:users,email'],
            'role' => ['required', 'in:admin,member'],
        ]);

        $user = User::forceCreate([
            ...$data,
            'password' => Hash::make(Str::random(40)),
            'demo' => true,
        ]);

        Notification::make()
            ->title($user->name.' was created')
            ->success()
            ->send();

        return back();
    }

    /**
     * The Deactivate selected bulk action's target. It never trusts the client: in explicit mode
     * every key must identify a real user, and `selectedKeys()` covers both modes, re-resolving
     * the claimed keys or, in all mode, the matching set through UserResource::getTable() minus
     * the exclude list. The count therefore comes from a fresh resolution, never a client total.
     * Unknown filter parameters and option values are ignored, and exclude keys can only shrink
     * the set, so they need no existence check. The demo saves nothing; it flashes the count, and
     * the selection persists across the redirect.
     */
    public function deactivateBulk(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['required_if:mode,explicit', 'prohibited_if:mode,all', 'array', 'min:1'],
            'records.*' => ['string', 'exists:users,id'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        $count = count(UserResource::getTable()->selectedKeys($request));

        Notification::make()
            ->title($count.' users deactivated')
            ->body('This is a demo, so no change was saved.')
            ->warning()
            ->send();

        return back();
    }

    /**
     * The Change role bulk form's target. The `role` field arrives merged with the selection
     * envelope in one body, so it validates beside mode, records and deselected, with the same
     * never-trust resolution. It persists the change, so the new role shows behind the closed
     * modal, and the selection persists across the redirect. An invalid role redirects back with
     * errors and keeps the modal open.
     */
    public function changeRoleBulk(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'in:admin,member'],
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['required_if:mode,explicit', 'prohibited_if:mode,all', 'array', 'min:1'],
            'records.*' => ['string', 'exists:users,id'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        $role = $validated['role'];

        // One call for both modes. selectedKeys() resolves through matchingKeys() in all mode,
        // because this table declares a selectability predicate and a PHP closure cannot ride a
        // builder: a builder would include the workspace owner the table renders no checkbox for.
        $keys = UserResource::getTable()->selectedKeys($request);

        $count = count($keys);
        User::whereKey($keys)->update(['role' => $role]);

        // The reconciliation: one call after the work, because it resolves against the state the
        // action left. Changing the role of selected members while filtered to members moves every
        // one out of the matching set, so the selection empties rather than counting rows the
        // reader no longer sees.
        UserResource::getTable()->reconcileSelection($request);

        Notification::make()
            ->title($count.' users updated to '.$role)
            ->success()
            ->send();

        return back();
    }

    /**
     * The prefill read for the bulk Change role form. The client sends the selection envelope in
     * the query string beside the table's search and filter parameters, so `selectedKeys()`
     * resolves exactly the rows the reader selected, in one call for both modes.
     *
     * When the selected users share a role, the key is returned; when they disagree it is omitted
     * and the Select opens empty, because a majority guess would show a value that is wrong for
     * the rest of the selection.
     */
    public function changeRoleBulkPrefill(Request $request): JsonResponse
    {
        $roles = User::whereKey(UserResource::getTable()->selectedKeys($request))
            ->distinct()
            ->pluck('role');

        return response()->json($roles->count() === 1 ? ['role' => $roles->first()] : []);
    }
}
