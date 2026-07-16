<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Envelope;

class OrielActionsController extends Controller
{
    public function show(Request $request): Response
    {
        $envelope = Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Card::make()
                        ->header([
                            Heading::make('Actions')->level(1),
                        ])
                        ->schema([
                            Text::make('Trigger a server action. Each button posts to a route that flashes a notification and redirects back.'),
                            Action::make('Send test notification')
                                ->action(route('oriel-actions.notify', absolute: false)),
                            Action::make('Send info notification')
                                ->action(route('oriel-actions.info', absolute: false))
                                ->color('success'),
                            Action::make('Reset demo data')
                                ->action(route('oriel-actions.reset', absolute: false))
                                ->color('danger')
                                ->requiresConfirmation()
                                ->modalHeading('Reset demo data?')
                                ->modalDescription('This permanently clears the demo records and cannot be undone.')
                                ->modalSubmitActionLabel('Reset')
                                ->modalCancelActionLabel('Keep data')
                                // ADR-0017 D3 demo: a page-level visible() closure, read at
                                // serialization, omits this action's entire node when false.
                                ->visible(fn () => config('playground.enable_reset_demo_data')),
                            Text::make('The same actions collect behind one trigger off a table, proving a group is not tied to a row.'),
                            ActionGroup::make([
                                Action::make('Send test notification')
                                    ->action(route('oriel-actions.notify', absolute: false)),
                                ActionGroup::make([
                                    Action::make('Reset demo data')
                                        ->action(route('oriel-actions.reset', absolute: false))
                                        ->color('danger')
                                        ->requiresConfirmation()
                                        ->modalHeading('Reset demo data?')
                                        ->modalDescription('This permanently clears the demo records and cannot be undone.')
                                        ->modalSubmitActionLabel('Reset')
                                        ->modalCancelActionLabel('Keep data'),
                                ])->label('Danger zone'),
                            ])->label('More actions'),
                        ]),
                ]),
        );

        return Inertia::render('OrielActions', [
            'envelope' => $envelope,
        ]);
    }

    public function notify(Request $request): RedirectResponse
    {
        Notification::make()
            ->title('Test notification sent')
            ->body('This is a demo notification raised by an action.')
            ->success()
            ->send();

        return back();
    }

    public function info(Request $request): RedirectResponse
    {
        Notification::make()
            ->title('Heads up')
            ->body('This is an informational notification raised by a success-colored action.')
            ->info()
            ->send();

        return back();
    }

    public function reset(Request $request): RedirectResponse
    {
        // A demo action: there are no real records to clear, so this only
        // proves the confirm to POST to flash to redirect round trip.
        Notification::make()
            ->title('Demo data reset')
            ->body('The demo records have been restored to their defaults.')
            ->warning()
            ->send();

        return back();
    }
}
