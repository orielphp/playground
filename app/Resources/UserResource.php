<?php

namespace App\Resources;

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
 * The "resources with modal editing" demo (ADR-0029 amendment): getPages()
 * keeps only the index, so routes() registers a single route and neither
 * FormRequest is required. Every mutation stays an app route exactly as on
 * the hand-built page this replaced: the edit and create modals, the bulk
 * envelope endpoints, and the show page all live in routes/web.php with
 * their own handlers. The bulk routes re-resolve "select all matching"
 * through UserResource::getTable() (ADR-0022 via the blessed accessor), the
 * same definition the page renders, so the two cannot drift.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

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
        // The "New user" toolbar modal declares no prefill (ADR-0018 amendment
        // A2), so it opens instantly on its schema defaults and fires no fetch.
        return $table
            ->query(User::query())
            // ADR-0069: saved views. The APPLICATION loads them, from its own
            // table, scoped to this reader (their own plus everything shared),
            // and hands the boundary's own canonical payload straight back. It
            // never inspects the parameters, because it never has to.
            ->savedViews(self::savedViews())
            ->saveViewUsing(route('saved-views.store', absolute: false))
            ->deleteViewUsing(str_replace('__KEY__', '{key}', route('saved-views.destroy', ['key' => '__KEY__'], absolute: false)))
            // The ADR-0068 D3 discipline, unchanged: anything other than a
            // literal `true` refuses, so a signed-out reader fails closed
            // structurally rather than by this closure's care. Creating a view
            // needs a signed-in reader; deleting one needs OWNERSHIP, and the
            // shared seeded view belongs to somebody else on purpose, so the
            // refusal has a positive control.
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
            // The header region (ADR-0044 H1), on the table that carries the
            // most chrome of any in the playground. It demonstrates the SPLIT
            // as much as the region: "New user" sits in the toolbar because
            // that is where it has always been, and these two act on the table
            // as a whole and read as the heading's own controls. The group is
            // here rather than in the toolbar because neither of its items
            // needs a selection.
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
                // ADR-0082: the header group takes the dropdown geometry, and
                // buttonGroup() joins it to the Invite button before it so the
                // pair reads as one segmented control. The placement is `top` so
                // the menu opens UPWARD from a trigger near the top of the page,
                // which is the case the lever exists for and the one a default
                // downward menu gets wrong on a short viewport.
                ActionGroup::make([
                    Action::make('Export CSV')
                        ->url('/oriel-users?export=csv')
                        // The trigger chrome, on the item a reader is most
                        // likely to want a count on before they click.
                        ->badge(53)
                        ->badgeColor('info'),
                    Action::make('Billing')->url('/settings/profile'),
                ])
                    ->label('Workspace')
                    ->tooltip('Exports and billing')
                    ->buttonGroup()
                    ->dropdownPlacement('bottom-end')
                    ->dropdownWidth(Width::ExtraSmall)
                    ->dropdownMaxHeight('12rem')
                    ->dropdownOffset(8),
            ])
            // The table opts into column reordering (ADR-0025 table-level
            // amendment), so every column carries a header grip except the ones
            // pinned with fixed(); name stays sortable too, so its header shows
            // both the sort control and the grip.
            ->reorderableColumns()
            ->columns([
                // name, email, role, and subscribed carry no label(): the
                // header derives from the key at serialization (ADR-0024
                // amendment), matching what the explicit labels used to say.
                // name carries weight() (ADR-0049): the record's own identity is
                // the one thing in the row worth reading first.
                //
                // ADR-0051 D1: isIndividual gives name its own per-column search
                // input alongside the shared global term. Paired with email's own
                // individual input below, a reader can narrow on name AND email at
                // once (each key rides `column_search[<key>]`, AND-ed together),
                // which is the composition the sibling core's SearchTailTest pins.
                // ADR-0082: width() is a verbatim CSS length on the header cell,
                // and disabledClick() takes this cell's click away. The second is
                // the one worth watching: the row's recordUrl() anchor lands on
                // the first column it is safe to wrap in a link, which is this
                // one, so refusing the click MOVES the anchor rather than leaving
                // the row unlinkable. It lands on `role`, because `email` is
                // copyable and `avatar` is not text. A name a reader selects to
                // copy rather than to follow is the case the flag exists for.
                TextColumn::make('name')
                    ->sortable()
                    ->searchable(isIndividual: true)
                    ->weight('semibold')
                    ->width('14rem')
                    ->disabledClick(),
                // email carries a limit() so a long address truncates in the cell
                // (ADR-0024 D4); the full value stays on the wire, which is what
                // lets copyable() (ADR-0049 D3) put the WHOLE address on the
                // clipboard from a cell that only ever showed 30 characters of it.
                // The icon sits beside the text with its own colour, independent
                // of the text's, and the copy trigger is a real button rather than
                // v5's unfocusable span.
                //
                // ADR-0051 D1: email's own individual input, the other half of the
                // name/email pair above.
                TextColumn::make('email')
                    ->searchable(isIndividual: true)
                    ->limit(30)
                    ->icon('mail')
                    ->iconColor('gray')
                    ->copyable()
                    ->copyMessage('Email address copied'),
                // role is a badge whose color maps from the record (ADR-0024 D4);
                // toggleable lets a user hide it from the column manager (ADR-0025).
                //
                // ADR-0051 D1: role demonstrates the OTHER half of the same gate
                // pair name/email show. isGlobal: false keeps it out of the shared
                // global term entirely (searching "admin" from the global box never
                // matches it), while isIndividual: true still gives it its own
                // `column_search[role]` input. The two visibility gates (global,
                // individual) are independent, and this column proves it by taking
                // one without the other.
                TextColumn::make('role')
                    ->searchable(isGlobal: false, isIndividual: true)
                    ->badge()
                    ->color(fn (string $state): string => $state === 'admin' ? 'success' : 'gray')
                    ->toggleable(),
                // a boolean IconColumn (ADR-0024 D5). toggledHiddenByDefault starts
                // it hidden; the column manager reveals it (ADR-0025 D1).
                IconColumn::make('subscribed')->toggleable(isToggledHiddenByDefault: true),
                // ADR-0082: the AUTHOR's own condition, and it is deliberately
                // demoed beside `subscribed` above so the two read against each
                // other. That one is TOGGLEABLE: it starts hidden and the reader
                // can bring it back from the column manager. This one is HIDDEN:
                // when the condition says so it is not on the wire at all, has
                // no header, no search, no sort, and no entry in the manager.
                //
                // The condition is a query parameter here because a playground
                // has no roles to key it on; a real application would ask the
                // request's user. `?internal=1` reveals it.
                TextColumn::make('id')
                    ->label('Internal ID')
                    ->visible(fn (): bool => request()->boolean('internal')),
                // an ImageColumn (ADR-0024 D5): a circular avatar with the user's
                // name as required alt text. fixed() (ADR-0025 table-level
                // amendment) pins it to the logical start edge, so it renders
                // first and carries no grip handle.
                ImageColumn::make('avatar')->circular()
                    ->alt(fn (User $user): string => $user->name)
                    ->fixed(),
                // since() (ADR-0049 D1) replaces the hand-rolled diffForHumans()
                // this column used to carry, and it is not merely shorter: the
                // hand-rolled version froze at serialization and was wrong minutes
                // later on a page that never re-renders. since() ships Carbon's
                // exact wording for the first paint AND the instant, so the
                // renderer keeps the phrase true as the tab ages. dateTooltip()
                // is the absolute date underneath, on hover AND on focus.
                // ADR-0082: headerTooltip() explains the COLUMN, where the
                // dateTooltip() above explains the VALUE, and the two coexist on
                // one column because v5 keeps them as separate properties.
                //
                // verticallyAlignStart() is deliberately NOT here, and the
                // measurement is why: every row of this table is one line tall,
                // so moving a cell to the top shifts it about five pixels off
                // its neighbours and reads as a misalignment rather than as a
                // choice. It demos on the projects table instead, whose stacked
                // avatars make rows tall enough for the axis to mean something.
                TextColumn::make('created_at')->label('Registered')
                    ->since()
                    ->dateTooltip('M j, Y H:i')
                    ->headerTooltip('When the account was first created')
                    ->sortable(),
            ])
            // ADR-0051 D3: a table-level extra search target with no column of
            // its own. The users table renders no team column at all, yet a
            // global search on a team's name still narrows it, through
            // whereRelation() on the `team` relationship the resource already
            // declares (App\Models\User::team()). This is a consequence worth
            // being visible rather than hidden: a reader who types a team name
            // into the shared search box gets rows back with no visible column
            // that explains why.
            ->searchable(['team.name'])
            // The ADR-0030 filter breadth demo: a multiple() select (whereIn,
            // per-value chips), the documented v5 nullable ternary on
            // email_verified_at, a base filter whose request-time query closure
            // runs at render and at bulk mode=all resolution alike, and a
            // relationship select resolving its team options at serialization.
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
                // searchable() (ADR-0031 D7): the popover control becomes the
                // combobox. ADR-0061 V5 changed what that costs: a searchable
                // relationship filter is now LAZY by default, v5's own default, so
                // no team options ride the table node and the endpoint owns the
                // list. The url is not written here — the resource injects its own
                // options route, exactly as it already did for a form select.
                SelectFilter::make('team')->relationship('team', 'name')->searchable(),
                // The eager twin, and the reason there are two: with one filter,
                // "fires no request" and "failed to open" are the same reading. This
                // one opts back in with preload(), so its options ride the node and
                // opening the filters must cost nothing for it. A mutant that
                // fetches for a preloaded filter, or embeds for a lazy one, breaks
                // exactly one of the pair.
                SelectFilter::make('team_eager')
                    ->label('Team (preloaded)')
                    ->attribute('team_id')
                    ->relationship('team', 'name')
                    ->searchable()
                    ->preload(),
            ])
            // ADR-0040 S2: the workspace owner cannot be selected, so the row
            // draws no checkbox, header select-all skips it, and (the part that
            // matters) the same closure runs again server side when a mode=all
            // bulk action resolves its set, so the owner is unreachable through
            // "Select all" too. Render equals resolution.
            ->checkIfRecordIsSelectableUsing(fn (User $user): bool => ! $user->isWorkspaceOwner())
            ->recordUrl(fn (User $user) => route('oriel-users.show', $user, absolute: false))
            ->recordActions([
                ActionGroup::make([
                    Action::make('Edit')
                        ->action('/oriel-users/{key}')
                        ->method('put')
                        ->modalHeading('Edit user')
                        ->modalSubmitActionLabel('Save changes')
                        // Prefill the row's values from the show route on open
                        // (ADR-0018 amendment A2); the bare marker reuses the
                        // action url, content-negotiated to JSON.
                        ->prefill()
                        ->schema([
                            TextInput::make('name')->label('Name')->required(),
                            TextInput::make('email')->label('Email')->required(),
                            Select::make('role')->label('Role')->options(['admin' => 'Admin', 'member' => 'Member']),
                            // ADR-0031 D6 in a modal template: the relationship
                            // resolves against the table's query model at
                            // serialization, so the options ride the template
                            // and the prefilled team_id maps to its label
                            // client-side with zero option fetches.
                            // ADR-0046, the modal-in-modal flagship: the create
                            // form opens a SECOND modal over this one, and a
                            // success pops exactly that one. This modal stays
                            // open, keeps whatever the reader had already typed,
                            // and shows the new team selected by name.
                            Select::make('team_id')
                                ->label('Team')
                                ->relationship('team', 'name')
                                ->createOptionForm([
                                    TextInput::make('name')->label('Team name')->required(),
                                ])
                                ->createOptionUrl(route('oriel-teams.store', absolute: false))
                                ->createOptionModalHeading('New team')
                                // ADR-0053 D2, the modal-in-modal edit: the same
                                // select can now rename the team it has selected,
                                // through a THIRD dialog over the create one's
                                // place in the stack. `{key}` is substituted with
                                // the selected value, the modal GETs that url to
                                // come up filled, and the submit flashes
                                // UpdatedOption so the label is replaced in place
                                // with the selection untouched.
                                ->editOptionForm([
                                    TextInput::make('name')->label('Team name')->required(),
                                ])
                                ->editOptionUrl('/oriel-teams/{key}')
                                ->editOptionModalHeading('Rename team'),
                        ]),
                    Action::make('Send reminder')->action('/oriel-users/{key}/remind'),
                    ActionGroup::make([
                        Action::make('Deactivate')
                            ->action('/oriel-users/{key}/deactivate')
                            ->color('danger')
                            ->requiresConfirmation()
                            ->modalHeading('Deactivate this user?')
                            ->modalDescription('They will lose access until an administrator reactivates them.')
                            ->modalSubmitActionLabel('Yes, deactivate')
                            ->modalCancelActionLabel('Keep active'),
                    ])->label('Danger zone'),
                ]),
            ])
            ->toolbarActions([
                // A plain toolbar action, always visible: a modal-mode create form
                // that closes the CRUD loop (ADR-0019 D1). Role options come from a
                // closure to exercise ADR-0017 serialization-time closures.
                Action::make('New user')
                    ->action(route('oriel-users.store', absolute: false))
                    ->modalHeading('New user')
                    ->modalSubmitActionLabel('Create user')
                    ->schema([
                        TextInput::make('name')->label('Name')->required(),
                        TextInput::make('email')->label('Email')->required(),
                        Select::make('role')->label('Role')->options(fn () => ['admin' => 'Admin', 'member' => 'Member'])->default('member'),
                    ]),
                // ADR-0021 D-demo: a second, additive create action proving
                // keepOpen() (the renderer resets the form instead of closing the
                // modal on success). "New user" above stays close-on-success by
                // default so its existing regression coverage is untouched; this
                // one demos the create-another loop side by side with it.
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
                // A bulk action, revealed once a row is selected. In explicit mode
                // it posts the selected keys; in all mode the client posts the
                // exclude list and rides the query string, and the route
                // re-resolves the matching set through this same table definition
                // (ADR-0022). The route validates every explicit key (ADR-0019 D7).
                BulkAction::make('Deactivate selected')
                    ->action(route('oriel-users.bulk-deactivate', absolute: false))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Deactivate selected users?')
                    ->modalDescription('This will deactivate the :count selected users. This is a demo, so no change is saved.')
                    ->modalSubmitActionLabel('Deactivate')
                    ->modalCancelActionLabel('Keep active'),
                // ADR-0026 end-to-end demo: a bulk action that opens a FORM modal
                // to collect a new role, then posts the field merged with the same
                // selection envelope (records/mode/deselected) in one body. The
                // core reserved-key guard keeps a field from shadowing those keys,
                // and :count in the description interpolates against the live
                // selection. Unlike the deactivate demo, this one saves the change
                // so the new role shows on the table behind the closed modal.
                BulkAction::make('Change role')
                    ->action(route('oriel-users.bulk-change-role', absolute: false))
                    ->modalHeading('Change role')
                    ->modalDescription('Set the role of the :count selected users.')
                    ->modalSubmitActionLabel('Change role')
                    // ADR-0050 D1/D2: prefill the form FROM THE SELECTION. The
                    // client appends the selection envelope to this GET, in
                    // whichever mode the reader is in, and the endpoint resolves
                    // it with selectedKeys(). Select two admins and the modal
                    // opens on "Admin"; select an admin and a member and it opens
                    // blank, because there is no shared value to show and Oriel
                    // does not invent one. That contrast IS the demo.
                    ->prefill(route('oriel-users.bulk-change-role-prefill', absolute: false))
                    ->schema([
                        // No default, so a selection with no shared role opens with
                        // nothing preselected: a deliberate choice is required, and
                        // a blank submit fails validation and keeps the modal open
                        // (ADR-0018/0026).
                        Select::make('role')->label('Role')->options(['admin' => 'Admin', 'member' => 'Member']),
                    ]),
                // ADR-0015 grouped bulk actions, reshaped by ADR-0050 D3 to show
                // both nesting readings side by side inside the single "Bulk
                // actions" menu (the toolbar funnels every bulk action, flat or
                // grouped, into that one menu).
                //
                // "More bulk actions" is a SUBMENU, which is what a bare nested
                // group now is. Inside it, "Danger zone" is a second submenu
                // level, since D3a left depth unbounded, and the group beside it
                // carries dropdown(false), so its one action is spliced into "More
                // bulk actions" as an unlabelled fenced block instead of getting
                // an entry of its own. Both readings therefore sit one click
                // apart. Every entry reuses the bulk-deactivate demo endpoint, so
                // they all ride the same selection envelope and count-honest toast
                // as the flat bulk action above.
                //
                // The flattened group is nested rather than sitting in
                // toolbarActions() beside the others, because dropdown(false)
                // needs a parent group to flatten INTO. At the toolbar level it
                // would be redundant: the toolbar funnels every bulk action into
                // one menu anyway, so "flattened into the toolbar's menu" is what
                // an ungrouped toolbar action already is, and core refuses the
                // call rather than accepting a no-op.
                ActionGroup::make([
                    BulkAction::make('Deactivate now')
                        ->action(route('oriel-users.bulk-deactivate', absolute: false)),
                    ActionGroup::make([
                        BulkAction::make('Export selected')
                            ->action(route('oriel-users.bulk-deactivate', absolute: false)),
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

    // --- Global search (ADR-0052) -------------------------------------
    //
    // The DETAILS-carrying half of the demo. Its twin, ProjectResource,
    // declares none, so the renderer's details-absent branch is exercised by
    // an ordinary resource rather than only by a unit test.

    /**
     * The views this reader may see on this table, as Oriel value objects.
     *
     * This is the query Oriel never writes, and the reason it does not: who may
     * SEE a view is an ordinary application question about an ordinary application
     * table. The scope hands back the reader's own plus everything shared.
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

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'team.name'];
    }

    /**
     * This resource is index-only, so the default view-then-edit walk finds no
     * page and would drop every result. Pointing at the app's own show route is
     * the honest answer, and it is exactly the case the override exists for.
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
            'Team' => $team instanceof Team ? (string) $team->getAttribute('name') : '',
            'Role' => (string) $record->getAttribute('role'),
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
