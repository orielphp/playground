<?php

namespace App\Tables;

use App\Models\User;
use App\Support\DemoNotifiable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

/**
 * The documented database-notifications reader (ADR-0035 N5), composed entirely
 * from builders that already existed: a Table over the notifiable's own
 * relation, a ternary filter on read state, mark-as-read as a bulk action, and
 * mark-all as a toolbar action. Oriel invents no node type, no panel chrome, and
 * no bell for any of it.
 *
 * A shared factory rather than a method on the page, for the ADR-0022 reason:
 * the mark-as-read route must re-resolve a `mode=all` selection through the very
 * same table definition the page rendered, or the client gets to decide which
 * rows a bulk action touches.
 */
final class NotificationsTable
{
    /**
     * THE SECURITY BOUNDARY. Every read starts from the notifiable's own
     * relation, never from `DatabaseNotification::query()`, so no filter, sort,
     * or bulk resolution can widen it past one recipient.
     *
     * `data->format` scopes to Oriel's own rows, exactly as Filament's reader
     * scopes on its own marker: the `notifications` table is shared by every
     * notification an application sends, and a queued mail receipt has no title
     * to show. This is the dot-path arrow form Laravel's grammar compiles to
     * json_extract in both SQLite and MySQL.
     *
     * @return Builder<DatabaseNotification>
     */
    public static function query(): Builder
    {
        // An empty database (a fresh migrate, a test that creates no user) has
        // no notifiable. An unsaved User keeps the ONE code path through the
        // relation: its morph constraint binds a null key, so the query matches
        // nothing, where a second branch could drift out of scope.
        //
        // reorder() drops the ->latest() Laravel's notifications() relation
        // applies. A base query carrying an ORDER BY would make the table's own
        // sort a no-op tiebreaker, because serializeQuery appends its orderBy
        // rather than replacing one; every other table here hands over an
        // unordered builder for the same reason.
        return (DemoNotifiable::current() ?? new User)
            ->notifications()
            ->getQuery()
            ->reorder()
            ->where('data->format', Notification::FORMAT);
    }

    public static function make(): Table
    {
        return Table::make('notifications')
            ->query(self::query())
            // Unread first, and it is an ordinary sort rather than a trick:
            // read_at is NULL for an unread row, and NULL sorts lowest ascending
            // in both SQLite and MySQL. A reader can still sort the other way.
            ->defaultSort('read_at', 'asc')
            ->columns([
                // The payload columns. `data` is cast to array by Laravel's own
                // DatabaseNotification model, so these dot paths resolve for
                // display, and title is searchable because the head of the path
                // is a JSON cast: the query compiles to data->title and reaches
                // json_extract (ADR-0035 amendment, DB2).
                TextColumn::make('data.title')->label('Notification')->searchable(),
                TextColumn::make('data.body')->label('Detail')->limit(60),
                TextColumn::make('data.status')
                    ->label('Status')
                    // A notification with no status gets an empty cell: no
                    // badge (the per-record badge closure, ADR-0024 D4) and no
                    // text. Inventing a word for the absence of a status was
                    // worse, and an empty pill with nothing in it was worse
                    // still, which is what dropping the word alone produced.
                    ->badge(fn (?string $state): bool => $state !== null)
                    ->color(fn (?string $state): string => $state ?? 'gray')
                    ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : ucfirst($state)),
                // Read state off the real column, so it sorts and filters in SQL.
                TextColumn::make('read_at')
                    ->label('Read')
                    ->badge()
                    // Unread is the only state worth a colour. A green "Read"
                    // beside a green "Success" put two unrelated signals in the
                    // same hue and made the row hard to scan, so read goes gray
                    // and the amber unread badge is the one thing that pops.
                    ->color(fn (mixed $state): string => $state === null ? 'warning' : 'gray')
                    ->formatStateUsing(fn (mixed $state): string => $state === null ? 'Unread' : 'Read')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Received')
                    ->formatStateUsing(fn (mixed $state): string => $state->diffForHumans())
                    ->sortable(),
            ])
            ->filters([
                // ADR-0030: the v5 nullable ternary, over the column Laravel
                // itself defines "unread" as (read_at IS NULL).
                TernaryFilter::make('read')
                    ->label('Read state')
                    ->attribute('read_at')
                    ->nullable()
                    // Distinct from the row badges' own "Read" / "Unread", so
                    // the option text names exactly one thing on the page.
                    ->trueLabel('Already read')
                    ->falseLabel('Still unread')
                    ->placeholder('All notifications'),
            ])
            ->toolbarActions([
                // Mark-all is a plain toolbar action: it needs no selection,
                // because "all unread" is a server-side set, not a client one.
                Action::make('Mark all as read')
                    ->action(route('oriel-notifications.read-all', absolute: false))
                    ->color('gray'),
                // Mark-as-read is the bulk action N5 named. It appears once a row
                // is selected and posts the selection envelope (ADR-0019 D3).
                BulkAction::make('Mark as read')
                    ->action(route('oriel-notifications.read', absolute: false)),
            ]);
    }
}
