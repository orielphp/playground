<?php

namespace App\Resources\RelationManagers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Project;
use App\Models\Task;
use App\Resources\ProjectResource;
use Carbon\Carbon;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Configurations\ReorderTrigger;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * The ADR-0037 flagship: a project's tasks, managed from the project's own Edit
 * page and shown read-only on its View page.
 *
 * The table this returns already carries its query string identity (`tasks`),
 * so its sort, page, search, and filter state nest under `tasks[...]` and
 * cannot collide with the projects table state on the same URL. Nothing here
 * asks for that: the base class applies it, mirroring v5, which auto-assigns an
 * identifier to every relation manager.
 */
class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = StoreTaskRequest::class;

    protected static ?string $updateRequest = UpdateTaskRequest::class;

    /**
     * The child table. The `$parent` the actions need is not passed in, so the
     * mutation URLs are built by the caller through withActions() below; this
     * method stays the pure column and filter declaration, which is also what
     * makes the read-only View page render the same table minus the actions.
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
            // ADR-0045, the fallback chain. "Soonest first, and an undated task
            // sits by its age rather than piling up at one end": coalesce falls
            // back to created_at for the roughly one task in three that has no
            // due date, which is a real order rather than a bucket. A plain
            // due_date sort cannot say it, and neither can created_at.
            //
            // Clicking the Due header states something different on purpose (see
            // its sortUsing() above): a reader who sorts BY due date is asking
            // about due dates, and the undated rows go to the end.
            ->defaultSort(SortExpression::coalesce('due_date', 'created_at')->ascending())
            ->defaultPaginationPageOption(5)
            // ADR-0055 D2: "All" is offered HERE and not on the Projects index,
            // and the choice is the demo. A project's task list is bounded by
            // the project, so every matching row is a page a reader can ask for
            // safely; a top-level index over a table that grows without bound is
            // exactly where the doctrine says not to offer it.
            ->paginationPageOptions([5, 10, 25, 'all'])
            ->emptyStateHeading('No tasks yet')
            ->emptyStateDescription('Add the first one to get started.');
    }

    /**
     * The column list, in one place for both variants.
     *
     * The `done` column differs between them, and deliberately so. On the View
     * page it is the read-only formatted badge it has always been. On the Edit
     * page it is an editable toggle carrying this parent's own cell endpoint,
     * because that is the ADR-0039 R5 consumer: an inline edit returns one cell
     * and navigates nowhere, so flipping it left the Completed summary showing
     * the old count, and the handler answers with a region refresh that
     * recomputes it. Handing the read-only page an endpoint-less toggle was the
     * alternative and was rejected: ADR-0033 D2 renders it inert, and an inert
     * control that looks interactive is worse than a badge that does not.
     *
     * @return list<mixed>
     */
    private static function columns(?Project $parent): array
    {
        // Both variants summarize the same way. A summary derives from the one
        // filtered query the rows come from (ADR-0034), so filtering to Open
        // narrows the footer too.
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
                // ADR-0094. A CHECKBOX rather than a switch, which is what
                // "done" is: a screen reader hears `role="checkbox"` and a
                // keyboard gets the checkbox contract, where `role="switch"`
                // announced a setting and toggled on Enter. Everything else —
                // the endpoint, the instant commit, the summary — is unchanged,
                // which is the whole point of the column being the toggle's twin.
                // name() gives it a hidden native input, which neither boolean
                // primitive emits without one.
                : CheckboxColumn::make('done')
                    ->label('Done')
                    ->name('done')
                    ->alignCenter()
                    ->updateStateUsing(
                        sprintf('/oriel-projects/%s/tasks/{key}/cell', $parent->getKey()),
                        'patch',
                    )
                    ->summarize($completed),
            // A column has no placeholder(): that is an Entry concern
            // (ADR-0036), so an unset due date formats to an em dash here.
            //
            // The date formatting lives INSIDE this closure rather than in a
            // date() call beside it. formatStateUsing is a single slot and
            // the last write wins (ADR-0024 D1), so ->date()->formatStateUsing()
            // silently discards the date formatter and renders the raw
            // datetime. Found in the rule 3 visual pass, not by a test.
            TextColumn::make('due_date')
                ->label('Due')
                // ADR-0045, the per-column override. sortUsing() states what
                // ordering by THIS column means, and for a due date it means
                // the undated tasks go last whichever way the dates run: they
                // are not "earliest" and they are not "latest", they are
                // unscheduled, and either end of a plain sort tells the reader
                // something untrue. The closure receives the resolved direction
                // and returns an expression; it never sees the builder, so
                // there is no SQL here to get wrong.
                ->sortable(sortUsing: fn (string $direction): SortExpression => SortExpression::column('due_date')
                    ->{$direction === 'desc' ? 'descending' : 'ascending'}()
                    ->nullsLast())
                ->formatStateUsing(fn (mixed $state): string => $state === null
                    ? '—'
                    : Carbon::parse((string) $state)->format('M j, Y')),
        ];
    }

    /**
     * The create and edit modal schema, declared once here and spread onto both
     * actions below through fields(). The RelationManager base takes form() as
     * optional exactly as v5 does; this manager uses it as the single place its
     * modal fields are written.
     */
    public function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    /** @return list<mixed> The modal fields, shared by the create and edit actions. */
    public static function fields(): array
    {
        return [
            TextInput::make('title')->label('Title')->placeholder('What needs doing')->required(),
            DatePicker::make('due_date')->label('Due date')->placeholder('Pick a date')->native(false),
            // ADR-0043 amendment. The repeater's two unverified interactions
            // are both here at once: this form is a relation manager's, and it
            // opens in a modal. It deliberately starts EMPTY rather than with
            // defaultItems(), because an empty repeater is the case whose drag
            // binding shipped dead, and because a create modal that arrives
            // pre-populated would change what the existing tests submit.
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

    /**
     * The editable table: the declaration above plus every mutation action,
     * each pointed at this parent's own routes. Kept beside the read-only
     * variant so the two differ in exactly one thing, the action set, which is
     * what the View page's suppression pin asserts against its positive
     * control on the Edit page.
     */
    public static function editableTable(Project $parent): Table
    {
        $resource = ProjectResource::class;

        return static::getTable($parent)
            // The editable variant swaps in the writable `done` toggle; see
            // columns() for why the two variants differ there.
            ->columns(self::columns($parent))
            // ADR-0055 D4/D6: reordering is offered on the EDITABLE variant only,
            // and the two calls are the whole authoring surface. reorderable()
            // names the sequence column; reorderUsing() names the route this app
            // owns. The read-only View page gets neither, which is the same
            // suppression as the `done` toggle: read-only means no write endpoint
            // reaches the client at all, rather than a control that looks live
            // and is not.
            ->reorderable('position')
            ->reorderUsing(
                sprintf('/oriel-projects/%s/tasks/reorder', $parent->getKey()),
                'patch',
            )
            // ADR-0071 (amendment): the mode toggle's own chrome, per state, in
            // this table's own vocabulary. The closure runs ONCE PER STATE and
            // is handed that state's resolved default, so the two answers are
            // written where they can be read together.
            //
            // A trigger can carry a label and an icon and nothing else, which is
            // why it is not an Action: Oriel's toggle is a real button carrying
            // aria-pressed, which Filament's icon button has nowhere in its
            // rendering chain, and converting it would lose that.
            ->reorderRecordsTriggerAction(
                fn (ReorderTrigger $trigger, bool $isReordering): ReorderTrigger => $isReordering
                    ? $trigger->label('Save this order')->icon('circle-check')
                    : $trigger->label('Rearrange tasks')->icon('chevrons-up-down'),
            )
            // ADR-0058, and this table is where grouping x reordering is
            // observable, because it is the one that can do both. Declaring the
            // pair is LEGAL, which is v5's own rule: the two take turns rather
            // than conflict, so grouping steps aside while reorder mode is on and
            // comes back when it is off. Refusing the pair at construction would
            // forbid a table v5 supports and a reader uses coherently.
            //
            // `done` is a boolean, so its raw keys are 0 and 1 and its titles
            // would be too. getTitleFromRecordUsing() is what makes them read,
            // and it is also the clearest demonstration of D1's verdict: this
            // closure runs on the SERVER, because a closure cannot travel on a
            // wire, which is why the finished title is what reaches the client.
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
                    ->action(static::getUrl($resource, 'update', $parent))
                    ->method('put')
                    ->modalHeading('Edit task')
                    ->modalSubmitActionLabel('Save changes')
                    ->prefill()
                    ->schema(static::fields()),
                Action::make('Delete')
                    ->action(static::getUrl($resource, 'destroy', $parent))
                    ->method('delete')
                    ->color('danger')
                    ->requiresConfirmation(),
            ]);
    }

    /**
     * The read-only variant for the View page (ADR-0037 R4): no actions
     * declared, which is the whole implementation, since v5 reaches the same
     * place by denying every mutating action's authorization and here there is
     * nothing to deny because nothing was declared.
     *
     * As of ADR-0039 the two variants also differ in the `done` column, which is
     * a badge here and an editable toggle there. That is the same suppression
     * with one more surface, not a second mechanism: read-only means no write
     * endpoint reaches the client at all.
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
