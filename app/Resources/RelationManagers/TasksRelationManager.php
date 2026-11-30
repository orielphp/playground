<?php

namespace App\Resources\RelationManagers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Project;
use App\Models\Task;
use App\Resources\ProjectResource;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Configurations\ReorderTrigger;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Support\SortExpression;
use Override;

/**
 * A project's tasks, managed from its Edit page and shown read-only on its View page. The table
 * carries its query string identity (`tasks`), so its state nests under `tasks[...]` and cannot
 * collide with the projects table on the same URL; the base class applies it, as v5 auto-assigns
 * one to every relation manager.
 */
class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = StoreTaskRequest::class;

    protected static ?string $updateRequest = UpdateTaskRequest::class;

    /**
     * The child table, the pure column and filter declaration: the mutation URLs need `$parent`,
     * so the caller adds them through withActions(), which also lets the read-only View page
     * render the same table minus the actions.
     */
    public function table(Table $table): Table
    {
        return $table
            ->columns(self::columns(null))
            ->filters([
                SelectFilter::make('done')
                    ->label('Status')
                    ->options(['1' => 'Done', '0' => 'Open']),
            ])
            // Soonest first, an undated task sitting by its age: coalesce falls back to created_at
            // for tasks with no due date, a real order rather than a bucket. Sorting by the Due
            // header means something else (see its sortUsing()): undated rows go to the end.
            ->defaultSort(SortExpression::coalesce('due_date', 'created_at')->ascending())
            ->defaultPaginationPageOption(5)
            // "All" is offered here and not on the Projects index: a project's task list is
            // bounded by the project, so every matching row is a safe page, where an unbounded
            // top-level index is where not to offer it.
            ->paginationPageOptions([5, 10, 25, 'all'])
            ->emptyStateHeading('No tasks yet')
            ->emptyStateDescription('Add the first one to get started.');
    }

    /**
     * The column list for both variants. `done` differs: on the View page it is a read-only badge;
     * on the Edit page an editable toggle on this parent's cell endpoint, whose handler answers
     * with a region refresh so the Completed summary recomputes. An endpoint-less toggle on the
     * read-only page would render inert, and an inert control that looks interactive is worse than
     * a badge.
     *
     * @return list<Column>
     */
    private static function columns(?Project $parent): array
    {
        // Both variants summarize the same way: a summary derives from the filtered query the rows
        // come from, so filtering to Open narrows the footer too.
        $completed = [Sum::make()->label('Completed')];

        return [
            TextColumn::make('title')->searchable()->sortable(),
            $parent === null
                ? TextColumn::make('done')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => $state ? 'Done' : 'Open')
                    ->color(fn (mixed $state): string => $state ? 'success' : 'gray')
                    ->summarize($completed)
                // A checkbox rather than a switch, which is what "done" is: a screen reader hears
                // `role="checkbox"` and a keyboard gets the checkbox contract. The endpoint,
                // instant commit and summary are the toggle's. name() gives it a hidden native
                // input, which neither boolean primitive emits without one.
                : CheckboxColumn::make('done')
                    ->label('Done')
                    ->name('done')
                    ->alignCenter()
                    ->updateStateUsing(
                        sprintf('/oriel-projects/%s/tasks/{key}/cell', $parent->id),
                        'patch',
                    )
                    ->summarize($completed),
            // A column has no placeholder() (an Entry concern), so an unset due date formats to a
            // dash here. The date formatting lives inside this closure: formatStateUsing is one
            // slot and the last write wins, so ->date()->formatStateUsing() would discard the date
            // formatter.
            TextColumn::make('due_date')
                ->label('Due')
                // sortUsing() states what ordering by this column means: undated tasks go last
                // either way, since they are unscheduled, not earliest or latest. The closure gets
                // the resolved direction and returns an expression; it never sees the builder, so
                // there is no SQL here to get wrong.
                ->sortable(sortUsing: fn (string $direction): SortExpression => SortExpression::column('due_date')
                    ->{$direction === 'desc' ? 'descending' : 'ascending'}()
                    ->nullsLast())
                ->formatStateUsing(fn (CarbonInterface|string|null $state): string => $state === null
                    ? '—'
                    : Carbon::parse($state)->format('M j, Y')),
        ];
    }

    /**
     * The create and edit modal schema, declared once and spread onto both actions through
     * fields(). form() is optional on the base, as in v5; this manager uses it as the one place
     * its modal fields are written.
     */
    public function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    /** @return list<Component> The modal fields, shared by the create and edit actions. */
    public static function fields(): array
    {
        return [
            TextInput::make('title')->label('Title')->placeholder('What needs doing')->required()
                // Reads the row's record, so the edit modal is drawn once it names its row.
                ->helperText(fn (?Task $record): ?string => $record?->done ? 'Completed. Saving keeps it completed.' : null),
            DatePicker::make('due_date')->label('Due date')->placeholder('Pick a date')->native(false),
            // A repeater in a relation manager's modal form, starting empty rather than with
            // defaultItems(), because the empty repeater is the drag-binding case worth pinning
            // and a pre-populated create modal would change what existing tests submit.
            Repeater::make('steps_items')
                ->label('Steps')
                ->addActionLabel('Add step')
                ->itemLabel(fn (array $state, ?int $index): ?string => is_string($state['body'] ?? null) && $state['body'] !== ''
                    ? $state['body']
                    : null)
                ->reorderable()
                ->cloneable()
                ->defaultItems(0)
                ->maxItems(4)
                ->schema([
                    TextInput::make('body')->label('Step')->placeholder('What this step is'),
                    Select::make('owner')
                        ->label('Owner')
                        ->placeholder('Anyone')
                        ->options(['ana' => 'Ana', 'bo' => 'Bo']),
                ]),
        ];
    }

    /** The edit page draws this table, and the prefill read finds the edit modal on it. */
    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof Project ? static::editableTable($parent) : static::getTable($parent);
    }

    /**
     * The editable table: the declaration above plus every mutation action, each on this parent's
     * routes. Beside the read-only variant so the two differ only in the action set, which the
     * View page's suppression pin asserts against the Edit page's positive control.
     */
    public static function editableTable(Project $parent): Table
    {
        $resource = ProjectResource::class;

        return static::getTable($parent)
            // The editable variant swaps in the writable `done` toggle; see
            // columns() for why the two variants differ there.
            ->columns(self::columns($parent))
            // Reordering on the editable variant only, and these two calls are the whole authoring
            // surface: reorderable() names the sequence column, reorderUsing() the app-owned
            // route. The read-only page gets neither, as with `done`: read-only means no write
            // endpoint reaches the client.
            ->reorderable('position')
            ->reorderUsing(
                sprintf('/oriel-projects/%s/tasks/reorder', $parent->id),
                'patch',
            )
            // The mode toggle's chrome per state, in this table's vocabulary. The closure runs
            // once per state with that state's resolved default, so both answers read together.
            // The trigger takes a label and an icon only, not an Action: Oriel's toggle is a real
            // button with aria-pressed, which Filament's icon button has nowhere to carry.
            ->reorderRecordsTriggerAction(
                fn (ReorderTrigger $trigger, bool $isReordering): ReorderTrigger => $isReordering
                    ? $trigger->label('Save this order')->icon('circle-check')
                    : $trigger->label('Rearrange tasks')->icon('chevrons-up-down'),
            )
            // Grouping and reordering on the one table that can do both. The pair is legal, as in
            // v5: the two take turns, grouping stepping aside while reorder mode is on.
            //
            // `done` is boolean, so its raw keys and titles would be 0 and 1;
            // getTitleFromRecordUsing() makes them read. The closure runs on the server, since a
            // closure cannot travel on a wire, so the finished title is what reaches the client.
            ->groups([
                Group::make('done')
                    ->label('Progress')
                    ->titlePrefixedWithLabel(false)
                    ->collapsible()
                    ->getTitleFromRecordUsing(
                        fn (Task $record): string => $record->done ? 'Completed' : 'Outstanding',
                    ),
            ])
            ->toolbarActions([
                Action::make('New task')
                    ->action(static::getUrl($resource, 'store', $parent))
                    ->modalHeading('New task')
                    ->modalSubmitActionLabel('Create task')
                    ->schema(static::fields()),
                BulkAction::make('Delete selected')
                    ->action(static::getUrl($resource, 'bulkDestroy', $parent))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Delete the selected tasks?'),
            ])
            ->recordActions([
                Action::make('Edit')
                    ->key('edit-task')
                    ->action(static::getUrl($resource, 'update', $parent))
                    ->method('put')
                    ->modalHeading('Edit task')
                    ->modalSubmitActionLabel('Save changes')
                    ->prefill()
                    ->schema(static::fields())
                    // v5's before() hook: checked after validation, it halts the save, so the
                    // modal stays open with what the reader typed and the danger toast says why.
                    ->before(function (Action $action, array $data, Task $record) use ($parent): void {
                        if ($parent->tasks()->whereKeyNot($record->getKey())->where('title', $data['title'] ?? null)->exists()) {
                            Notification::make()->title('Another task of this project has that title')->danger()->send();

                            $action->halt();
                        }
                    })
                    // Actions in the modal's content take the row too, and their mounts read it: a
                    // task with no SAVED due date declines, painted on the modal's own Due date
                    // field, since the reminder is scheduled from the stored task.
                    ->modalContent([
                        // In a Flex, as v5's Actions::make() lays actions out: side by side at
                        // their own width, since a Flex child grows unless told not to.
                        Flex::make([
                            // A content modal with no form naming its row on its mount pass: it
                            // draws the stored task and submits nothing.
                            Action::make('Preview the reminder')
                                ->key('preview-reminder')
                                ->color('gray')
                                ->grow(false)
                                ->modalHeading('Reminder preview')
                                ->mountUsing(function (?Task $record): void {
                                    if ($record?->due_date === null) {
                                        throw ValidationException::withMessages([MountedAction::REQUEST_KEY.'.0.due_date' => 'Save a due date on the task before previewing its reminder.']);
                                    }
                                })
                                ->modalContent([
                                    Text::make()->content(fn (?Task $record): string => $record?->due_date === null
                                        ? 'This task has no saved due date.'
                                        : sprintf('"%s" will be flagged on %s.', $record->title, Carbon::parse((string) $record->due_date)->format('M j, Y'))),
                                    // An opener whose visible() reads the task it is lent: what it
                                    // opens names the task's row, so it is asked again on every
                                    // round trip under it.
                                    Action::make('Follow up')
                                        ->key('follow-up')
                                        ->color('gray')
                                        ->visible(fn (Task $record): bool => ! $record->done)
                                        ->modalContent([
                                            Action::make('Draft a follow-up')
                                                ->key('draft-follow-up')
                                                ->color('gray')
                                                ->mountUsing(fn (): null => null)
                                                ->modalContent([Text::make('A follow-up is drafted here. Nothing is saved.')]),
                                        ]),
                                ]),
                            Action::make('Schedule a reminder')
                                ->key('remind-task')
                                ->color('gray')
                                ->grow(false)
                                ->action(sprintf('/oriel-projects/%s/tasks/{key}/remind', $parent->id))
                                ->requiresConfirmation()
                                ->modalHeading('Schedule a reminder?')
                                ->modalDescription('The task is flagged on its due date.')
                                ->modalSubmitActionLabel('Schedule')
                                // A confirmation draws its content as any modal does; withheld
                                // until it names its row, it draws it off its mount answer.
                                ->modalContent([
                                    Text::make()->content(fn (?Task $record): string => sprintf('"%s" is due %s.', $record?->title, $record?->due_date === null ? 'never' : Carbon::parse((string) $record->due_date)->format('M j, Y'))),
                                ])
                                ->mountUsing(function (?Task $record): void {
                                    if ($record?->due_date === null) {
                                        throw ValidationException::withMessages([MountedAction::REQUEST_KEY.'.0.due_date' => 'Save a due date on the task before scheduling a reminder.']);
                                    }
                                }),
                            // A table inside the row's modal names that outer row too: its Peek's
                            // round trip names the task beside the project, so this action's
                            // visible(), which reads the task and hides it for a finished one, is
                            // asked of that task before the project is answered.
                            Action::make('Compare projects')
                                ->key('compare-projects')
                                ->color('gray')
                                ->grow(false)
                                ->visible(fn (Task $record): bool => ! $record->done)
                                ->modalHeading('Compare with other projects')
                                ->modalContent([
                                    Table::make('compare-projects')
                                        ->queryStringIdentifier('compare')
                                        ->query(Project::query())
                                        ->columns([TextColumn::make('name')->label('Project')])
                                        ->recordActions([
                                            // Code the page runs on its call route, naming the task row this table sits in.
                                            Action::make('Shortlist')
                                                ->key('shortlist-project')
                                                ->color('gray')
                                                ->action(fn (Project $record): mixed => Notification::make()->title("{$record->name} shortlisted")->success()->send()),
                                            Action::make('Peek')
                                                ->key('peek-project')
                                                ->color('gray')
                                                ->mountUsing(fn (?Project $record): null => null)
                                                ->modalContent([Text::make()->content(fn (?Project $record): string => sprintf('%s has %d tasks.', $record?->name, $record?->tasks()->count() ?? 0))]),
                                            // Fetches nothing of its own, but its live field
                                            // round-trips under "Compare projects", whose visible()
                                            // reads the task, so it names its row for the page to
                                            // lend that task.
                                            Action::make('Draft a pitch')
                                                ->key('pitch-project')
                                                ->color('gray')
                                                // Its live field validates here on blur; no submit
                                                // is drawn.
                                                ->action('/oriel-projects/{key}/pitch')
                                                ->modalSubmitAction(false)
                                                ->schema([
                                                    TextInput::make('angle')
                                                        ->label('Angle')
                                                        ->live()
                                                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('pitch', blank($state) ? '' : 'Pitch: '.$state)),
                                                    TextInput::make('pitch')->label('Pitch')->disabled(),
                                                ]),
                                        ]),
                                ]),
                            // An opener holding its own record, the project, lends it to what its
                            // modal draws in place of the task, as v5's prepareModalAction() does:
                            // the count below is typed to the project, so a task would not do.
                            Action::make('About the project')
                                ->key('about-project')
                                ->color('gray')
                                ->grow(false)
                                ->record($parent)
                                ->modalContent([
                                    Text::make()->content(fn (Project $record): string => sprintf('This task belongs to %s.', $record->name)),
                                    Action::make('Count its tasks')
                                        ->key('count-project-tasks')
                                        ->color('gray')
                                        ->mountUsing(fn (Project $record): null => null)
                                        ->modalContent([
                                            Text::make()->content(fn (Project $record): string => sprintf('%s has %d tasks.', $record->name, $record->tasks()->count())),
                                        ]),
                                ]),
                        ]),
                    ]),
                Action::make('Delete')
                    ->action(static::getUrl($resource, 'destroy', $parent))
                    ->method('delete')
                    ->color('danger')
                    ->requiresConfirmation(),
            ]);
    }

    /**
     * The read-only variant for the View page: no actions declared, which is the whole
     * implementation (v5 denies every mutating action's authorization; here nothing was declared
     * to deny). `done` is a badge here and a toggle there, the same suppression: read-only means
     * no write endpoint reaches the client.
     */
    public static function readOnlyTable(Project $parent): Table
    {
        return static::getTable($parent);
    }

    /** @return array<string, mixed> */
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['done' => false];
    }
}
