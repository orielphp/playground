<?php

namespace App\Pages;

use App\Support\DemoNotifiable;
use App\Tables\NotificationsTable;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The database-notifications reader. A Page rather than a Resource: nothing here is created or
 * edited. A row click does nothing: a database notification carries no url (the actions that could
 * are refused on one), and marking read on sight would make reading destructive.
 */
class OrielNotificationsPage extends Page
{
    protected static ?string $title = 'Notifications';

    protected static ?string $navigationIcon = 'bell';

    protected static ?string $navigationGroup = 'Work';

    protected static ?int $navigationSort = 12;

    protected static ?string $navigationBadgeTooltip = 'Unread notifications';

    public static function getNavigationBadge(): ?string
    {
        $unread = NotificationsTable::query()->whereNull('read_at')->count();

        return $unread > 0 ? (string) $unread : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Your notifications')
                ->description('Stored with sendToDatabase() on Laravel\'s own notifications table. The reader below is composed from a Table, a ternary filter, a bulk action, and a toolbar action: Oriel ships no bell and no reader chrome of its own.')
                ->schema([
                    // On the page itself, loudly: a reader copying this screen into a real
                    // application has to see the shortcut.
                    Text::make(sprintf(
                        'Demo shortcut: this playground has no login, so every notification below belongs to the fixed demo account %s. A real application resolves auth()->user() and scopes the reader query to it.',
                        DemoNotifiable::EMAIL,
                    )),
                    NotificationsTable::make(),
                ]),
        ];
    }

    /**
     * The unread count, derived on the server from the scoped relation the table reads, so it
     * cannot disagree with the rows.
     *
     * @return array<string, mixed>
     */
    protected function extraProps(): array
    {
        return ['unreadCount' => NotificationsTable::query()->whereNull('read_at')->count()];
    }
}
