<?php

namespace App\Resources\Pages;

use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The users index page, repointed from getPages(): the generic ListRecords
 * content is reshaped to keep the demo chrome the hand-built page carried
 * (the "Users" heading under the "Oriel Users" title, and the collapsed
 * about-section whose client-only open state the browser suite proves
 * survives a table interaction's partial reload, ADR-0028 L5). The table
 * itself comes through the same getTable() accessor the bulk routes use.
 */
class ListUsers extends ListRecords
{
    protected static ?string $title = 'Oriel Users';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $resource = $this->resource($this->request());

        return [
            Heading::make('Users')->level(1),
            // persistCollapsed() (ADR-0032 P1) with an explicit key(), so the
            // stored preference survives a reword of the heading rather than
            // being silently forgotten.
            Section::make('About this table')
                ->key('users-about')
                ->description('What this demo exercises')
                ->collapsed()
                ->persistCollapsed()
                ->schema([
                    Text::make('Sorting, searching, filters, selection, and the column manager, all driven by the wire envelope.'),
                ])
                ->footer([
                    Text::make('Your open or closed choice here is remembered across visits.'),
                ]),
            $resource::getTable(),
        ];
    }
}
