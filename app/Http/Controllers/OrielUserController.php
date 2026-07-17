<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Effects\Effect;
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

        return Inertia::render('OrielUsers', ['envelope' => $envelope]);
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
     * The "Edit" modal action target (ADR-0018 D5). It validates, mutates, then
     * flashes a success notification and a closeModal effect and redirects back.
     * A validation failure takes Laravel's ordinary redirect-back-with-errors
     * path and flashes no effect, so the modal stays open with its errors. The
     * redirect back refreshes the table props, so the edited row shows the new
     * value by construction, with no dedicated refresh effect.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2'],
            'email' => ['required', 'email'],
            'role' => ['required', 'in:admin,member'],
        ]);

        $user->update($data);

        Notification::make()
            ->title($user->name.' was updated')
            ->success()
            ->send();

        Effect::closeModal()->send();

        return back();
    }
}
