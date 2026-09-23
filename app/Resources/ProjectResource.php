<?php

namespace App\Resources;

use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use App\Models\User;
use App\Resources\Pages\EditProject;
use App\Resources\Pages\ViewProject;
use App\Support\StackOptions;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\ColorColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn as RepeaterTableColumn;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Configurations\ColumnManagerTrigger;
use Oriel\Oriel\Schema\Entries\CodeEntry;
use Oriel\Oriel\Schema\Entries\ColorEntry;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\ImageEntry;
use Oriel\Oriel\Schema\Entries\KeyValueEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry\TableColumn;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Enums\ColumnManagerLayout;
use Oriel\Oriel\Schema\Enums\FiltersResetPosition;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TrashedFilter;
use Oriel\Oriel\Search\GlobalSearchResultAction;
use Oriel\Oriel\Uploads\Upload;
use Phiki\Grammar\Grammar;

/**
 * The ADR-0029 flagship: List, Create, View, and Edit for projects from this
 * one class. The routes ride under /oriel-projects (ProjectResource::routes in
 * routes/web.php); validation is owned by the two FormRequest classes; the
 * list page auto-links rows and appends the "New project" action because this
 * table declares neither (R5), while the Delete row action is the documented
 * opt-in one-liner against the destroy route.
 *
 * ADR-0036 added the view page and its infolist. Rows now link to VIEW rather
 * than edit, which is the v5 ['view', 'edit'] precedence restored now that
 * there is a view page to prefer.
 */
