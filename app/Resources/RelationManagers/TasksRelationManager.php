<?php

namespace App\Resources\RelationManagers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Project;
use App\Resources\ProjectResource;
use Carbon\Carbon;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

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
            ->columns([
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('done')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => $state ? 'Done' : 'Open')
                    ->color(fn (mixed $state): string => $state ? 'success' : 'gray'),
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
                    ->sortable()
                    ->formatStateUsing(fn (mixed $state): string => $state === null
                        ? '—'
                        : Carbon::parse((string) $state)->format('M j, Y')),
            ])
            ->filters([
                SelectFilter::make('done')
                    ->label('Status')
                    ->options(['1' => 'Done', '0' => 'Open']),
            ])
            ->defaultPerPage(5)
            ->perPageOptions([5, 10, 25])
            ->emptyStateHeading('No tasks yet')
            ->emptyStateDescription('Add the first one to get started.');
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
     * The read-only variant for the View page (ADR-0037 R4). It is the SAME
     * table with no actions declared, which is the whole implementation: v5
     * reaches the same place by denying every mutating action's authorization,
     * and here there is nothing to deny because nothing was declared.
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
