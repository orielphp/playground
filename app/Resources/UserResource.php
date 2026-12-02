<?php

namespace App\Resources;

use App\Exports\UserExporter;
use App\Models\SavedView as AppSavedView;
use App\Models\Team;
use App\Models\User;
use App\Resources\Pages\ListUsers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\ExportBulkAction;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\SavedView as OrielSavedView;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

/**
 * The resources-with-modal-editing demo: getPages() keeps only the index, so routes() registers
 * one route and neither FormRequest is required. Every mutation is an app route in routes/web.php
 * (the edit and create modals, the bulk endpoints, the show page). The bulk routes re-resolve
 * select-all-matching through UserResource::getTable(), the definition the page renders.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'users';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    // A neutral badge: no colour. On users rather than projects, because the defer loading demo
    // proves its first response runs no projects query.
    public static function getNavigationBadge(): ?string
    {
        return (string) User::query()->where('demo', true)->count();
    }

    /**
     * Unused on an index-only resource: the edit and create forms are the
     * modal schemas declared on the table's actions below.
     */
    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        // The New user toolbar modal declares no prefill, so it opens instantly on its schema
        // defaults and fires no fetch.
        return $table
            // The demo people only: the accounts that can sign in are neither listed nor written here (decision D1).
            ->query(User::query()->where('demo', true))
            ->recordTitleAttribute('name')
            // Saved views: the application loads them from its own table, scoped to this reader
            // (their own plus everything shared), and hands the boundary's canonical payload
            // straight back without inspecting it.
            ->savedViews(self::savedViews())
            ->saveViewUsing(route('saved-views.store', absolute: false))
            ->deleteViewUsing(str_replace('__KEY__', '{key}', route('saved-views.destroy', ['key' => '__KEY__'], absolute: false)))
            // Anything but a literal `true` refuses, so a signed-out reader fails closed
            // structurally. Creating a view needs a signed-in reader and deleting one needs
            // ownership; the shared seeded view belongs to someone else on purpose, the refusal's
            // positive control.
            ->authorizeSavedViewsUsing(function (?User $viewer, ?OrielSavedView $configuration): bool {
                if ($viewer === null) {
                    return false;
                }

                if ($configuration === null) {
                    return true;
                }

                return AppSavedView::query()
                    ->whereKey($configuration->key())
                    ->where('user_id', $viewer->getKey())
                    ->exists();
            })
            // The header region, on the table with the most chrome. "New user" stays in the
            // toolbar; these two act on the table as a whole and read as the heading's own
            // controls. The group is here because neither item needs a selection.
            ->heading('Workspace members')
            ->description('Everyone who can sign in, with their role and status.')
            ->headerActions([
                Action::make('Invite member')
                    ->action(route('oriel-users.store'))
                    ->modalHeading('Invite a member')
                    ->modalSubmitActionLabel('Send invite')
                    ->schema([
                        TextInput::make('name')->label('Name')->required(),
                        TextInput::make('email')->label('Email')->required(),
                        Select::make('role')->label('Role')->options(['member' => 'Member', 'admin' => 'Admin']),
                    ]),
                // The header group takes the dropdown geometry. Its two items are links to
                // unrelated destinations, not a row of peer commands, so it stays a menu rather
                // than a button group.
                ActionGroup::make([
                    ExportAction::make()
                        ->label('Export CSV')
                        ->exporter(UserExporter::class)
                        // The trigger chrome, on the item a reader is most
                        // likely to want a count on before they click.
                        ->badge(fn (): int => User::query()->where('demo', true)->count())
                        ->badgeColor('info'),
                    Action::make('Billing')->url('/settings/profile'),
                ])
                    ->label('Workspace')
                    ->tooltip('Exports and billing')
                    ->dropdownPlacement('bottom-end')
                    ->dropdownWidth(Width::ExtraSmall)
                    ->dropdownMaxHeight('12rem')
                    ->dropdownOffset(8),
            ])
            // Column reordering: every column carries a header grip except those pinned with
            // fixed(); name stays sortable too, so its header shows both the sort control and the
            // grip.
            ->reorderableColumns()
            ->columns([
                // name, email, role and subscribed carry no label(): the header derives from the
                // key. name carries weight(), since the record's identity is what to read first,
                // and its own per-column search input beside the global term; with email's, a
                // reader narrows on both at once (each rides `column_search[<key>]`, AND-ed).
                //
                // width() is a verbatim CSS length on the header cell, and disabledClick() takes
                // this cell's click away. That moves the row's recordUrl() anchor to the first
                // column safe to wrap, `role` (`email` is copyable and `avatar` is not text),
                // rather than leaving the row unlinkable. A name selected to copy rather than
                // follow is the case the flag exists for.
                TextColumn::make('name')
                    ->sortable()
                    ->searchable(isIndividual: true)
                    ->weight('semibold')
                    ->width('14rem')
                    ->disabledClick(),
                // limit() truncates a long address in the cell while the full value stays on the
                // wire, so copyable() puts the whole address on the clipboard. The icon has its
                // own colour, and the copy trigger is a real button rather than v5's unfocusable
                // span. Its own individual search input pairs with name's.
                TextColumn::make('email')
                    ->searchable(isIndividual: true)
                    ->limit(30)
                    ->icon('mail')
                    ->iconColor('gray')
                    ->copyable()
                    ->copyMessage('Email address copied'),
                // role is a badge whose colour maps from the record, and toggleable hides it from
                // the column manager. isGlobal: false keeps it out of the global term (searching
                // "admin" there never matches it) while isIndividual: true gives it its own
                // `column_search[role]` input: the two gates are independent.
                TextColumn::make('role')
                    ->searchable(isGlobal: false, isIndividual: true)
                    ->badge()
                    ->color(fn (string $state): string => $state === 'admin' ? 'success' : 'gray')
                    ->toggleable(),
                // A boolean IconColumn, hidden by default; the column manager reveals it.
                IconColumn::make('subscribed')->toggleable(isToggledHiddenByDefault: true),
                // The author's own condition, beside `subscribed` so the two read against each
                // other: that one is toggleable, starting hidden and recoverable from the column
                // manager; this one is hidden, absent from the wire with no header, search, sort
                // or manager entry. The condition is a query parameter (`?internal=1`) because a
                // playground has no roles; a real application would ask the request's user.
                TextColumn::make('id')
                    ->label('Internal ID')
                    ->visible(fn (): bool => request()->boolean('internal')),
                // A circular avatar with the user's name as required alt text. fixed() pins it to
                // the start edge, so it renders first with no grip handle.
                ImageColumn::make('avatar')->circular()
                    ->alt(fn (User $user): string => $user->name)
                    ->fixed(),
                // since() ships Carbon's wording for first paint plus the instant, so the renderer
                // keeps the phrase true as the tab ages; dateTooltip() is the absolute date, on
                // hover and focus. headerTooltip() explains the column where dateTooltip()
                // explains the value; v5 keeps them separate too.
                //
                // No verticallyAlignStart() here: every row is one line tall, so moving a cell up
                // about five pixels reads as a misalignment. It demos on the projects table, whose
                // stacked avatars make rows tall enough.
                TextColumn::make('created_at')->label('Registered')
                    ->since()
                    ->dateTooltip('M j, Y H:i')
                    ->headerTooltip('When the account was first created')
                    ->sortable(),
            ])
            // A table-level search target with no column of its own: the table renders no team
            // column, yet a global search on a team's name narrows it through whereRelation() on
            // `team`. So a reader typing a team name gets rows back with no visible column
            // explaining why.
            ->searchable(['team.name'])
            // The filter breadth: a multiple() select (whereIn, per-value chips), v5's nullable
            // ternary on email_verified_at, a base filter whose request-time query closure runs at
            // render and at bulk mode=all resolution alike, and relationship selects resolving
            // team options.
            ->filters([
                SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple(),
                TernaryFilter::make('verified')
                    ->label('Verified')
                    ->attribute('email_verified_at')
                    ->nullable()
                    ->trueLabel('Verified users')
                    ->falseLabel('Not verified users')
                    ->placeholder('All users'),
                Filter::make('recent')
                    ->label('Recent signups')
                    ->query(fn (Builder $query) => $query->where('created_at', '>=', now()->subDays(30)))
                    ->toggle(),
                // searchable() makes the popover control a combobox, and a searchable relationship
                // filter is lazy by default, v5's default: no team options ride the node, and the
                // endpoint (the resource's injected options route) owns the list.
                SelectFilter::make('team')->relationship('team', 'name')->searchable(),
                // The eager twin: with one filter, "fires no request" and "failed to open" are the
                // same reading. preload() makes its options ride the node, so a mutant that
                // fetches for a preloaded filter or embeds for a lazy one breaks exactly one of
                // the pair.
                SelectFilter::make('team_eager')
                    ->label('Team (preloaded)')
                    ->attribute('team_id')
                    ->relationship('team', 'name')
                    ->searchable()
                    ->preload(),
            ])
            // The workspace owner cannot be selected: its row draws no checkbox, header select-all
            // skips it, and the same closure runs server side when a mode=all bulk action resolves
            // its set, so "Select all" cannot reach it either.
            ->checkIfRecordIsSelectableUsing(fn (User $user): bool => ! $user->isWorkspaceOwner())
            ->recordUrl(fn (User $user) => route('oriel-users.show', $user, absolute: false))
            ->recordActions([
                ActionGroup::make([
                    Action::make('Edit')
                        ->action('/oriel-users/{key}')
                        ->method('put')
                        ->modalHeading('Edit user')
                        ->modalSubmitActionLabel('Save changes')
                        // Prefill the row's values from the show route on open; the bare marker
                        // reuses the action url, content-negotiated to JSON.
                        ->prefill()
                        ->schema([
                            TextInput::make('name')->label('Name')->required(),
                            TextInput::make('email')->label('Email')->required(),
                            Select::make('role')->label('Role')->options(['admin' => 'Admin', 'member' => 'Member']),
                            // The relationship resolves against the table's query model at
                            // serialization, so the options ride the template and the prefilled
                            // team_id maps to its label with no fetch. Its create form opens a
                            // second modal over this one, and a success pops only that one: this
                            // modal stays open, keeps what the reader typed, and shows the new
                            // team selected.
                            Select::make('team_id')
                                ->label('Team')
                                ->relationship('team', 'name')
                                ->createOptionForm([
                                    TextInput::make('name')->label('Team name')->required(),
                                ])
                                ->createOptionUrl(route('oriel-teams.store', absolute: false))
                                ->createOptionModalHeading('New team')
                                // The same select can rename the team it has selected, through a
                                // third dialog. `{key}` is substituted with the selected value,
                                // the modal GETs that url to come up filled, and the submit
                                // flashes UpdatedOption so the label is replaced in place with the
                                // selection untouched.
                                ->editOptionForm([
                                    TextInput::make('name')->label('Team name')->required(),
                                ])
                                ->editOptionUrl('/oriel-teams/{key}')
                                ->editOptionModalHeading('Rename team'),
                        ]),
                    Action::make('Send reminder')->action('/oriel-users/{key}/remind'),
                    // The workspace owner cannot be deactivated, so the one action in this submenu
                    // hides on that row alone; with nothing left, the row drops the whole submenu
                    // rather than draw a trigger onto an empty menu. A key names each
                    // thing a row can hide.
                    ActionGroup::make([
                        Action::make('Deactivate')
                            ->key('deactivate')
                            ->hidden(fn (User $user): bool => $user->isWorkspaceOwner())
                            ->action('/oriel-users/{key}/deactivate')
                            ->color('danger')
                            ->requiresConfirmation()
                            ->modalHeading('Deactivate this user?')
                            ->modalDescription('They will lose access until an administrator reactivates them.')
                            ->modalSubmitActionLabel('Yes, deactivate')
                            ->modalCancelActionLabel('Keep active'),
                    ])->label('Danger zone')->key('danger-zone'),
                ])->key('user-menu'),
            ])
            ->toolbarActions([
                // A plain toolbar action, always visible: a modal-mode create form. Role options
                // come from a closure, evaluated at serialization.
                Action::make('New user')
                    ->action(route('oriel-users.store', absolute: false))
                    ->modalHeading('New user')
                    ->modalSubmitActionLabel('Create user')
                    ->schema([
                        TextInput::make('name')->label('Name')->required(),
                        TextInput::make('email')->label('Email')->required(),
                        Select::make('role')->label('Role')->options(fn () => ['admin' => 'Admin', 'member' => 'Member'])->default('member'),
                    ]),
                // A second create action with keepOpen(): the renderer resets the form instead of
                // closing the modal on success. "New user" stays close-on-success, so the two
                // loops sit side by side.
                Action::make('Quick add')
                    ->action(route('oriel-users.store', absolute: false))
                    ->modalHeading('Quick add user')
                    ->modalSubmitActionLabel('Create another')
                    ->keepOpen()
                    ->schema([
                        TextInput::make('name')->label('Name')->required(),
                        TextInput::make('email')->label('Email')->required(),
                        Select::make('role')->label('Role')->options(fn () => ['admin' => 'Admin', 'member' => 'Member'])->default('member'),
                    ]),
                // A bulk action, shown once a row is selected. Explicit mode posts the selected
                // keys; all mode posts the exclude list and rides the query string, and the route
                // re-resolves the matching set through this table definition, validating every
                // explicit key.
                BulkAction::make('Deactivate selected')
                    ->action(route('oriel-users.bulk-deactivate', absolute: false))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Deactivate selected users?')
                    ->modalDescription('This will deactivate the :count selected users. This is a demo, so no change is saved.')
                    ->modalSubmitActionLabel('Deactivate')
                    ->modalCancelActionLabel('Keep active'),
                // A bulk action that opens a form modal for a new role, then posts the field
                // merged with the selection envelope (records/mode/deselected) in one body. The
                // core's reserved-key guard keeps a field from shadowing those keys, and :count
                // interpolates against the live selection. It saves, so the new role shows behind
                // the closed modal.
                BulkAction::make('Change role')
                    ->action(route('oriel-users.bulk-change-role', absolute: false))
                    ->modalHeading('Change role')
                    ->modalDescription('Set the role of the :count selected users.')
                    ->modalSubmitActionLabel('Change role')
                    // Prefill the form from the selection: the client appends the selection
                    // envelope to this GET in whichever mode, and the endpoint resolves it with
                    // selectedKeys(). Two admins open on "Admin"; an admin and a member open
                    // blank, because there is no shared value and Oriel invents none.
                    ->prefill(route('oriel-users.bulk-change-role-prefill', absolute: false))
                    ->schema([
                        // No default, so a selection with no shared role opens with nothing
                        // chosen: a deliberate choice is required, and a blank submit fails
                        // validation and keeps the modal open.
                        Select::make('role')->label('Role')->options(['admin' => 'Admin', 'member' => 'Member']),
                    ]),
                // Both nesting readings side by side inside the single Bulk actions menu. "More
                // bulk actions" is a submenu, what a bare nested group is; inside it, "Danger
                // zone" is a second submenu level, and the group beside it carries
                // dropdown(false), so its action is spliced in as an unlabelled fenced block.
                // Every entry reuses the bulk-deactivate endpoint.
                //
                // The flattened group is nested because dropdown(false) needs a parent to flatten
                // into. At the toolbar level it would be a no-op, since the toolbar funnels every
                // bulk action into one menu anyway, and core refuses the call.
                ActionGroup::make([
                    BulkAction::make('Deactivate now')
                        ->action(route('oriel-users.bulk-deactivate', absolute: false)),
                    ActionGroup::make([
                        ExportBulkAction::make()
                            ->label('Export selected')
                            ->exporter(UserExporter::class),
                    ])->dropdown(false),
                    ActionGroup::make([
                        BulkAction::make('Deactivate permanently')
                            ->action(route('oriel-users.bulk-deactivate', absolute: false))
                            ->color('danger')
                            ->requiresConfirmation()
                            ->modalHeading('Deactivate the selected users permanently?')
                            ->modalDescription('This will deactivate the :count selected users. This is a demo, so no change is saved.')
                            ->modalSubmitActionLabel('Deactivate')
                            ->modalCancelActionLabel('Keep active'),
                    ])->label('Danger zone'),
                ])->label('More bulk actions'),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No users yet')
            ->emptyStateDescription('Seed the database to see the table in action.');
    }

    /**
     * The views this reader may see on this table, as Oriel value objects: their own plus
     * everything shared. Oriel never writes this query, because who may see a view is an ordinary
     * application question.
     *
     * @return array<OrielSavedView>
     */
    private static function savedViews(): array
    {
        $viewer = request()->user();

        return AppSavedView::query()
            ->visibleTo('members', $viewer instanceof User ? $viewer : null)
            ->get()
            ->map(fn (AppSavedView $view): OrielSavedView => $view->toOriel())
            ->all();
    }

    // Global search: the details-carrying half. ProjectResource declares none, so the renderer's
    // details-absent branch runs on an ordinary resource.

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'team.name'];
    }

    /**
     * This resource is index-only, so the default view-then-edit walk finds no page and would drop
     * every result; the app's own show route is the answer, the case this override exists for.
     */
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return route('oriel-users.show', ['user' => $record->getKey()], absolute: false);
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        $team = $record->getAttribute('team');

        return array_filter([
            'Team' => $team instanceof Team ? $team->name : '',
            'Role' => $record instanceof User ? $record->role : '',
        ], static fn (string $value): bool => $value !== '');
    }

    /** Eager-loads what the details read, which is v5's documented use. */
    public static function modifyGlobalSearchQuery(Builder $query, string $search): void
    {
        $query->with('team');
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::class];
    }
}