class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $storeRequest = StoreProjectRequest::class;

    protected static ?string $updateRequest = UpdateProjectRequest::class;

    // --- Global search (ADR-0052) -------------------------------------
    //
    // The details-FREE half of the demo, and the one carrying the D3 scoping
    // boundary: an archived project is excluded from search results even
    // though the resource's own table still lists it. The two queries are
    // separate, which is the whole point of the seam.

    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }

    /**
     * Aliased, because `Builder` in this file is already the Oriel form field.
     *
     * @return EloquentBuilder<covariant EloquentModel>
     */
    public static function getGlobalSearchEloquentQuery(): EloquentBuilder
    {
        return parent::getGlobalSearchEloquentQuery()->whereNull('archived_at');
    }

    /**
     * ADR-0080 D2, and it is the WHOLE of what a resource opts into. Without
     * it Laravel's own SoftDeletingScope is on the record-binding query, so a
     * trashed project 404s on view, edit, restore and force delete alike — the
     * restore button would be offered on a row whose endpoint could not resolve
     * it.
     *
     * Deliberately NOT automatic on a soft-deleting model: making it so would
     * silently widen what every resource exposes by URL the day its model
     * gained the trait. v5 takes the same position, generating this same
     * override for `make:resource --soft-deletes` and leaving it off otherwise.
     *
     * Note what this does NOT change: the table's own query. The trashed filter
     * scopes that, and its blank branch keeps the default list live-only.
     *
     * @return list<class-string<Scope<covariant \Illuminate\Database\Eloquent\Model>>>
     */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    /**
     * The ADR-0078 half: actions beside a result, one of each kind.
     *
     * "Edit" NAVIGATES, so it is an anchor with a real href a reader can
     * middle-click. It goes to the EDIT page, which is a different destination
     * from the result's own link: getGlobalSearchResultUrl() walks view before
     * edit, so the row itself opens the view page and the action is the second
     * way in rather than a duplicate of the first.
     *
     * "Archive" MUTATES, so it is a button posting through the one non-visit
     * seam, and it reuses the very route the table's own cell action posts to
     * rather than adding a second way to archive a project.
     *
     * The pairing is the honest demo rather than a convenient one: archiving is
     * exactly what getGlobalSearchEloquentQuery() above excludes, so the row a
     * reader archives from the popup is gone from the next search. The write
     * and the scoping boundary demonstrate each other.
     *
     * UserResource deliberately declares NONE, which is what makes the popup's
     * rows ragged with real resources rather than only in a unit test.
     *
     * @return list<GlobalSearchResultAction>
     */
    public static function getGlobalSearchResultActions(EloquentModel $record): array
    {
        return [
            GlobalSearchResultAction::make('Edit')
                ->url(static::getUrl('edit', ['record' => $record->getKey()]))
                ->icon('type'),
            GlobalSearchResultAction::make('Archive')
                ->action(route('oriel-projects.archive', ['project' => $record->getKey()], absolute: false))
                ->icon('octagon-x')
                ->color('danger')
                ->tooltip('Archiving removes the project from search results'),
        ];
    }

    /**
     * Two pages are repointed at app subclasses so the ADR-0037 relation
     * manager can be PLACED on them. The other two keep the shipped generic
     * classes, which is the point of author placement: only the pages that
     * carry a relation table need to say anything.
     *
     * @return array<string, class-string>
     */
    public static function getPages(): array
    {
        return [
            ...parent::getPages(),
            'view' => ViewProject::class,
            'edit' => EditProject::class,
        ];
    }

    /**
     * The ADR-0036 demo infolist, exercising every entry type the record can
     * feed. It is laid out with the ordinary ADR-0028 containers, which is the
     * point: an entry is a plain schema component, so a Grid holding entries
     * needs no infolist-specific code anywhere.
     */
    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Grid::make(2)->schema([
                Section::make('Overview')
                    ->description('What the project is and where it stands')
                    ->schema([
                        TextEntry::make('name'),
                        // The same badge/colour surface TextColumn carries in
                        // the table above, because it is the same trait.
                        TextEntry::make('status')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'done' => 'success',
                                'active' => 'info',
                                default => 'gray',
                            }),
                        // A null due date shows the placeholder; leaving
                        // placeholder() off would render nothing at all, which
                        // is v5's behaviour and the default.
                        // ADR-0085's entry wrapper bag, the read-only twin of the
                        // field wrapper's. One binding on `OrielEntryFrame` reaches
                        // every entry type, so this demo is the whole capability.
                        TextEntry::make('due_date')
                            ->label('Due')
                            ->date()
                            ->placeholder('No due date')
                            ->extraEntryWrapperAttributes([
                                'data-testid' => 'project-due-entry',
                                'data-demo-entry' => 'due_date',
                            ]),
                        TextEntry::make('description')
                            ->placeholder('No description yet')
                            ->wrap(),
                    ]),
                Section::make('Details')
                    ->description('The decorated entry types')
                    ->schema([
                        IconEntry::make('is_featured')->label('Featured'),
                        ColorEntry::make('colour')->label('Colour'),
                        // The SAME money() the table column above uses, from the
                        // same shared concern (ADR-0049): the entry acquired it
                        // without a line of entry-specific formatting.
                        TextEntry::make('budget')->money('USD')->weight('semibold')->placeholder('Unbudgeted'),
                        // A dot path reaches through the relation, and the
                        // resolution is the SAME data_get walk a dot-path
                        // column uses (ADR-0036 E1 extraction).
                        // copyable() and an icon beside text on an ENTRY, which
                        // is the extraction's contract made visible: both arrived
                        // with their column siblings and from the same code.
                        TextEntry::make('owner.name')
                            ->label('Owner')
                            ->icon('user')
                            ->copyable()
                            ->copyMessage('Owner name copied')
                            ->placeholder('Unassigned'),
                        ImageEntry::make('owner.avatar')->label('Owner avatar')->circular()->size(24)->placeholder('No avatar'),
                        // An array attribute rendered as a bulleted list, with
                        // the v5 truncation and its expander.
                        TextEntry::make('tags')->bulleted()->limitList(3)->expandableLimitedList(),
                        // words() truncates in the RENDERER, so the full
                        // description stays on the wire (ADR-0049), and size()
                        // sets the type scale.
                        TextEntry::make('description')
                            ->label('Summary')
                            ->words(8)
                            ->size('sm')
                            ->placeholder('No description'),
                        // since() on an entry, beside the table column that uses
                        // it: one instant, one shared client clock.
                        TextEntry::make('created_at')->label('Created')->since()->dateTimeTooltip(),
                        // ADR-0057 D5, the read side, and the ONLY place stored
                        // rich content becomes markup on a page. It is sanitized
                        // by the server on its way to the wire, so what the
                        // renderer v-htmls has already lost every script, every
                        // handler and every class the stylesheet does not define.
                        TextEntry::make('body')
                            ->label('Body')
                            ->html()
                            ->placeholder('No body'),
                    ]),
            ]),
            // ADR-0036 shipped KeyValueEntry and RepeatableEntry with no record
            // attribute in the demo to read, so neither was rendered end to end.
            // One JSON column closes both gaps: the same `checklist` attribute
            // feeds an associative bag and a list of rows through dot paths.
            // ADR-0053 D1: the seventh entry type, and the last one v5 has that
            // Oriel did not. Two cases on one page, because the two ways a code
            // entry is reached in practice are different: a JSON column, where the
            // grammar defaults to JSON because the state was encoded as JSON, and a
            // string column with a grammar named explicitly.
            //
            // The highlighting happens on the SERVER, so what arrives is markup with
            // BOTH themes in it (the light one inline, the dark one as custom
            // properties the stylesheet swaps). Nothing here chooses a theme, and
            // the page still reads correctly in both.
            Section::make('Payload')
                ->description('Syntax-highlighted code, rendered on the server')
                ->schema([
                    CodeEntry::make('checklist')
                        ->label('Checklist payload')
                        ->copyable()
                        ->copyMessage('Payload copied')
                        ->placeholder('Nothing recorded'),
                    CodeEntry::make('content')
                        ->label('Notes as Markdown')
                        ->grammar(Grammar::Markdown)
                        ->placeholder('No notes'),
                ]),
            Section::make('Checklist')
                ->description('The two structured entry types, over one JSON column')
                ->schema([
                    KeyValueEntry::make('checklist.meta')
                        ->label('At a glance')
                        ->keyLabel('Field')
                        ->valueLabel('Value')
                        ->placeholder('Nothing recorded'),
                    // ADR-0049 D8: the SAME items under the two item layouts
                    // table() replaces, so a reader can compare all three in one
                    // section. grid(2) lays the items out two across, and
                    // contained() is TRUE by default now (matching v5), which is
                    // a BREAKING reshape of how a repeatable used to look here:
                    // it drew rule-separated rows before today. The third
                    // repeatable is the positive control for that default, opting
                    // back out with contained(false).
                    RepeatableEntry::make('checklist.items')
                        ->label('Steps as contained cards')
                        ->grid(2)
                        ->placeholder('No steps yet')
                        ->schema([
                            TextEntry::make('label')->label('Step')->weight('medium'),
                            TextEntry::make('state')->label('Status'),
                        ]),
                    RepeatableEntry::make('checklist.items')
                        ->label('Steps, uncontained')
                        ->contained(false)
                        ->placeholder('No steps yet')
                        ->schema([
                            TextEntry::make('label')->label('Step'),
                        ]),
                    RepeatableEntry::make('checklist.items')
                        ->label('Steps')
                        // The empty state the renderer now draws: a repeatable
                        // names no scalar value, so a collection that expanded
                        // to nothing is its blank.
                        ->placeholder('No steps yet')
                        // table() replaces the hiddenLabel()-per-child
                        // technique this used to demo (ADR-0036 amendment
                        // 2026-07-29): v5's own answer to repeated label pairs
                        // is a headed table, and the labels below now stay
                        // visible so the narrow, stacked rendering still names
                        // every cell. One column per child entry, paired by
                        // position, which is what the count guard enforces.
                        ->table([
                            TableColumn::make('Step'),
                            TableColumn::make('Status')->width('10rem'),
                        ])
                        ->schema([
                            // Labelled explicitly and NO LONGER suppressed. In
                            // the table rendering the heading row names the
                            // column and these go sr-only automatically at the
                            // wide breakpoint; below it, where there is no
                            // heading row, they are what makes each cell
                            // readable.
                            TextEntry::make('label')->label('Step'),
                            TextEntry::make('state')->label('Status')
                                ->badge()
                                ->color(fn (string $state): string => match ($state) {
                                    'Done' => 'success',
                                    'In progress' => 'info',
                                    default => 'gray',
                                }),
                        ]),
                ]),
        ]);
    }

    /**
     * The markdown editor, in ONE place (ADR-0056 D5).
     *
     * The form renders it and `ProjectMarkdownController` rebuilds it to reach
     * the two boundaries, because the boundaries' answers depend on the field's
     * own declarations: `validateFileAttachment()` enforces the accepted types
     * and the size ceiling declared here, and `renderPreview()` refuses outright
     * on a field that declares no preview endpoint. Constructing it inline in the
     * controller would let the endpoint's rules drift from the form's, which is
     * the drift ADR-0033's cell endpoint avoids by resolving its column whitelist
     * from the table rather than from the request.
     */
    public static function descriptionEditor(): MarkdownEditor
    {
        return MarkdownEditor::make('description')
            ->label('Description')
            ->placeholder('Markdown is supported. Try **bold**, a list, or a [link](https://laravel.com).')
            ->helperText('Switch to Preview to see it rendered. The preview is rendered and sanitized on the server.')
            ->minHeight('14rem')
            ->previewUsing('/oriel-projects/markdown/preview')
            ->fileAttachmentsUsing('/oriel-projects/markdown/attachments')
            ->fileAttachmentsAcceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
            ->fileAttachmentsMaxSize(2048);
    }

    /**
     * ADR-0057's demo field, built through ONE factory that the form and the
     * attachment endpoint both call, for the reason ADR-0056's does: the
     * boundary's answers depend on the field's own declarations, so constructing
     * it inline in the controller would let the endpoint's accepted types and size
     * ceiling drift from the form's.
     *
     * The toolbar is left at its default deliberately. That default IS Filament
     * v5's six groups, so the demo shows what an author gets for free rather than
     * a hand-picked subset, and the table button is in it, which is what makes the
     * docked cell-operation toolbar reachable.
     */
    public static function bodyEditor(): RichEditor
    {
        return RichEditor::make('body')
            ->label('Body')
            ->placeholder('Format directly here. Bold, headings, alignment, a table, an image.')
            ->helperText('What you type is stored as HTML, verbatim. It is sanitized where it is displayed, not on the way in.')
            ->fileAttachmentsUsing('/oriel-projects/rich/attachments')
            ->fileAttachmentsAcceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
            ->fileAttachmentsMaxSize(2048);
    }

    public static function form(Form $form): Form
    {
        // The one authored form serves Create and Edit: the page hands it in
        // pre-configured (action, method, submit label), and the Edit page
        // fills it from the record afterwards. The dressing is the ADR-0028
        // vocabulary: a two-column grid holding two sections.
        return $form->schema([
            Grid::make(2)->schema([
                Section::make('Overview')
                    ->description('What the project is and where it stands')
                    ->schema([
                        TextInput::make('name')->label('Name')->placeholder('Project name')->required(),
                        Select::make('status')
                            ->label('Status')
                            ->options(['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done'])
                            ->default('planned')
                            ->required(),
                        DatePicker::make('due_date')
                            ->label('Due date')
                            // Visual hint only: the popover trigger's accessible
                            // name comes from the field label, never from this.
                            ->placeholder('Pick a date')
                            ->native(false)
                            ->captionLayout('month-and-year'),
                        // ADR-0031 D6: a searchable relationship select. The
                        // options preload at serialization (deliberately capped
                        // low so the edit-value whereIn fallback is exercised on
                        // a real record), and searchable() rides the resource's
                        // own options route — no app controller needed.
                        // ADR-0046 on a page-level form, and on the async path:
                        // the created pair arrives as {value, label}, which is
                        // exactly what selectedOptions already renders, so a
                        // searchable select shows the new person by name with
                        // no options reload and no second request.
                        // ADR-0061 V2: the declared search columns. The reader can
                        // find a person by NAME or by EMAIL, and the staging is
                        // deliberate — "alan@" is in Alan Turing's email and in
                        // nobody's name, so a search that only ever reads the
                        // first declared column comes back empty. Email is never
                        // shown as a label, which is the point: the columns are
                        // SQL and do not reach the wire.
                        Select::make('owner_id')
                            ->label('Owner')
                            ->placeholder('Search people')
                            ->relationship('owner', 'name')
                            ->searchable(['name', 'email'])
                            ->optionsLimit(5)
                            ->createOptionForm([
                                TextInput::make('name')->label('Name')->required(),
                                TextInput::make('email')->label('Email')->required(),
                            ])
                            ->createOptionUrl(route('oriel-projects.owners.store', absolute: false))
                            ->createOptionModalHeading('New person')
                            // ADR-0061 V3: one pair of Oriel-only setters tuning BOTH
                            // option modals, which is the dated ADR-0053 amendment.
                            // Declared on this select only, so the reviewer select
                            // below keeps the defaults and the difference is visible
                            // side by side on one page.
                            ->optionModalSubmitActionLabel('Add person')
                            ->optionModalWidth(Width::TwoExtraLarge)
                            ->editOptionForm([
                                TextInput::make('name')->label('Name')->required(),
                                TextInput::make('email')->label('Email')->required(),
                            ])
                            ->editOptionUrl('/oriel-projects-owners/{key}')
                            ->editOptionModalHeading('Edit person'),
                        // ADR-0046 Part 0b, extended by ADR-0053: a SECOND select
                        // over the same relation and the same routes. It exists so
                        // the correlation token has two candidate consumers on one
                        // page: with a single select, "route by token" and "route to
                        // whoever is waiting" are indistinguishable. The edit path
                        // rides the same staging rather than getting a degenerate
                        // one of its own, so the pin covers both message types.
                        // ADR-0061 D1 stages its two preload modes HERE rather
                        // than on a page of their own, because the mutation
                        // check needs two candidates a mutant can confuse. Owner
                        // above takes the new default and is LAZY: no options on
                        // the wire, one request when the list first opens. This
                        // one opts back in with preload(), so its options ride
                        // the node and opening it must cost nothing. A client
                        // that refires per open, or one that fetches for a
                        // preloaded field, breaks exactly one of the two.
                        Select::make('reviewer_id')
                            ->label('Reviewer')
                            ->placeholder('Search people')
                            ->relationship('reviewer', 'name')
                            ->searchable()
                            ->preload()
                            ->optionsLimit(5)
                            ->createOptionForm([
                                TextInput::make('name')->label('Name')->required(),
                                TextInput::make('email')->label('Email')->required(),
                            ])
                            ->createOptionUrl(route('oriel-projects.owners.store', absolute: false))
                            ->createOptionModalHeading('New person')
                            ->editOptionForm([
                                TextInput::make('name')->label('Name')->required(),
                                TextInput::make('email')->label('Email')->required(),
                            ])
                            ->editOptionUrl('/oriel-projects-owners/{key}')
                            ->editOptionModalHeading('Edit person'),
                    ]),
                Section::make('Details')
                    ->description('Context for whoever picks it up')
                    ->schema([
                        // ADR-0056: the markdown editor, on the text column the
                        // Textarea used to own. Built through the shared factory
                        // below so the two endpoints that serve it cannot drift
                        // from the field they serve.
                        self::descriptionEditor(),
                        // ADR-0057: the rich editor, beside its sibling rather
                        // than instead of it. The two share a toolbar concern and
                        // an attachment contract and share no engine, no state
                        // format and no widget, which is only visible with both
                        // on one record.
                        self::bodyEditor(),
                        // ADR-0073: the shape and the per-value rules the
                        // FormRequest used to carry. `nestedRecursiveRules()` is
                        // v5's name for the `{name}.*` half, and it is the only
                        // way a field can speak about its OWN values.
                        TagsInput::make('tags')
                            ->label('Tags')
                            ->placeholder('Add a tag')
                            ->rules(['array', 'max:8'])
                            ->nestedRecursiveRules(['string', 'max:50'])
                            ->suggestions(['sdui', 'laravel', 'vue', 'wire', 'demo', 'internal']),
                        // ADR-0031 D4/D1: a multiple() select over the popular
                        // subset, with the generic optionsUrl endpoint serving
                        // typed searches across the full catalogue (the
                        // static-shows-when-empty semantic, E2). The in: rule in
                        // the FormRequest is what accepts a value — the endpoint
                        // never creates trust, and neither does the static list:
                        // an open option set derives no whitelist (ADR-0073), so
                        // `stack.*` is one of the keys the request still owns.
                        Select::make('stack')
                            ->label('Stack')
                            ->placeholder('Add a technology')
                            ->options(StackOptions::POPULAR)
                            ->multiple()
                            ->rules(['array', 'max:10'])
                            ->searchDebounce(300)
                            ->optionsUrl(fn (): string => route('oriel-projects.stack-options', absolute: false)),
                        // ADR-0042. Both shapes on one form: a single file whose
                        // value is one token, and a multiple() field whose value
                        // is an array of them. disk() is a DISPLAY concern — it
                        // is how an edit form resolves the record's stored path
                        // into a retained token and a filename, with no fetch.
                        // Where a claimed file lands is decided in the mutate
                        // hooks below, because that is the application's call.
                        FileUpload::make('brief_path')
                            ->label('Brief')
                            ->helperText('PDF, PNG or JPEG, up to 2 MB.')
                            ->uploadUrl(fn (): string => route('oriel-projects.upload', absolute: false))
                            ->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])
                            ->maxSize(2048)
                            ->disk('public'),
                        FileUpload::make('attachments')
                            ->label('Attachments')
                            ->helperText('Up to three files, 5 MB each.')
                            ->uploadUrl(fn (): string => route('oriel-projects.upload', absolute: false))
                            ->multiple()
                            ->maxFiles(3)
                            ->maxSize(5120)
                            ->disk('public'),
                    ]),
            ]),
            // ADR-0043. The same `checklist` column the view page renders
            // read-only through RepeatableEntry, now WRITABLE through a Repeater:
            // one column, one shape, both directions. That symmetry is the point
            // of demoing it here rather than inventing a second shape, and it is
            // what RepeatableEntry::table() will later close from the other side.
            //
            // The item fields declare their own rules (ADR-0073) and the
            // FormRequest composes them, so submitting a blank step exercises the
            // index-stable routing for real rather than through a contrived error.
            Section::make('Checklist')
                ->description('A repeater over the JSON column the view page reads')
                ->schema([
                    Repeater::make('checklist_items')
                        ->label('Steps')
                        ->helperText('Reorder these after a failed submit: each message follows its own row.')
                        ->addActionLabel('Add step')
                        // Returns null rather than a constant when the row is
                        // blank, which is v5's own documented shape
                        // (`fn (array $state): ?string => $state['name'] ?? null`).
                        // A constant made every row on a create page read "New
                        // step", so three rows were three identical headings;
                        // null hands the row over to the renderer's positional
                        // fallback instead (ADR-0043 amendment, D3).
                        ->itemLabel(fn (array $state): ?string => is_string($state['label'] ?? null) && $state['label'] !== ''
                            ? $state['label']
                            : null)
                        ->reorderable()
                        ->collapsible()
                        ->cloneable()
                        // ADR-0063. The heading is a step's own label and a long
                        // one is worth reading whole, so this row wraps where the
                        // default truncates. v5's default is truncate-on and so is
                        // Oriel's, which is why only the false case is a demo.
                        ->truncateItemLabel(false)
                        // ADR-0063. The add control sits at the end here and at the
                        // start on the Builder below, so the two placements are
                        // visible side by side on one page.
                        ->addActionAlignment(Alignment::End)
                        ->defaultItems(1)
                        ->maxItems(6)
                        ->schema([
                            TextInput::make('label')->label('Step')->required()->rules(['string', 'max:120']),
                            Select::make('state')
                                ->label('Status')
                                ->placeholder('Pick a status')
                                ->required()
                                ->options(['Todo' => 'Todo', 'In progress' => 'In progress', 'Done' => 'Done']),
                            // ADR-0063 (ADR-0062 D5). A compound field whose value
                            // is an OBJECT, inside an item. The Builder's quote
                            // block already demos an array-valued TagsInput at
                            // depth; this is the map-valued case, and it is the
                            // combination neither Oriel nor Filament exercised
                            // anywhere before now. Its pairs submit under
                            // `checklist_items.0.meta`, two levels below the
                            // repeater's own name.
                            KeyValue::make('meta')
                                ->label('Notes')
                                ->keyLabel('Attribute')
                                ->valueLabel('Detail')
                                // A map-valued field two levels below the
                                // repeater's own name, declaring both levels
                                // itself (ADR-0073).
                                ->rules(['array', 'max:4'])
                                ->nestedRecursiveRules(['string', 'max:60'])
                                ->addActionLabel('Add note'),
                        ]),
                ]),

            // ADR-0064 D1. The simple() mode: ONE field repeated as a FLAT list
            // of values, riding another key of the same checklist JSON column.
            // The submitted body is `attendee_emails: ["a@x", "b@x"]`, so the
            // composed rules address `attendee_emails` and each of its VALUES —
            // no keyed rows anywhere.
            Section::make('Attendees')
                ->description('A simple repeater: one field, a flat list, no item chrome')
                ->schema([
                    Repeater::make('attendee_emails')
                        ->label('Attendee emails')
                        ->helperText('Each row is one value; the list submits flat.')
                        ->addActionLabel('Add attendee')
                        ->reorderable()
                        ->cloneable()
                        // Zero, deliberately: a blank attendee row would fail
                        // `attendee_emails.*`'s required|email on every create
                        // submit that never touched this section.
                        ->defaultItems(0)
                        ->maxItems(5)
                        // ADR-0073: a simple() repeater's rules ARE the template
                        // field's, validated against each element of the flat
                        // list, so `attendee_emails.1` is the failing key.
                        ->simple(TextInput::make('email')->label('Attendee email')->required()->rules(['email', 'max:120'])),
                ]),

            // ADR-0064 D2. The table() mode: the same keyed rows the Checklist
            // repeater stores, presented as table rows under column headings.
            // Presentation only — the submitted body is byte-identical to what
            // the stacked rendering would send. The Item column's heading
            // asterisk derives from the field's own required(); the kind Select
            // is live so hiding a note's amount empties exactly that cell while
            // its heading stays (the per-row conditional, ADR-0053 B4, in table
            // clothes).
            Section::make('Budget')
                ->description('A table repeater: rows under headings, one column per field')
                ->schema([
                    Repeater::make('budget_lines')
                        ->label('Budget lines')
                        ->addActionLabel('Add line')
                        ->reorderable()
                        ->cloneable()
                        // Zero for the same reason as the attendees above: a
                        // blank line's required item would fail an untouched
                        // create submit.
                        ->defaultItems(0)
                        ->maxItems(8)
                        ->schema([
                            TextInput::make('item')->label('Item')->required()->rules(['string', 'max:120'])->placeholder('Venue hire'),
                            Select::make('kind')
                                ->label('Kind')
                                ->placeholder('Pick a kind')
                                ->options(['material' => 'Material', 'service' => 'Service', 'note' => 'Note'])
                                ->live(),
                            // ADR-0073: the condition below is ALSO the rule
                            // scoping. A note row hides its amount, so that row's
                            // amount key is excluded and never reaches the model.
                            TextInput::make('amount')
                                ->label('Amount')
                                ->placeholder('1200')
                                ->rules(['numeric'])
                                ->visible(fn (Get $get): bool => $get('kind') !== 'note'),
                        ])
                        // verticalAlignment() (ADR-0064 amendment 2026-08-17) is
                        // deliberately NOT demoed here, and the rule-3(b) visual
                        // pass is why. It was set to `center` on Kind and Amount
                        // on the theory that a failed submit grows column 1 by its
                        // error message and leaves the others short. It does, and
                        // centring them was WORSE: measured 14px, the two controls
                        // dropped out of line with the Item input the error was
                        // pointing at, and out of line with the row's own grip and
                        // delete chrome, which stay at the top. Every cell in this
                        // table holds a one-line control, so `start` is both the
                        // right alignment and the shipped default — a surface with
                        // a genuinely tall cell (a Textarea column) is what the
                        // prop's demo is owed, and it is filed rather than faked.
                        ->table([
                            RepeaterTableColumn::make('Item'),
                            RepeaterTableColumn::make('Kind')->width('11rem'),
                            RepeaterTableColumn::make('Amount')->alignment('end')->width('8rem'),
                        ]),
                ]),

            // ADR-0043 B1. The Repeater above and this Builder sit side by side
            // deliberately: the same collection machinery, the difference being
            // that these items are TYPED. Each stored block is
            // {"type": ..., "data": {...}}, so a block's fields are one segment
            // deeper (`content.0.data.text`) and the FormRequest's rules depend on
            // each block's own type rather than on its position.
            //
            // The quote block carries a TagsInput, so a compound field inside a
            // block is demoed rather than assumed: the block's nested context
            // hands it a slot of the array like any other field.
            Section::make('Page content')
                ->description('A builder over typed blocks, with per-block validation rules')
                ->schema([
                    Builder::make('content')
                        ->label('Blocks')
                        ->helperText('Add blocks of different types, reorder them, and submit an invalid one: the message stays on its own block.')
                        ->blocks([
                            Block::make('heading')
                                ->label('Heading')
                                ->icon('heading')
                                ->columns(2)
                                ->schema([
                                    TextInput::make('text')->label('Text')->required()->rules(['string', 'max:120']),
                                    Select::make('level')
                                        ->label('Level')
                                        ->placeholder('Pick a level')
                                        ->required()
                                        ->options(['2' => 'H2', '3' => 'H3', '4' => 'H4']),
                                ]),
                            Block::make('paragraph')
                                ->label('Paragraph')
                                ->icon('text')
                                ->schema([Textarea::make('body')->label('Body')->required()->rules(['string', 'max:2000'])]),
                            Block::make('quote')
                                ->label('Pull quote')
                                ->icon('quote')
                                // One per page: v5's per-block maxItems(), which
                                // greys this type out in the picker once it is
                                // used rather than refusing on submit.
                                ->maxItems(1)
                                ->schema([
                                    Textarea::make('quote')->label('Quote')->required()->rules(['string', 'max:500']),
                                    TagsInput::make('sources')->label('Sources')->rules(['array']),
                                ]),
                        ])
                        ->reorderable()
                        ->collapsible()
                        ->cloneable()
                        // ADR-0063 V2. Two picker columns from lg up, and the
                        // menu width DERIVES from that count (2 to md), which
                        // is v5's own coupling: the columns lever alone in a
                        // trigger-sized menu is what the first build shipped
                        // and shed.
                        ->blockPickerColumns(2)
                        // ADR-0096: a picker per gap, so a block lands where it
                        // belongs rather than being appended and dragged up.
                        // Opt-in here where v5 draws it on every addable builder,
                        // and this is the surface that earns it: six blocks of
                        // three types is a list a reader inserts into.
                        ->addBetweenAction()
                        ->maxItems(6),
                ]),
        ]);
    }

    /**
     * ADR-0042: claiming is the application's, because the application decides
     * where a file finally lives. A pending token's file MOVES out of the
     * temporary store here and stops being sweepable; a retained token (an edit
     * that did not touch the field) returns the path it already had, so an
     * unchanged submit writes no bytes.
     *
     * Both create and save run this, because a create and an edit face the same
     * two token kinds.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return self::claimUploads($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mutateFormDataBeforeSave(array $data): array
    {
        return self::claimUploads($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function claimUploads(array $data): array
    {
        if (isset($data['brief_path']) && is_string($data['brief_path']) && $data['brief_path'] !== '') {
            $data['brief_path'] = Upload::claim($data['brief_path'], 'brief_path', 'public', 'project-briefs');
        } else {
            $data['brief_path'] = null;
        }

        $attachments = $data['attachments'] ?? [];

        $data['attachments'] = is_array($attachments)
            ? array_values(array_map(
                static fn (mixed $token): string => Upload::claim((string) $token, 'attachments', 'public', 'project-attachments'),
                $attachments,
            ))
            : [];

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(Project::query())
            ->columns([
                // name and status carry no label(): the header derives from the
                // key at serialization (ADR-0024 amendment). Due keeps its
                // label, since "Due date" would derive otherwise.
                // name stays a plain TextColumn on purpose: it is the row's
                // link to the edit page, and an editable column cannot carry
                // that anchor (a control inside a navigating <a> is unusable,
                // ADR-0033 L1).
                TextColumn::make('name')->searchable()->sortable(),
                // ADR-0033 C1: an inline switch. Every editable column posts to
                // the one app-owned cell route; the body carries which column,
                // and the server checks that name against its own list.
                ToggleColumn::make('is_featured')
                    ->label('Featured')
                    // ADR-0094. The name is what makes reka's SwitchRoot emit a
                    // hidden native input at all, so this control now takes part
                    // in an enclosing form submission the way v5's native one
                    // always did. The commit path is unchanged.
                    ->name('is_featured')
                    // alignCenter is the centred half of the ADR-0024 note dated
                    // 2026-07-25: a header follows its column's alignment, which
                    // this demonstrates in the other direction from budget's
                    // alignEnd. A switch centred under a centred header is also
                    // simply how a boolean column reads.
                    ->alignCenter()
                    ->updateStateUsing('/oriel-projects/{key}/cell', 'patch'),
                // ADR-0033 C2: an inline select over static options. Those
                // declared options ARE the server-side whitelist; a value
                // outside them is refused before any rule runs.
                // ADR-0061 V1: a PER-ROW option source. The allowed next
                // statuses are read off the row, so a planned project may become
                // active and never jump straight to done. The list rides each
                // cell rather than the column, and the same closure is what
                // Table::validateEdit() re-runs to decide whether a submitted
                // value was ever on offer to THAT row.
                SelectColumn::make('status')
                    ->options(fn (Project $record): array => match ($record->status) {
                        'planned' => ['planned' => 'Planned', 'active' => 'Active'],
                        'active' => ['active' => 'Active', 'done' => 'Done'],
                        default => ['done' => 'Done'],
                    })
                    ->selectablePlaceholder(false)
                    ->updateStateUsing('/oriel-projects/{key}/cell', 'patch')
                    ->rules(['required'])
                    // A per-record decoration on an editable column is what
                    // makes the ADR-0033 D4 response shape earn itself: this
                    // closure runs on the server, so the client cannot derive
                    // the new tooltip after an edit. The handler returns the
                    // re-serialized cell and the decoration updates with the
                    // value instead of going stale until the next navigation.
                    ->tooltip(fn (mixed $state): string => match ($state) {
                        'active' => 'In flight right now',
                        'done' => 'Finished and closed out',
                        default => 'Not started yet',
                    })
                    // ADR-0071 completion, D1: the BEFORE hook, and the veto that
                    // is the one place this member goes past v5. The rule is real
                    // and the options closure above cannot express it, because it
                    // depends on a RELATION rather than on the row's own column: a
                    // project may only be finished once its tasks are. So 'done'
                    // is a value the per-row whitelist genuinely offers and the
                    // rules genuinely accept, and the hook is what refuses it.
                    // Throwing ValidationException makes it the same 422 a failed
                    // rule produces, so the cell reverts and the toast speaks with
                    // no cell-side handling of its own.
                    ->beforeStateUpdated(function (mixed $state, Project $record): void {
                        if ($state !== 'done') {
                            return;
                        }

                        $unfinished = $record->tasks()->where('done', false)->count();

                        if ($unfinished > 0) {
                            throw ValidationException::withMessages([
                                'status' => [trans_choice(
                                    'Finish the last task first.|Finish the remaining :count tasks first.',
                                    $unfinished,
                                )],
                            ]);
                        }
                    })
                    // ADR-0071 completion, D2: the AFTER hook. Archiving is a
                    // consequence of finishing rather than a second thing to ask a
                    // reader for, and it writes a SIBLING column, which is why it
                    // could not have been folded into the edit's own value. The
                    // response re-serializes the status cell only, so the archive
                    // cell settles on the next render, which is the ADR-0033 D5
                    // staleness this table already documents.
                    ->afterStateUpdated(function (mixed $state, Project $record): void {
                        if ($state !== 'done') {
                            return;
                        }

                        $record->forceFill(['archived_at' => now()])->save();
                    }),
                // ADR-0033 C2: an inline text input. rules() here is the D2b
                // divergence in use; ADR-0005 still holds for forms, where the
                // FormRequest remains the sole authority.
                // ADR-0061 V1: the LAZY half of the same mode. A reviewer may
                // be anyone except the project's own owner, which makes the set
                // per row; optionsUrl() means no cell embeds it, and the route it
                // names answers from this very closure through
                // Table::editOptions(), so the list a reader is offered and the
                // list the server will accept are one declaration. The cell still
                // names the current reviewer with no request at all, through
                // getOptionLabelUsing().
                SelectColumn::make('reviewer_id')
                    ->label('Reviewer')
                    ->updateStateUsing('/oriel-projects/{key}/cell', 'patch')
                    ->options(fn (Project $record): array => User::query()
                        ->when(
                            $record->owner_id !== null,
                            fn (EloquentBuilder $query): EloquentBuilder => $query->whereKeyNot($record->owner_id),
                        )
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->optionsUrl('/oriel-projects/{key}/reviewer-options')
                    // The searchable cell: the seeder mints 47 users, so this is
                    // the one option source here long enough to be worth typing
                    // into, and the route above already narrows it server-side
                    // through Table::editOptions(), so the flag is the whole of
                    // what was missing. The debounce departs from v5's own 1000ms
                    // because a cell is a smaller commitment than a form field:
                    // a reader is mid-table and expects the list to keep up.
                    ->searchableOptions()
                    ->optionsSearchDebounce(250)
                    ->getOptionLabelUsing(fn (Project $record): ?string => $record->reviewer?->name)
                    ->placeholder('Unassigned')
                    // ADR-0061 D5, past v5: v5's SelectColumn has no create-option
                    // surface at all. The cell mints one through the ADR-0046
                    // channel it shares with the form select, and the created pair
                    // is then committed through the cell's own edit endpoint, so
                    // the per-row whitelist still governs it.
                    ->createOptionForm([
                        TextInput::make('name')->label('Name')->required(),
                        TextInput::make('email')->label('Email')->required(),
                    ])
                    ->createOptionUrl('/oriel-projects/{key}/reviewers')
                    ->createOptionModalHeading('New reviewer'),
                TextInputColumn::make('code')
                    ->label('Code')
                    ->placeholder('AB-123')
                    ->updateStateUsing('/oriel-projects/{key}/cell', 'patch')
                    ->rules(['nullable', 'string', 'max:8']),
                // ADR-0034: the summarized column. Sum and Average both ride the
                // ONE filtered query the rows come from, so applying the status
                // filter above narrows the footer by construction rather than
                // through a second code path. Both are labelled, so the cell
                // emits the stacked {label, value} list rather than a scalar.
                // The column formats its cells as plain integers while the
                // summarizers format the footer as money: a summary formats
                // itself (S3a), because it has no record to inject.
                // money() (ADR-0049 D2) formats at serialization, so the wire
                // carries "$125,000.00" and the sort still orders the integer
                // column. This column and the one below it are deliberately in
                // DIFFERENT currencies: that is what makes the mutation check
                // non-degenerate, since a money() that ignored its currency
                // argument would still look right on a USD-only page.
                TextColumn::make('budget')
                    ->label('Budget')
                    ->money('USD')
                    ->alignEnd()
                    ->sortable()
                    ->summarize([
                        Sum::make()->label('Total')->money('USD'),
                        Average::make()->label('Average')->money('USD'),
                    ]),
                // The same integer column read as euros, in a column the reader
                // can compare against the one above. divideBy states that the
                // stored figure is minor units here, which is the other half of
                // money() v5 parity.
                // ADR-0049 D5: the stacked avatar row. limit(3) draws three and
                // counts the rest server side, limitedRemainingText() asks for
                // the "+N", and the default ring(2) in the app's own surface
                // colour is what keeps three overlapping circles legible in both
                // modes (v5 draws no ring by default). Each avatar is named from
                // its INDEX, because the source is a generated data URI and
                // nothing else could name the third face in the row.
                ImageColumn::make('collaborator_avatars')
                    ->label('Collaborators')
                    ->circular()
                    ->size(24)
                    ->stacked()
                    ->limit(3)
                    ->limitedRemainingText()
                    ->alt(fn (Project $record, int $index): string => $record->collaborator_names[$index] ?? 'Collaborator'),
                // ADR-0082: wrapHeader() lets this two-word heading take a second
                // line instead of forcing the column wider than its figures need,
                // and it is the HEADING's flag alone. The cells below it keep
                // their single line, which is the split v5 draws and Oriel's
                // renderer did not before this record. width() then holds the
                // column at the width the wrapped heading and the figures agree
                // on, rather than letting the heading decide it.
                TextColumn::make('metadata.retainer_cents')
                    ->label('Retainer (EUR)')
                    ->money('EUR', divideBy: 100)
                    ->width('7rem')
                    ->wrapHeader()
                    ->alignEnd(),
                // ADR-0034 C1: the colour swatch, copyable. The seeded palette
                // includes #ffffff and #0a0a0a so the ring this column adds over
                // v5 is visible in both modes; without it those two swatches
                // disappear into the table background.
                ColorColumn::make('colour')
                    ->label('Colour')
                    ->alt(fn (mixed $state, Project $record): string => $record->name.' colour, '.$state)
                    ->copyable()
                    ->copyMessage('Copied the colour'),
                // The two columns below start hidden (2026-07-25). Nine columns
                // needed 1081px in a 992px content well, so the demo was clipped
                // at every viewport; due and Owner are the widest pair whose
                // demos nothing else depends on, and hiding them by default both
                // fits the table and puts the ADR-0025 column manager on this
                // page, where it was previously absent. Both stay one click away.
                TextColumn::make('due_date')->label('Due')->date()->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                // ADR-0084: a relationship aggregate. The key is the name
                // Laravel writes the count to, which is the whole contract, and
                // the column sorts and summarizes like any other because by the
                // time anything reads it the value is an ordinary attribute on
                // the record. It starts hidden for the same width reason as the
                // pair above, and it is still a live demo there: the reader's
                // toggle is a client decision the server cannot see, so the
                // sub-select runs either way and the column is one click from
                // being on screen with its footer total.
                TextColumn::make('tasks_count')
                    ->label('Tasks')
                    ->counts('tasks')
                    ->alignEnd()
                    ->sortable()
                    ->summarize(Sum::make()->label('Total'))
                    ->toggleable(isToggledHiddenByDefault: true),
                // ADR-0033 L1: a per-cell link, resolved per record. The row
                // anchor stays on name because this column claimed its own, so
                // the two links coexist with no nesting. A project with no
                // owner resolves null and that one cell renders unlinked.
                //
                // THE KEY IS A RELATION PATH SINCE ADR-0055 D1, and the change is
                // the demo. This column was `owner_id` with a formatStateUsing()
                // closure reaching `$record->owner->name`, because ADR-0038 P1
                // refused a relation path for sort and search and the foreign key
                // was the only sortable stand-in — which sorted by an opaque id
                // rather than by the name a reader can see. Now the path itself
                // sorts, through a correlated subquery, and searches, through a
                // whereHas, so the workaround and its closure are both gone.
                TextColumn::make('owner.name')
                    ->label('Owner')
                    ->sortable()
                    ->searchable()
                    // The closure that remains reads the PATH's own resolved
                    // state rather than reaching back through the record, which
                    // is the difference: the dash is presentation, where the old
                    // closure was doing the relation walk itself.
                    ->formatStateUsing(fn (mixed $state): string => is_string($state) && $state !== '' ? $state : '—')
                    ->url(fn (Project $record): ?string => $record->owner === null
                        ? null
                        : '/oriel-users?search='.urlencode($record->owner->name))
                    ->toggleable(isToggledHiddenByDefault: true),
                // The jsonPath() demo (core commit 275fbf7, ADR-0038 Q3):
                // metadata is cast through AsArrayObject, a CLASS cast that
                // Model::hasCast() cannot recognise by name, so the inference
                // that lets `checklist.*` above sort and search would refuse
                // this path. jsonPath() is the author's declaration that
                // metadata's head really is JSON, which lets the path still
                // compile to the `->` arrow form for sort and search.
                // ADR-0082: verticallyAlignStart(), and the rule-3(b) pass wrote
                // down what it MEASURED rather than what the member promises.
                // The axis only shows where a row is taller than its content,
                // and no table in this playground has a wrapping column, so at
                // the 49px rows here the difference is about four pixels. The
                // class lands and tailwind-merge drops the vendored align-middle
                // (asserted in the browser suite), so the mechanism is proven;
                // what is not demonstrated is a case where it matters, and that
                // is recorded rather than manufactured.
                TextColumn::make('metadata.region')
                    ->label('Region')
                    ->jsonPath()
                    ->verticallyAlignStart()
                    ->sortable()
                    ->searchable(),
                // ADR-0033 L2: a per-cell action. A full Action node, so the
                // confirmation dialog and the danger colour come from the
                // existing machinery rather than a cell-sized reimplementation.
                TextColumn::make('archived_at')
                    ->label('Archive')
                    ->formatStateUsing(fn (mixed $state): string => $state === null ? 'Archive' : 'Archived')
                    ->action(
                        Action::make('Archive this project')
                            ->action('/oriel-projects/{key}/archive')
                            ->color('danger')
                            ->requiresConfirmation()
                            ->modalHeading('Archive this project?')
                            ->modalDescription('It disappears from the active list. You can restore it later.'),
                    ),
            ])
            // ADR-0034: the filter exists to demonstrate the S1 invariant on a real
            // screen. Applying it narrows the rows AND the footer through the one
            // filteredQuery, so the two can never disagree.
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done']),
                // ADR-0080. Declaring it is what scopes the table: its BLANK
                // branch is a real query, so the default list shows live
                // projects only, and a reader opts into seeing the trash.
                TrashedFilter::make(),
            ])
            ->recordActions([
                // ADR-0080. Exactly ONE of these three is offered on any given
                // row, and the table never says which: each preset carries its
                // own per-record predicate and the server resolves them per row
                // into the reserved `_hiddenActions` key. Delete takes itself
                // away on an already-trashed project; the other two appear only
                // there. The labels, colours, verbs and confirmations are the
                // presets' own, so what is written here is the endpoint.
                RestoreAction::make()->action('/oriel-projects/{key}/restore'),
                ForceDeleteAction::make()->action('/oriel-projects/{key}/force'),
                DeleteAction::make()->action('/oriel-projects/{key}'),
            ])
            // ADR-0040 S1's illustration MOVED 2026-09-14 (ADR-0080): this
            // table now declares three bulk actions, so `selectable` no longer
            // rides its wire. The no-bulk-action case is illustrated by
            // app/Tables/QueryBuilderProjectsTable.php instead, and the rule is
            // pinned both ways in ../oriel/tests/TableSelectionTest.php. The
            // original note follows. This table
            // declares NO bulk action, so the checkbox column exists only
            // because the table asked for one, and the dispatch path is a plain
            // toolbar action that opted into the selection. It stays visible at
            // all times and disables itself while nothing is ticked, which is
            // what distinguishes it from a bulk action, which is revealed by a
            // selection instead.
            ->selectable()
            // ADR-0058. Declared WITHOUT a defaultGroup(), so the table opens
            // ungrouped and grouping is something the reader turns on: which is
            // also what keeps every table shipped before this one byte identical
            // until somebody asks for it.
            //
            // Two groups, chosen to exercise both halves of the ordering
            // verdict. status is a plain column, so its clause is a bare
            // `order by "status"`. owner.name is a RELATION path, and the
            // roadmap filed that branch as the one ADR-0045's vocabulary could
            // not reach; it compiles to the correlated subquery ADR-0055 D1
            // already built, with no new vocabulary member.
            ->groups([
                Group::make('status')->collapsible(),
                Group::make('owner.name')
                    ->label('Owner')
                    // The prefix is dropped here and kept on status above, so
                    // one demo shows both readings of v5's default.
                    ->titlePrefixedWithLabel(false)
                    ->getDescriptionFromRecordUsing(
                        fn (Project $record): ?string => $record->owner === null
                            ? 'Projects nobody owns yet'
                            : null,
                    ),
            ])
            // Declaring toolbarActions() opts OUT of the resource's default
            // create action (ListRecords only supplies a DEFAULT), so the
            // "New project" button is restated here rather than silently lost.
            ->toolbarActions([
                Action::make((string) trans('oriel::resources.create', ['label' => static::getModelLabel()]))
                    ->url(static::getUrl('create')),
                // The endpoint states a parameter of its OWN, which is the
                // shape the toolbar-state merge has to keep intact beside the
                // reader's filter. Spliced, the two collided into one corrupted
                // value; merged, each survives and this one wins over an
                // inherited parameter of the same name.
                Action::make('Archive selected')
                    ->action(route('oriel-projects.bulk-archive', absolute: false).'?source=toolbar')
                    ->accessSelectedRecords()
                    ->requiresConfirmation()
                    ->modalHeading('Archive the selected projects?')
                    ->modalDescription('This will archive the :count selected projects. This is a demo, so no change is saved.')
                    ->modalSubmitActionLabel('Archive')
                    ->modalCancelActionLabel('Keep them'),
                // ADR-0080's selection twins. No per-record predicate on these
                // and none is possible: a toolbar action is drawn once for the
                // whole table, so there is no row for one to vary against. v5
                // gates them on the trashed filter's state instead, which an
                // Oriel author expresses with an ordinary visible() reading the
                // request, since the schema is built per request.
                // BARE endpoints, and that is the point rather than an
                // oversight. These three carried a hand-built bulkUrl() that
                // appended this request's query string, written when ADR-0080's
                // own tests went red; the client appends the page's query string
                // too, so the two stacked and wrote a second "?" into the middle
                // of the trashed filter's value. Retired 2026-09-16 with the
                // merge that replaced the client's string splice.
                RestoreBulkAction::make()->action(route('oriel-projects.bulk-restore', absolute: false)),
                ForceDeleteBulkAction::make()->action(route('oriel-projects.bulk-force-delete', absolute: false)),
                DeleteBulkAction::make()->action(route('oriel-projects.bulk-delete', absolute: false)),
            ])
            // ADR-0075 D2: each row's link carries this table's own logical
            // query string, so the edit page it opens can resolve the set the
            // reader was looking at and offer its neighbours. Nothing is stored
            // anywhere; the URL is the state, exactly as it already is for the
            // list itself.
            // ADR-0082: the manager's own chrome. The MODAL layout is demoed
            // here rather than on the users table because this is the table
            // with enough toggleable columns for the two-column list to be
            // worth having; the users table keeps the dropdown, so both
            // layouts are reachable in one playground.
            // ADR-0097: both resets default to v5's header since 2026-09-23, and
            // the users table shows that. Here the MODAL manager puts its reset
            // in its footer after Apply, as v5's modal does whatever the setting,
            // and the filter form asks for the footer, so both positions stay
            // reachable side by side.
            ->columnManagerLayout(ColumnManagerLayout::Modal)
            ->columnManagerColumns(2)
            ->filtersResetActionPosition(FiltersResetPosition::Footer)
            ->columnManagerTriggerAction(fn (ColumnManagerTrigger $trigger): ColumnManagerTrigger => $trigger->label('Choose columns'))
            ->recordUrlCarriesState();
    }
}
