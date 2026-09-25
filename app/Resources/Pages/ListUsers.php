<?php

namespace App\Resources\Pages;

use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The users index page. The generic ListRecords content is reshaped to keep the demo chrome (the
 * Users heading under the Oriel Users title, and the collapsed about-section whose client-only
 * open state survives a table interaction's partial reload). The table comes through the
 * getTable() accessor the bulk routes use.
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
            // persistCollapsed() with an explicit key(), so the stored preference survives a
            // reworded heading.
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
