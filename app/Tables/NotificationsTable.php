<?php

namespace App\Tables;

use App\Models\User;
use App\Support\DemoNotifiable;
use App\Support\RequestMemo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\Layout\Grid;
use Oriel\Oriel\Schema\Columns\Layout\Panel;
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\TernaryFilter;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * The database-notifications reader, composed from existing builders: a Table over the
 * notifiable's own relation, a ternary filter on read state, mark-as-read as a bulk action and
 * mark-all as a toolbar action. No new node type, panel chrome or bell.
 *
 * A shared factory, because the mark-as-read route must re-resolve a `mode=all` selection through
 * the same table definition the page rendered, or the client decides which rows a bulk action
 * touches.
 */
final class NotificationsTable
{
    /**
     * The security boundary. Every read starts from the notifiable's own relation, never
     * `DatabaseNotification::query()`, so no filter, sort or bulk resolution can widen it past one
     * recipient.
     *
     * `data->format` scopes to Oriel's own rows, as Filament's reader scopes on its marker: the
     * `notifications` table holds every notification an application sends, and a queued mail
     * receipt has no title. The arrow form compiles to json_extract in SQLite and MySQL.
     *
     * @return Builder<DatabaseNotification>
     */
    public static function query(): Builder
    {
        // An empty database has no notifiable. An unsaved User keeps the one code path through the
        // relation: its morph constraint binds a null key, so the query matches nothing, where a
        // second branch could drift out of scope. The relation's own ->latest() stays; the table
        // owns its ordering.
        return (DemoNotifiable::current() ?? new User)
            ->notifications()
            ->getQuery()
            ->where('data->format', Notification::FORMAT);
    }

    /** The demo account's unread count, counted once a request for the sidebar badge, the bell and the reader. */
    public static function unreadCount(): int
    {
        return RequestMemo::remember(self::class.'::unread', fn (): int => self::query()->whereNull('read_at')->count());
    }

    public static function make(): Table
    {
        return Table::make('notifications')
            // The search chrome, on the one searchable table whose search no browser test types
            // into, so the timing levers do not change an existing assertion. searchOnBlur()
            // replaces the wait: typing navigates nothing, and the term commits on blur or Enter.
            // searchDebounce() is declared too, so the wire carries both and the renderer's
            // precedence is under test.
            ->searchPlaceholder('Find a notification')
            ->searchDebounce(900)
            ->searchOnBlur()
            ->emptyStateIcon('inbox')
            ->query(self::query())
            // Unread first, newest throughout. nullness() ranks rows by whether read_at is null
            // and orders by nothing else, so the created_at desc behind it reaches every row, not
            // only ties. `column('read_at')->nullsFirst()` would not do this: it still orders by
            // the value, so created_at would only break ties among read rows. A header click takes
            // the primary slot and keeps the created_at pair behind it.
            ->defaultSort([SortExpression::nullness('read_at'), 'created_at' => 'desc'])
            // The row anchor. The detail page resolves the id back through self::query(), so this
            // link cannot reach another notifiable's row. Opening a notification does not mark it
            // read.
            ->recordUrl(fn (DatabaseNotification $record): string => route('oriel-notifications.show', $record, absolute: false))
            ->recordTitle(fn (DatabaseNotification $record): ?string => is_string($record->data['title'] ?? null) ? $record->data['title'] : null)
            // Columns-layout mode, the inbox case: a title over its detail on the left, state and
            // timestamp trailing right, stacking on a narrow screen. The cost is visible: no
            // header row, no column manager, and the sort control below the toolbar.
            ->columns([
                Split::make([
                    // The payload columns. Laravel casts `data` to array, so these dot paths
                    // resolve inside a container as outside one, and title is searchable because
                    // the path's head is a JSON cast (the query reaches json_extract).
                    //
                    // This Stack holds the anchor: the row link lands on data.title, the first
                    // eligible text child; the badges are eligible too, but text wins.
                    Stack::make([
                        TextColumn::make('data.title')->label('Notification')->searchable(),
                        TextColumn::make('data.body')->label('Detail')->limit(60),
                    ])->space(1),
                    Stack::make([
                        // Read state off the real column, so it sorts and filters in SQL.
                        TextColumn::make('read_at')
                            ->label('Read')
                            ->badge()
                            // Only unread earns a colour: a green Read beside a green Success
                            // would put two unrelated signals in one hue, so read goes gray and
                            // the amber unread badge stands out.
                            ->color(fn (mixed $state): string => $state === null ? 'warning' : 'gray')
                            ->formatStateUsing(fn (mixed $state): string => $state === null ? 'Unread' : 'Read')
                            ->sortable(),
                        TextColumn::make('created_at')
                            ->label('Received')
                            ->formatStateUsing(fn (CarbonInterface $state): string => $state->diffForHumans())
                            ->sortable(),
                    ])
                        // The trailing block keeps its natural width so the
                        // title block takes the slack, which is what grow() is
                        // for and the reason it defaults the other way.
                        ->alignEnd()
                        ->space(1)
                        ->grow(false),
                ])->from('sm'),
                // The detail block, disclosed rather than always on: the least scanned things in
                // the row. One collapsible container per table is v5's limit. The reference shares
                // the panel with the status because a status may be null, and a status-only panel
                // would disclose an empty box; every row has an id.
                Panel::make([
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        TextColumn::make('data.status')
                            ->label('Status')
                            // Inventing a word for a missing status, or drawing an empty pill,
                            // would both be worse than no badge.
                            ->badge(fn (?string $state): bool => $state !== null)
                            ->color(fn (?string $state): string => $state ?? 'gray')
                            ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : ucfirst($state)),
                        // The row's id, not a second created_at: a row is a map keyed by column,
                        // so a duplicate key would replace the other, and the core refuses it in a
                        // layout tree.
                        TextColumn::make('id')
                            ->label('Reference')
                            ->formatStateUsing(fn (string $state): string => 'Reference '.$state),
                    ]),
                ])->collapsed(),
            ])
            ->filters([
                // v5's nullable ternary, over the column Laravel defines "unread" by (read_at IS
                // NULL).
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
            // This table declines the cross-page offer, so the banner never proposes "Select all
            // :total" and a selection is only the rows the reader sees. Acting on every unread
            // notification is the Mark all as read action's job.
            ->selectCurrentPageOnly()
            ->toolbarActions([
                // Mark-all is a plain toolbar action: it needs no selection,
                // because "all unread" is a server-side set, not a client one.
                Action::make('Mark all as read')
                    ->action(route('oriel-notifications.read-all', absolute: false))
                    ->color('gray'),
                // Mark-as-read, the bulk action: it appears once a row is selected and posts the
                // selection envelope.
                BulkAction::make('Mark as read')
                    ->action(route('oriel-notifications.read', absolute: false))
                    // The acted-on rows are read now, so keeping them selected would offer to
                    // re-read them. Oriel clears on success only, so a failure leaves the
                    // selection to retry; v5 clears in a finally either way.
                    ->deselectRecordsAfterCompletion(),
            ]);
    }
}
