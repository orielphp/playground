<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Heading;

/**
 * The vendored part the right to left browser test measures that no other page draws: a button group. Not in the navigation.
 */
class OrielRtlPartsPage extends Page
{
    protected static ?string $title = 'Oriel RTL Parts';

    protected static ?string $navigationLabel = 'RTL parts';

    protected static bool $shouldRegisterNavigation = false;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Right to left parts')->level(1),

            ActionGroup::make([
                Action::make('Edit')->url('/oriel-rtl-parts')->color('gray'),
                Action::make('Duplicate')->url('/oriel-rtl-parts')->color('gray'),
                Action::make('Archive')->url('/oriel-rtl-parts')->color('gray'),
            ])
                ->label('Post actions')
                ->buttonGroup(),
        ];
    }
}
