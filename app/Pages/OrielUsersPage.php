<?php

namespace App\Pages;

use App\Tables\UsersTable;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

class OrielUsersPage extends Page
{
    protected static ?string $title = 'Oriel Users';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        // The table definition is shared with the bulk route through a plain
        // factory (ADR-0022 D2), so the page that renders it and the route that
        // re-resolves "select all matching" cannot drift.
        return [
            Heading::make('Users')->level(1),
            // A collapsed sibling section (ADR-0028 L5): its open state is
            // client-only, so the browser suite proves it survives a table
            // interaction's partial reload on this same page.
            Section::make('About this table')
                ->description('What this demo exercises')
                ->collapsed()
                ->schema([
                    Text::make('Sorting, searching, filters, selection, and the column manager, all driven by the wire envelope.'),
                ]),
            UsersTable::make(),
        ];
    }
}
