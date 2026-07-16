<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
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
    public function show(User $user): Response
    {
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

        return redirect()->route('oriel-users');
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

        return redirect()->route('oriel-users');
    }
}
