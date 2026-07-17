<?php

namespace App\Pages;

use App\Tables\UsersTable;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;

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
            UsersTable::make(),
        ];
    }
}
