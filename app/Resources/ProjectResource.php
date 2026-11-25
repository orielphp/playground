<?php

namespace App\Resources;

use App\Exports\ProjectExporter;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Imports\ProjectImporter;
use App\Models\Project;
use App\Models\User;
use App\Resources\Pages\EditProject;
use App\Resources\Pages\ListProjects;
use App\Resources\Pages\ViewProject;
use App\Support\StackOptions;
use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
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
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\ExportBulkAction;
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
use Oriel\Oriel\Schema\Components\ImportAction;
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
 * List, Create, View, and Edit for projects from one class. Rows link to
 * VIEW rather than edit, matching v5's `['view', 'edit']` precedence.
 */
class ProjectResource extends Resource
{
    private const UPLOADS = [
        'brief_path' => ['public', 'project-briefs', false],
        'attachments' => ['public', 'project-attachments', true],
    ];

    protected static ?string $model = Project::class;

    protected static ?string $navigationIcon = 'folder-kanban';

    protected static ?string $navigationGroup = 'Work';

    protected static ?int $navigationSort = 10;

    // A neutral badge: no colour.
    public static function getNavigationBadge(): ?string
    {
        return (string) Project::query()->count();
    }

    protected static ?string $storeRequest = StoreProjectRequest::class;

    protected static ?string $updateRequest = UpdateProjectRequest::class;

    // The record title names a project on its Edit and View pages and in a search result, and
    // makes `name` the searchable attribute without a getGloballySearchableAttributes() of its own.
    protected static ?string $recordTitleAttribute = 'name';

    // Archived projects are excluded from search results but still listed
    // in the table: the two queries are separate on purpose.

    /**
     * Aliased because `Builder` in this file is already the Oriel form field.
     *
     * @return EloquentBuilder<covariant EloquentModel>
     */
    public static function getGlobalSearchEloquentQuery(): EloquentBuilder
    {
        return parent::getGlobalSearchEloquentQuery()->whereNull('archived_at');
    }

