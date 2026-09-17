<?php

namespace App\Tables;

use App\Models\User;
use App\Support\DemoNotifiable;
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
        // The relation's own ->latest() is handed over untouched (ADR-0038 Q1).
        // It used to be stripped with reorder(), because the table appended its
        // orderBy and a base ORDER BY demoted the reader's sort to a tiebreaker
        // that never broke a tie. The table owns its ordering now, so the
        // workaround is gone and this reads as the relation Laravel gives.
        return (DemoNotifiable::current() ?? new User)
            ->notifications()
            ->getQuery()
            ->where('data->format', Notification::FORMAT);
    }

    public static function make(): Table
    {
        return Table::make('notifications')
            // ADR-0082: the search chrome, demoed here because this is the one
            // searchable table in the playground whose search no browser test
            // types into, so the timing levers can be exercised without
            // changing what an existing assertion measures.
            //
            // searchOnBlur() replaces the wait rather than shortening it: with
            // it on, typing navigates nothing and the term commits when the box
            // loses focus or takes an Enter. searchDebounce() is still declared
            // beside it so the wire carries both and the renderer's precedence
            // is the thing under test rather than an unexercised branch.
            ->searchPlaceholder('Find a notification')
            ->searchDebounce(900)
            ->searchOnBlur()
            ->emptyStateIcon('inbox')
            ->query(self::query())
            // UNREAD FIRST, NEWEST THROUGHOUT. What an inbox wants most, and
            // what the table could not say until ADR-0045. nullness() ranks the
            // rows by whether read_at is null and orders by NOTHING else, so the
            // created_at desc behind it reaches every row rather than only the
            // rows that tie.
            //
            // The ADR-0038 version of this line was
            // `defaultSort(['read_at' => 'asc', 'created_at' => 'desc'])`, and
            // its comment had to record what it could not say: a tiebreaker
            // breaks a TIE, so created_at reached the unread pile (all null on
            // read_at) and never the read one (all distinct), which listed read
            // rows by when they were READ rather than by when they arrived.
            //
            // `column('read_at')->nullsFirst()` would NOT fix that, which is the
            // thing worth knowing here: it still orders by the value behind the
            // rank, so read_at stays total on the read group and created_at is
            // back to breaking ties. Building this demo is what separated the
            // two members.
            //
            // A reader clicking a header takes the primary slot and keeps the
            // created_at pair behind it, so sorting by read state descending
            // still lists the newest first inside each group.
            ->defaultSort([SortExpression::nullness('read_at'), 'created_at' => 'desc'])
            // ADR-0034 L1: the row anchor. The detail page resolves the id back
            // through self::query(), so this link cannot reach another
            // notifiable's row any more than the table can. Opening a
            // notification does NOT mark it read: the two write paths are still
            // the bulk action and the toolbar action, and nothing else.
            ->recordUrl(fn (DatabaseNotification $record): string => route('oriel-notifications.show', $record, absolute: false))
            // COLUMNS-LAYOUT MODE (ADR-0034 L1). An inbox is the case the mode
            // exists for: a title over its detail on the left, the state and
            // the timestamp trailing right, reflowing to stacked on a narrow
            // screen. What it costs is real and visible here: no header row, no
            // column manager, and the sort control below the toolbar instead of
            // in a header that no longer exists.
            ->columns([
                Split::make([
                    // The payload columns. `data` is cast to array by Laravel's
                    // own DatabaseNotification model, so these dot paths resolve
                    // for display INSIDE a container exactly as they do outside
                    // one, and title is searchable because the head of the path
                    // is a JSON cast: the query compiles to data->title and
                    // reaches json_extract (ADR-0035 amendment, DB2).
                    //
                    // This Stack also holds the anchor. The row link descends to
                    // data.title as the first eligible TEXT child; the badges
                    // beside it are eligible too but text wins, which is the
                    // ADR-0033 rule unchanged by nesting.
                    Stack::make([
                        TextColumn::make('data.title')->label('Notification')->searchable(),
                        TextColumn::make('data.body')->label('Detail')->limit(60),
                    ])->space(1),
                    Stack::make([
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
                        // The trailing block keeps its natural width so the
                        // title block takes the slack, which is what grow() is
                        // for and the reason it defaults the other way.
                        ->alignEnd()
                        ->space(1)
                        ->grow(false),
                ])->from('sm'),
                // The detail block, disclosed rather than always on: the least
                // scanned things in the row. One collapsible container per
                // table is v5's own limit.
                //
                // The reference shares the panel with the status, and that
                // pairing is load bearing rather than decorative. A status is
                // legitimately null (the per-record badge closure below draws
                // nothing for it, ADR-0024 D4), so a status-only panel disclosed
                // an EMPTY bordered box on any row without one — caught in the
                // visual review, and it read as broken rather than as "no
                // status". Every row has an id, so the panel always has
                // something in it now.
                Panel::make([
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        TextColumn::make('data.status')
                            ->label('Status')
                            // Inventing a word for the absence of a status was
                            // worse, and an empty pill with nothing in it was
                            // worse still, which is what dropping the word alone
                            // produced.
                            ->badge(fn (?string $state): bool => $state !== null)
                            ->color(fn (?string $state): string => $state ?? 'gray')
                            ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : ucfirst($state)),
                        // The row's own id, not a second created_at: a row is a
                        // map keyed by column, so declaring created_at twice
                        // would have one silently replace the other, and the
                        // core now refuses exactly that in a layout tree.
                        TextColumn::make('id')
                            ->label('Reference')
                            ->formatStateUsing(fn (string $state): string => 'Reference '.$state),
                    ]),
                ])->collapsed(),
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
            // ADR-0040 T2: this table declines the cross-page offer, so the
            // banner never proposes "Select all :total" and a selection is only
            // ever the rows the reader can see. A notification list is where
            // that reads right: acting on every unread notification is what the
            // plain "Mark all as read" action below is for, and it says so.
            ->selectCurrentPageOnly()
            ->toolbarActions([
                // Mark-all is a plain toolbar action: it needs no selection,
                // because "all unread" is a server-side set, not a client one.
                Action::make('Mark all as read')
                    ->action(route('oriel-notifications.read-all', absolute: false))
                    ->color('gray'),
                // Mark-as-read is the bulk action N5 named. It appears once a row
                // is selected and posts the selection envelope (ADR-0019 D3).
                BulkAction::make('Mark as read')
                    ->action(route('oriel-notifications.read', absolute: false))
                    // ADR-0040 T2: the acted-on rows are read now, so holding
                    // them selected would offer to re-read them. Oriel clears on
                    // SUCCESS only, so a failure leaves the selection to retry
                    // with; v5 clears in a finally either way.
                    ->deselectRecordsAfterCompletion(),
            ]);
    }
}
