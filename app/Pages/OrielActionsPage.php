<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Text;

class OrielActionsPage extends Page
{
    protected static ?string $title = 'Oriel Actions';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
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
                    Text::make('A three-step modal chain (ADR-0018 effects): finishing each modal flashes an open-modal effect that presents the next, so the chain has no fixed depth.'),
                    Action::make('Start the three-step setup')
                        ->action(route('oriel-actions.chain.start', absolute: false)),
                ]),
        ];
    }
}