    /**
     * Without this, Laravel's SoftDeletingScope stays on the record-binding
     * query and a trashed project 404s on view, edit, restore and force
     * delete. Deliberately opt-in per resource rather than automatic,
     * matching v5. Does not affect the table's own query (see TrashedFilter).
     *
     * @return list<class-string<Scope<covariant \Illuminate\Database\Eloquent\Model>>>
     */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    /**
     * "Edit" navigates (a real anchor to the edit page, distinct from the
     * result's own link, which prefers view). "Archive" mutates, posting
     * through the same route the table's own cell action uses.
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
     * Only the pages that carry a relation manager are repointed to app
     * subclasses; the rest keep the generic ones.
     *
     * @return array<string, class-string>
     */
    public static function getPages(): array
    {
        return [
            ...parent::getPages(),
            'index' => ListProjects::class,
            'view' => ViewProject::class,
            'edit' => EditProject::class,
        ];
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Grid::make(2)->schema([
                Section::make('Overview')
                    ->description('What the project is and where it stands')
                    ->schema([
                        TextEntry::make('name'),
                        // Same badge/colour trait as the table column above.
                        TextEntry::make('status')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'done' => 'success',
                                'active' => 'info',
                                default => 'gray',
                            }),
                        // placeholder() is needed: without it a null due date renders nothing.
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
                        TextEntry::make('budget')->money('USD')->weight('semibold')->placeholder('Unbudgeted'),
                        TextEntry::make('owner.name')
                            ->label('Owner')
                            ->icon('user')
                            ->copyable()
                            ->copyMessage('Owner name copied')
                            ->placeholder('Unassigned'),
                        ImageEntry::make('owner.avatar')->label('Owner avatar')->circular()->size(24)->placeholder('No avatar')->extraImgAttributes(['data-testid' => 'owner-avatar-img', 'data-demo-bag' => 'img']),
                        TextEntry::make('tags')->bulleted()->limitList(3)->expandableLimitedList(),
                        TextEntry::make('description')
                            ->label('Summary')
                            ->words(8)
                            ->size('sm')
                            ->placeholder('No description'),
                        TextEntry::make('created_at')->label('Created')->since()->dateTimeTooltip(),
                        // Rich content is sanitized server-side before this renders it as HTML.
                        TextEntry::make('body')
                            ->label('Body')
                            ->html()
                            // Resolved on the server before sanitizing, so a value reaches the page through the same belts.
                            ->mergeTags(fn (Project $record): array => [
                                'name' => $record->name,
                                'owner' => fn (): string => $record->owner->name ?? 'Unassigned',
                                'status' => ucfirst((string) $record->status),
                            ])
                            ->placeholder('No body'),
                    ]),
            ]),
            // Highlighting happens server-side; markup carries both themes inline, so no theme choice is needed here.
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
                    RepeatableEntry::make('checklist.items')
                        ->label('Steps as contained cards')
                        ->grid(2)
                        ->placeholder('No steps yet')
                        ->schema([
                            TextEntry::make('label')->label('Step')->weight('medium'),
                            TextEntry::make('state')->label('Status'),
                        ]),
                    // contained(false) opts out of the default above, for comparison.
                    RepeatableEntry::make('checklist.items')
                        ->label('Steps, uncontained')
                        ->contained(false)
                        ->placeholder('No steps yet')
                        ->schema([
                            TextEntry::make('label')->label('Step'),
                        ]),
                    RepeatableEntry::make('checklist.items')
                        ->label('Steps')
                        ->placeholder('No steps yet')
                        // One column per child entry, paired by position.
                        ->table([
                            TableColumn::make('Step'),
                            TableColumn::make('Status')->width('10rem'),
                        ])
                        ->schema([
                            // Labels go sr-only at the wide breakpoint (the table heading names the column) and stay visible below it.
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
     * Shared by the form and `ProjectMarkdownController`, which rebuilds this
     * to reach `validateFileAttachment()`'s accepted types/size and
     * `renderPreview()`'s endpoint check; building it inline in the
     * controller would let those drift from the form's declarations.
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
     * Built through one factory shared with the attachment endpoint, for the
     * same reason as `descriptionEditor()`: inlining it in the controller
     * would let accepted types and size drift from the form's declarations.
     */
    public static function bodyEditor(): RichEditor
    {
        return RichEditor::make('body')
            ->label('Body')
            ->placeholder('Format directly here. Bold, headings, alignment, a table, an image.')
            ->helperText('What you type is stored as HTML, verbatim. It is sanitized where it is displayed, not on the way in.')
            ->fileAttachmentsUsing('/oriel-projects/rich/attachments')
            ->fileAttachmentsAcceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
            ->fileAttachmentsMaxSize(2048)
            // Private: each fill and render signs a fresh temporary URL through the disk's own signed route.
            ->fileAttachmentsDisk('local')
            ->fileAttachmentsDirectory('rich-attachments')
            ->fileAttachmentsVisibility('private')
            ->mergeTags(['name' => 'Project name', 'owner' => 'Owner', 'status' => 'Status']);
    }

    public static function form(Form $form): Form
    {
        // One form serves both Create and Edit; the Edit page fills it from the record.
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
                            // Visual hint only; the accessible name comes from the label, not this placeholder.
                            ->placeholder('Pick a date')
                            ->native(false)
                            ->captionLayout('month-and-year'),
                        // Searchable by name or email; email is used for matching only, never shown as a label.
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
                            ->optionModalSubmitActionLabel('Add person')
                            ->optionModalWidth(Width::TwoExtraLarge)
                            ->editOptionForm([
                                TextInput::make('name')->label('Name')->required(),
                                TextInput::make('email')->label('Email')->required(),
                            ])
                            ->editOptionUrl('/oriel-projects-owners/{key}')
                            ->editOptionModalHeading('Edit person'),
                        // preload(): options ship with the node, so opening this select makes no request (unlike owner_id above, which is lazy/searchable-only).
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
                        self::descriptionEditor(),
                        self::bodyEditor(),
                        // nestedRecursiveRules() applies to each `tags.*` value (v5's `{name}.*` rules).
                        TagsInput::make('tags')
                            ->label('Tags')
                            ->placeholder('Add a tag')
                            ->rules(['array', 'max:8'])
                            ->nestedRecursiveRules(['string', 'max:50'])
                            ->suggestions(['sdui', 'laravel', 'vue', 'wire', 'demo', 'internal']),
                        // The FormRequest's `in:` rule is the actual whitelist; the options endpoint and static list don't grant trust.
                        Select::make('stack')
                            ->label('Stack')
                            ->placeholder('Add a technology')
                            ->options(StackOptions::POPULAR)
                            ->multiple()
                            ->rules(['array', 'max:10'])
                            ->searchDebounce(300)
                            ->optionsUrl(fn (): string => route('oriel-projects.stack-options', absolute: false)),
                        // disk() only affects how the edit form resolves the existing value for display; final storage is decided in the mutate hooks below.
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
            Section::make('Checklist')
                ->description('A repeater over the JSON column the view page reads')
                ->schema([
                    Repeater::make('checklist_items')
                        ->label('Steps')
                        ->helperText('Reorder these after a failed submit: each message follows its own row.')
                        ->addActionLabel('Add step')
                        // Returning null (not a placeholder string) lets the renderer fall back to positional numbering.
                        ->itemLabel(fn (array $state): ?string => is_string($state['label'] ?? null) && $state['label'] !== ''
                            ? $state['label']
                            : null)
                        ->reorderable()
                        ->collapsible()
                        ->cloneable()
                        ->truncateItemLabel(false)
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
                            // Submits nested under `checklist_items.{i}.meta`.
                            KeyValue::make('meta')
                                ->label('Notes')
                                ->keyLabel('Attribute')
                                ->valueLabel('Detail')
                                ->rules(['array', 'max:4'])
                                ->nestedRecursiveRules(['string', 'max:60'])
                                ->addActionLabel('Add note'),
                        ]),
                ]),

            Section::make('Attendees')
                ->description('A simple repeater: one field, a flat list, no item chrome')
                ->schema([
                    Repeater::make('attendee_emails')
                        ->label('Attendee emails')
                        ->helperText('Each row is one value; the list submits flat.')
                        ->addActionLabel('Add attendee')
                        ->reorderable()
                        ->cloneable()
                        // 0 by default: a blank required row would fail validation on an untouched submit.
                        ->defaultItems(0)
                        ->maxItems(5)
                        // simple(): validates the template field's rules against each list element.
                        ->simple(TextInput::make('email')->label('Attendee email')->required()->rules(['email', 'max:120'])),
                ]),

            // The Amount column's heading stays even when a row's field is hidden (kind=note).
            Section::make('Budget')
                ->description('A table repeater: rows under headings, one column per field')
                ->schema([
                    Repeater::make('budget_lines')
                        ->label('Budget lines')
                        ->addActionLabel('Add line')
                        ->reorderable()
                        ->cloneable()
                        // 0 by default, same reason as attendees above.
                        ->defaultItems(0)
                        ->maxItems(8)
                        ->schema([
                            TextInput::make('item')->label('Item')->required()->rules(['string', 'max:120'])->placeholder('Venue hire'),
                            Select::make('kind')
                                ->label('Kind')
                                ->placeholder('Pick a kind')
                                ->options(['material' => 'Material', 'service' => 'Service', 'note' => 'Note'])
                                ->live(),
                            // visible() also scopes validation: a hidden amount key is excluded from the payload entirely.
                            TextInput::make('amount')
                                ->label('Amount')
                                ->placeholder('1200')
                                ->rules(['numeric'])
                                ->visible(fn (Get $get): bool => $get('kind') !== 'note'),
                        ])
                        ->table([
                            RepeaterTableColumn::make('Item'),
                            RepeaterTableColumn::make('Kind')->width('11rem'),
                            RepeaterTableColumn::make('Amount')->alignment('end')->width('8rem'),
                        ]),
                ]),

            // Block fields nest one level deeper: `content.{i}.data.{field}`.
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
                                // maxItems(1): the picker greys this block out once used, rather than refusing on submit.
                                ->maxItems(1)
                                ->schema([
                                    Textarea::make('quote')->label('Quote')->required()->rules(['string', 'max:500']),
                                    TagsInput::make('sources')->label('Sources')->rules(['array']),
                                ]),
                        ])
                        ->reorderable()
                        ->collapsible()
                        ->cloneable()
                        // Menu width derives from the column count (v5's own coupling).
                        ->blockPickerColumns(2)
                        ->addBetweenAction()
                        ->maxItems(6),
                ]),
        ]);
    }

    /**
     * A pending token's file moves out of the temporary store only after the save commits, because a
     * resource page saves in a transaction and a file moved inside it stays moved when the save is
     * refused. A retained token (field left untouched on edit) returns the path it already had.
     *
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordCreation(array $data): EloquentModel
    {
        [$data, $claims] = self::holdUploadClaims($data);

        $record = parent::handleRecordCreation($data);

        DB::afterCommit(static fn () => $record->update($claims()));

        return $record;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordUpdate(EloquentModel $record, array $data): EloquentModel
    {
        [$data, $claims] = self::holdUploadClaims($data);

        parent::handleRecordUpdate($record, $data);

        DB::afterCommit(static fn () => $record->update($claims()));

        return $record;
    }

    /**
     * Verifies every submitted token now, so a forged one refuses the save, and returns the data
     * without the upload fields plus the closure that claims them once the save has committed.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: Closure(): array<string, mixed>}
     */
    private static function holdUploadClaims(array $data): array
    {
        $held = [];

        foreach (self::UPLOADS as $field => [$disk, $directory, $multiple]) {
            $tokens = array_values(array_filter(Arr::wrap($data[$field] ?? null), static fn (mixed $token): bool => is_string($token) && $token !== ''));

            foreach ($tokens as $token) {
                if (Upload::verify($token, $field) === null) {
                    throw new InvalidArgumentException('This upload token is not valid for the ['.$field.'] field.');
                }
            }

            unset($data[$field]);

            $held[$field] = [$tokens, $disk, $directory, $multiple];
        }

        return [$data, static function () use ($held): array {
            $claimed = [];

            foreach ($held as $field => [$tokens, $disk, $directory, $multiple]) {
                $paths = array_map(static fn (string $token): string => Upload::claim($token, $field, $disk, $directory), $tokens);

                $claimed[$field] = $multiple ? $paths : ($paths[0] ?? null);
            }

            return $claimed;
        }];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(Project::query())
            ->columns([
                // name/status have no label(): the header derives from the key.
                // name stays plain (not editable): a control inside the row's anchor <a> would be unusable.
                TextColumn::make('name')->searchable()->sortable(),
                // Posts to the shared cell route; the server checks the column name against its own whitelist.
                ToggleColumn::make('is_featured')
                    ->label('Featured')
                    // name() is required for reka's SwitchRoot to emit a hidden native input, so it submits with the form.
                    ->name('is_featured')
                    ->alignCenter()
                    ->updateStateUsing('/oriel-projects/{key}/cell', 'patch'),
                // Declared options are the server-side whitelist too: a value outside them is refused before rules run.
                // Per-row: allowed next statuses depend on the row's current status. The same closure is re-run server-side by Table::validateEdit() to check the submitted value was actually on offer.
                SelectColumn::make('status')
                    ->options(fn (Project $record): array => match ($record->status) {
                        'planned' => ['planned' => 'Planned', 'active' => 'Active'],
                        'active' => ['active' => 'Active', 'done' => 'Done'],
                        default => ['done' => 'Done'],
                    })
                    ->selectablePlaceholder(false)
                    ->updateStateUsing('/oriel-projects/{key}/cell', 'patch')
                    ->rules(['required'])
                    // Runs server-side; the client can't derive the new tooltip, so the handler must re-serialize the cell after an edit.
                    ->tooltip(fn (mixed $state): string => match ($state) {
                        'active' => 'In flight right now',
                        'done' => 'Finished and closed out',
                        default => 'Not started yet',
                    })
                    // Options above can't express this: it depends on the tasks relation, not the row's own column.
                    // Throwing ValidationException gives the same 422 as a failed rule, so the cell reverts with no extra client handling.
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
                    // Writes a sibling column (archived_at); the response only re-serializes the status cell, so the archive cell shows stale until the next render.
                    ->afterStateUpdated(function (mixed $state, Project $record): void {
                        if ($state !== 'done') {
                            return;
                        }

                        $record->forceFill(['archived_at' => now()])->save();
                    }),
                // rules() here is a deliberate divergence from forms (where the FormRequest is the sole authority).
                // optionsUrl resolves through Table::editOptions() using this same closure, so the offered list and the accepted list are one declaration.
                // getOptionLabelUsing names the current reviewer with no extra request.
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
                    // 250ms, shorter than v5's form-field default: a cell edit is a smaller commitment than a form field.
                    ->searchableOptions()
                    ->optionsSearchDebounce(250)
                    ->getOptionLabelUsing(fn (Project $record): ?string => $record->reviewer?->name)
                    ->placeholder('Unassigned')
                    // Divergence from v5 (no create-option support on SelectColumn there); the created option still commits through this column's own edit endpoint, so the per-row whitelist still applies.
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
                    ->extraInputAttributes(['data-testid' => 'code-control', 'data-demo-bag' => 'input'])
                    ->rules(['nullable', 'string', 'max:8']),
                // Summarizers run against the same filtered query as the rows, so the filter above narrows the footer too.
                // money() formats at serialization; the underlying column stays an integer so sorting is unaffected.
                TextColumn::make('budget')
                    ->label('Budget')
                    ->money('USD')
                    ->alignEnd()
                    ->sortable()
                    ->summarize([
                        Sum::make()->label('Total')->money('USD'),
                        Average::make()->label('Average')->money('USD'),
                    ]),
                // Avatars are named by index: the source is a generated data URI, nothing else identifies which face is which.
                ImageColumn::make('collaborator_avatars')
                    ->label('Collaborators')
                    ->circular()
                    ->size(24)
                    ->stacked()
                    ->limit(3)
                    ->limitedRemainingText()
                    ->extraImgAttributes(['data-testid' => 'collaborator-img', 'data-demo-bag' => 'img'])
                    ->alt(fn (Project $record, int $index): string => $record->collaborator_names[$index] ?? 'Collaborator'),
                // wrapHeader() lets the heading wrap to a second line instead of widening the whole column; width() then pins the column to fit both.
                TextColumn::make('metadata.retainer_cents')
                    ->label('Retainer (EUR)')
                    ->money('EUR', divideBy: 100)
                    ->width('7rem')
                    ->wrapHeader()
                    ->alignEnd(),
                // The ring keeps white/near-black swatches visible against the table background.
                ColorColumn::make('colour')
                    ->label('Colour')
                    ->alt(fn (mixed $state, Project $record): string => $record->name.' colour, '.$state)
                    ->copyable()
                    ->copyMessage('Copied the colour'),
                // Hidden by default (fits the table at common widths); still one click away via the column manager.
                TextColumn::make('due_date')->label('Due')->date()->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                // Hidden by default like due date above; the count still queries server-side either way since the toggle is client-only.
                TextColumn::make('tasks_count')
                    ->label('Tasks')
                    ->counts('tasks')
                    ->alignEnd()
                    ->sortable()
                    ->summarize(Sum::make()->label('Total'))
                    ->toggleable(isToggledHiddenByDefault: true),
                // Per-cell link (separate from the row's own anchor on `name`); resolves to null (unlinked) when there's no owner.
                TextColumn::make('owner.name')
                    ->label('Owner')
                    ->sortable()
                    ->searchable()
                    // Reads the resolved path state directly (not the record); the dash is presentation only.
                    ->formatStateUsing(fn (mixed $state): string => is_string($state) && $state !== '' ? $state : '—')
                    ->url(fn (Project $record): ?string => $record->owner === null
                        ? null
                        : '/oriel-users?search='.urlencode($record->owner->name))
                    ->toggleable(isToggledHiddenByDefault: true),
                // jsonPath() is required here: metadata is cast via AsArrayObject (a class cast Model::hasCast() can't recognise by name), so path inference for sort/search would otherwise refuse it.
                TextColumn::make('metadata.region')
                    ->label('Region')
                    ->jsonPath()
                    ->verticallyAlignStart()
                    ->sortable()
                    ->searchable(),
                // A full Action node (not a bespoke cell control) so confirmation dialog and danger colour reuse existing machinery.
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
            // Filtering narrows the footer too: both rows and summaries read the same filteredQuery.
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done']),
                // TrashedFilter's blank branch is a real query too, so the default list is live-only until a reader opts into the trash.
                TrashedFilter::make(),
            ])
            ->recordActions([
                // Only one of these three ever shows per row; the server resolves which via the reserved `_hiddenActions` key.
                RestoreAction::make()->action('/oriel-projects/{key}/restore'),
                ForceDeleteAction::make()->action('/oriel-projects/{key}/force'),
                DeleteAction::make()->action('/oriel-projects/{key}'),
            ])
            ->selectable()
            // No defaultGroup(): opens ungrouped until a reader turns it on.
            // owner.name is a relation path; it groups via the same correlated-subquery compilation used for sort/search.
            ->groups([
                Group::make('status')->collapsible(),
                Group::make('owner.name')
                    ->label('Owner')
                    ->titlePrefixedWithLabel(false)
                    ->getDescriptionFromRecordUsing(
                        fn (Project $record): ?string => $record->owner === null
                            ? 'Projects nobody owns yet'
                            : null,
                    ),
            ])
            // "New project" isn't declared here: it's the list page's own header action. The export
            // and the import post to routes ProjectResource::routes() registers.
            ->headerActions([
                ExportAction::make()->exporter(ProjectExporter::class)->columnMappingColumns(2),
                ImportAction::make()->importer(ProjectImporter::class),
            ])
            ->toolbarActions([
                // The `?source=toolbar` param must be merged with (not overwritten by) the reader's filter state, or the two collide into one corrupted value.
                Action::make('Archive selected')
                    ->action(route('oriel-projects.bulk-archive', absolute: false).'?source=toolbar')
                    ->accessSelectedRecords()
                    ->requiresConfirmation()
                    ->modalHeading('Archive the selected projects?')
                    ->modalDescription('This will archive the :count selected projects. This is a demo, so no change is saved.')
                    ->modalSubmitActionLabel('Archive')
                    ->modalCancelActionLabel('Keep them'),
                // No per-record predicate is possible here (drawn once for the whole table); gate visibility with visible() reading the request instead, unlike v5's per-filter-state gating.
                RestoreBulkAction::make()->action(route('oriel-projects.bulk-restore', absolute: false)),
                ForceDeleteBulkAction::make()->action(route('oriel-projects.bulk-force-delete', absolute: false)),
                DeleteBulkAction::make()->action(route('oriel-projects.bulk-delete', absolute: false)),
                ExportBulkAction::make()->exporter(ProjectExporter::class),
            ])
            // Row links carry the table's query string so the edit page can resolve the set the reader was browsing and offer neighbours.
            ->columnManagerLayout(ColumnManagerLayout::Modal)
            ->columnManagerColumns(2)
            ->filtersResetActionPosition(FiltersResetPosition::Footer)
            ->filtersResetAction(fn (string $default): string => 'Clear the form')
            ->columnManagerTriggerAction(fn (ColumnManagerTrigger $trigger): ColumnManagerTrigger => $trigger->label('Choose columns'))
            ->recordUrlCarriesState()
            ->extraRecordLinkAttributes(['data-testid' => 'project-row-link', 'data-demo-bag' => 'record-link']);
    }
}
