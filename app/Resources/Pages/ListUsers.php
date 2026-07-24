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
            Section::make('About this table')
                ->description('What this demo exercises')
                ->collapsed()
                ->schema([
                    Text::make('Sorting, searching, filters, selection, and the column manager, all driven by the wire envelope.'),
                ]),
            $resource::getTable(),
        ];
    }
}
