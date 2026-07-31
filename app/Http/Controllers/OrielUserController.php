<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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
        // The modal prefill fetch (ADR-0018 D3) asks for JSON: return the field
        // values it seeds the edit form with, reusing this one route for both
        // the prefill GET and the record detail. An ordinary Inertia visit or a
        // first load wants HTML, so it falls through to the detail page.
        if ($request->wantsJson()) {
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

        // ADR-0021: rendered through the shared OrielPage wire component now
        // that the listing page migrated off its own dedicated one; nothing
        // here is a Page subclass since this action needs the {user} route
        // model binding a Page::__invoke(Request) signature has no room for.
        return Inertia::render('OrielPage', ['envelope' => $envelope]);
    }

    /**
     * The "Send reminder" grouped row action target. A plain action inside the
     * kebab: it flashes a success notification and redirects, proving a grouped
     * action fires the same round trip as an inline one.
     */
    public function remind(User $user): RedirectResponse
    {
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
    public function deactivate(User $user): RedirectResponse
    {
        Notification::make()
            ->title($user->name.' was deactivated')
            ->body('This is a demo, so no change was saved.')
            ->warning()
            ->send();

        return back();
    }

    /**
     * The "Edit" modal action target (ADR-0018 amendment A1). It validates,
     * mutates, flashes a success notification, and redirects back. It sends no
     * closeModal effect: the client closes the modal on a successful submit by
     * default, and a validation failure takes Laravel's ordinary
     * redirect-back-with-errors path, which fires Inertia's onError, so the modal
     * stays open with its errors. The redirect back refreshes the table props, so
     * the edited row shows the new value by construction. This handler carries no
     * modal-specific code, so the same shape serves a page form or a dialog.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2'],
            'email' => ['required', 'email'],
            'role' => ['required', 'in:admin,member'],
            // The ADR-0031 security stance: the preloaded options never create
            // trust; a submitted team must exist.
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
     * The "New user" toolbar action target (ADR-0019 D1): a modal-mode create
     * form. It validates, creates the user, flashes a success notification, and
     * redirects back, so the new row shows behind the modal the client closes on
     * success (ADR-0018 amendment A1). Like update() it sends no closeModal effect
     * and carries no modal-specific code.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2'],
            'email' => ['required', 'email', 'unique:users,email'],
            'role' => ['required', 'in:admin,member'],
        ]);

        $user = User::create([
            ...$data,
            'password' => Hash::make(Str::random(40)),
        ]);

        Notification::make()
            ->title($user->name.' was created')
            ->success()
            ->send();

        return back();
    }

    /**
     * The "Deactivate selected" bulk action target (ADR-0019 D3/D7, ADR-0022
     * D2/D4/D5). It never trusts the client. In explicit mode every submitted key
     * must identify a real user (existence is the security pin) and the count is
     * the validated key count. In all mode the client sends no keys, only the
     * exclude list and the table's query string on the URL; the route re-resolves
     * the matching set through the shared UserResource::getTable() accessor, subtracts the
     * exclude list, and derives the count from that fresh resolution, never from
     * any client-sent total (ADR-0022 D4 count honesty). A non-whitelisted filter
     * parameter or an undeclared option value on the ride-along is ignored by the
     * resolution, and the exclude keys are trusted as a whereKeyNot that can only
     * shrink the set, so they need no existence check (ADR-0022 D5, D7). This demo
     * saves no change; it flashes a warning carrying the count and redirects back,
     * and the selection persists across the redirect (ADR-0019 D2).
     */
    public function deactivateBulk(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['required_if:mode,explicit', 'prohibited_if:mode,all', 'array', 'min:1'],
            'records.*' => ['string', 'exists:users,id'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        $count = $validated['mode'] === 'all'
            ? $this->matchingCount($request, $validated['deselected'] ?? [])
            : count($validated['records']);

        Notification::make()
            ->title($count.' users deactivated')
            ->body('This is a demo, so no change was saved.')
            ->warning()
            ->send();

        return back();
    }

    /**
     * The "Change role" bulk FORM action target (ADR-0026 D2). The submitted
     * `role` field arrives merged with the same selection envelope the deactivate
     * route validates, in one request body, so it validates alongside mode,
     * records, and deselected. It applies the same never-trust-the-client
     * resolution: explicit mode updates the validated keys, all mode re-resolves
     * the matching set through the shared table accessor, subtracts the exclude list,
     * and derives the count from that fresh resolution. Unlike the deactivate
     * demo it persists the change, so the new role shows on the table the client
     * reveals behind the closed modal; the selection persists across the redirect
     * (ADR-0019 D2). An invalid role redirects back with errors, which fires the
     * client onError and keeps the modal open (ADR-0018).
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

        if ($validated['mode'] === 'all') {
            // Through matchingKeys() rather than filteredQuery(), because this
            // table declares a selectability predicate and a PHP closure cannot
            // ride a builder: the builder would have resolved the workspace owner
            // the table renders no checkbox for. This route did exactly that
            // until the ADR-0040 amendment made filteredQuery() refuse, which is
            // the whole argument for the guard: the hazard was documented, the
            // docs were read, and the wrong call shipped anyway.
            $keys = array_diff(
                UserResource::getTable()->matchingKeys($request),
                $validated['deselected'] ?? [],
            );

            $count = count($keys);
            User::whereKey($keys)->update(['role' => $role]);
        } else {
            $count = count($validated['records']);
            User::whereKey($validated['records'])->update(['role' => $role]);
        }

        // The reconciliation recipe (ADR-0026 D4): one call beside the work the
        // handler already did, and AFTER it, because it resolves against the
        // state the action left behind. This route is the demo that shows why
        // filters gate survival. Change the role of selected members while the
        // table is filtered to members and every one of them leaves the
        // matching set, so the selection empties rather than sitting there
        // counting rows the reader can no longer see, which is the exact
        // wrinkle ADR-0026 D4 recorded and deferred.
        UserResource::getTable()->reconcileSelection($request);

        Notification::make()
            ->title($count.' users updated to '.$role)
            ->success()
            ->send();

        return back();
    }

    /**
     * The ADR-0050 D1/D2 prefill read for the bulk "Change role" form.
     *
     * The client sends the ADR-0022 D5 envelope in the QUERY STRING (mode plus
     * either records[] or deselected[]) alongside the table's own search and
     * filter parameters, so `selectedKeys()` resolves exactly the rows the reader
     * selected while looking at exactly the rows they were looking at. It is one
     * call for both modes, and it re-resolves rather than trusting the list.
     *
     * D2's contract is the two-line answer below. Oriel merges nothing: when the
     * selected users share a role that value is worth showing, so the key is
     * returned; when they disagree there is no honest value to show, so the key
     * is OMITTED and the Select opens on its own (empty) default. Returning a
     * guess for the majority would put a value in front of the reader that is
     * wrong for the rest of their selection, with nothing saying so.
     */
    public function changeRoleBulkPrefill(Request $request): JsonResponse
    {
        $roles = User::whereKey(UserResource::getTable()->selectedKeys($request))
            ->distinct()
            ->pluck('role');

        return response()->json($roles->count() === 1 ? ['role' => $roles->first()] : []);
    }

    /**
     * The count of users matching the table's current search and filters, minus
     * the exclude list (ADR-0022). Resolved fresh from the resource's shared table accessor,
     * so a non-whitelisted filter parameter on the ride-along is ignored and the
     * count never trusts a client total. A real deactivation would chunkById over
     * this same builder instead of counting; this demo only reports the number.
     *
     * @param  list<string>  $deselected
     */
    private function matchingCount(Request $request, array $deselected): int
    {
        // Resolved through matchingKeys() rather than filteredQuery() since
        // ADR-0040 S2. The table declares checkIfRecordIsSelectableUsing(), and
        // a PHP predicate cannot ride an Eloquent builder, so filteredQuery()
        // deliberately does not know about it and would have counted the
        // workspace owner into a "select all" the reader could never have made.
        // matchingKeys() applies the same predicate the row serializer applied,
        // which is what makes render equal resolution here.
        $keys = array_diff(
            UserResource::getTable()->matchingKeys($request),
            array_map(strval(...), $deselected),
        );

        return count($keys);
    }
}
