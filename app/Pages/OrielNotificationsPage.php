<?php

namespace App\Pages;

use App\Support\DemoNotifiable;
use App\Tables\NotificationsTable;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The database-notifications reader (ADR-0035 N5, as built in the amendment).
 *
 * A Page rather than a Resource: there is nothing here to create and nothing to
 * edit, so a Resource's List/Create/Edit machinery would sit unused. Clicking a
 * row does nothing at all, and that is a decision rather than an omission: an
 * Oriel notification payload carries no url (the actions that could carry one
 * are refused on a database notification), so there is nowhere for a row to go,
 * and marking a notification read by looking at it makes reading destructive by
 * accident.
 */
class OrielNotificationsPage extends Page
{
    protected static ?string $title = 'Notifications';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Your notifications')
                ->description('Stored with sendToDatabase() on Laravel\'s own notifications table. The reader below is composed from a Table, a ternary filter, a bulk action, and a toolbar action: Oriel ships no bell and no reader chrome of its own.')
                ->schema([
                    // Loud, on the page itself, per DB3. A reader who copies this
                    // screen into a real application has to see the shortcut.
                    Text::make(sprintf(
                        'Demo shortcut: this playground has no login, so every notification below belongs to the fixed demo account %s. A real application resolves auth()->user() and scopes the reader query to it.',
                        DemoNotifiable::EMAIL,
                    )),
                    NotificationsTable::make(),
                ]),
        ];
    }

    /**
     * The unread count is a page prop (N5), derived on the server from the same
     * scoped relation the table reads, so it can never disagree with the rows.
     *
     * @return array<string, mixed>
     */
    protected function extraProps(): array
    {
        return ['unreadCount' => NotificationsTable::query()->whereNull('read_at')->count()];
    }
}
