<?php

namespace App\Resources\HR;

use App\Enums\HR\TaskPriority;
use App\Enums\HR\TaskStatus;
use App\Http\Requests\HR\TaskRequest;
use App\Models\HR\Task;
use App\Resources\HR\Pages\EditTask;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/** The demo's tasks (`app/Filament/Resources/HR/Tasks`), at the demo's `/tasks`: no view page, a row opens the edit page. The slug keeps its route names apart from the older Work group's tasks resource. */
class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $slug = 'hr-tasks';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $navigationIcon = 'clipboard-check';

    protected static ?string $navigationGroup = 'Projects';

    protected static ?int $navigationSort = 9;

    protected static ?string $storeRequest = TaskRequest::class;

    protected static ?string $updateRequest = TaskRequest::class;

    public static function getPages(): array
    {
        return [...Arr::except(parent::getPages(), 'view'), 'edit' => EditTask::class];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) Task::query()->where('status', TaskStatus::InProgress)->count();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Task Details')->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label('Title')->required()->maxLength(255),
                Select::make('project_id')->label('Project')->relationship('project', 'name')->searchable()->preload()->required(),
                Select::make('assigned_to')->label('Assignee')->relationship('assignee', 'name')->searchable()->preload(),
                ToggleButtons::make('status')->label('Status')->options(TaskStatus::class)->inline()->required()->live()->default(TaskStatus::Backlog->value)->columnSpanFull(),
                Radio::make('priority')->label('Priority')->options(TaskPriority::class)->inline()->required()->default(TaskPriority::Medium->value),
                TextInput::make('estimated_hours')->label('Estimated hours')->numeric()->step(0.5)->minValue(0)->maxValue(99999.9)->suffix('hours'),
                DatePicker::make('due_date')->label('Due date'),
                RichEditor::make('description')->label('Description')->columnSpanFull(),
                CheckboxList::make('labels')->label('Labels')->options(self::LABELS)->columns(4)->columnSpanFull(),
                DateTimePicker::make('completed_at')
                    ->label('Completed at')
                    ->visible(fn (Get $get): bool => in_array($get('status'), [TaskStatus::Completed, TaskStatus::Completed->value], true)),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return static::tasksTable($table)
            ->recordActions([
                ActionGroup::make([
                    Action::make('Edit')->key('edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
                    ...static::workflowActions(),
                    static::replicateAction(),
                    static::deleteAction(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([...static::workflowBulkActions(), DeleteBulkAction::make()->action('/tasks/bulk-delete')]);
    }

    /** The demo's TasksTable::configure(), shared with a project's tasks manager, which leaves the project out. */
    public static function tasksTable(Table $table, bool $projectScoped = false): Table
    {
        return $table
            // The demo's defaultSort('created_at', 'desc') names an undrawn column, so the base query carries it (Oriel's documented way).
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['project', 'assignee'])->latest())
            ->columns([
                TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->limit(40)
                    ->tooltip(fn (?string $state): ?string => filled($state) && mb_strlen($state) > 40 ? $state : null),
                ...($projectScoped ? [] : [TextColumn::make('project.name')->label('Project')->searchable()->sortable()]),
                TextColumn::make('assignee.name')->label('Assignee')->searchable()->sortable()->toggleable()->placeholder('Unassigned'),
                TextColumn::make('status')->badge(),
                TextColumn::make('priority')->badge(),
                TextColumn::make('estimated_hours')->numeric(1)->alignEnd()->sortable()->toggleable(),
                TextColumn::make('due_date')->date()->sortable()->toggleable(),
            ])
            ->groups([
                ...($projectScoped ? [] : [Group::make('project')->column('project.name')->label('Project')]),
                // v5 titles a group by an enum's label; Oriel's default title is the stored value.
                Group::make('status')->label('Status')->getTitleFromRecordUsing(fn (Task $record): string => $record->status->getLabel()),
                Group::make('priority')->label('Priority')->getTitleFromRecordUsing(fn (Task $record): string => $record->priority->getLabel()),
                Group::make('assignee')->column('assignee.name')->label('Assignee'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(TaskStatus::class),
                SelectFilter::make('priority')->label('Priority')->options(TaskPriority::class),
                ...($projectScoped ? [] : [SelectFilter::make('project')->label('Project')->relationship('project', 'name')]),
                SelectFilter::make('assignee')->label('Assignee')->relationship('assignee', 'name'),
            ])
            ->paginationPageOptions([5, 10, 25, 50])
            ->emptyStateHeading('No tasks')
            ->recordClasses(fn (Task $record): array => ['bg-destructive/10' => self::isOverdue($record)]);
    }

    /** The demo's red rows: past due and not completed. */
    public static function isOverdue(Task $task): bool
    {
        return $task->status !== TaskStatus::Completed && $task->due_date !== null && $task->due_date->isPast();
    }

    /**
     * The demo's Start, Send to review, Complete, Assign and Set priority, each drawn only on the statuses the demo draws it on and asking the resource's update first; a project's tasks manager draws them too, posting to its page.
     *
     * @return list<Action>
     */
    public static function workflowActions(): array
    {
        $in = fn (TaskStatus ...$statuses): Closure => fn (?Task $record): bool => $record !== null && in_array($record->status, $statuses, true);
        $authorize = fn (Task $record) => static::authorizeMutation('update', $record);

        return [
            Action::make('Start')->key('start')->icon('play')->color('success')
                ->visible($in(TaskStatus::Backlog, TaskStatus::Todo))
                ->before($authorize)
                ->action(function (Task $record): void {
                    $record->update(['status' => TaskStatus::InProgress]);

                    Notification::make()->title('Task started')->success()->send();
                }),
            Action::make('Send to review')->key('send_to_review')->icon('eye')->color('info')
                ->visible($in(TaskStatus::InProgress))
                ->before($authorize)
                ->action(function (Task $record): void {
                    $record->update(['status' => TaskStatus::InReview]);

                    Notification::make()->title('Task sent to review')->success()->send();
                }),
            Action::make('Complete')->key('complete')->icon('circle-check')->color('success')
                ->modalWidth(Width::Medium)
                ->modalSubmitActionLabel('Complete')
                ->visible($in(TaskStatus::InProgress, TaskStatus::InReview))
                ->fillForm(fn (Task $record): array => [
                    'actual_hours' => $record->actual_hours,
                ])
                ->schema([self::actualHoursField()])
                ->before($authorize)
                ->action(function (Task $record, array $data): void {
                    $record->update([
                        'status' => TaskStatus::Completed,
                        'completed_at' => now(),
                        'actual_hours' => $data['actual_hours'],
                    ]);

                    Notification::make()->title('Task completed')->success()->send();
                }),
            // shortcut: Assign stays on its route while Oriel's call route gives a relationship() select in a closure's modal no model (reported); a closure as the demo's once it does.
            Action::make('Assign')->key('assign')->icon('user-plus')
                ->action('/tasks/{key}/assign')
                ->modalWidth(Width::Medium)
                ->modalSubmitActionLabel('Assign')
                ->schema([self::assigneeField()]),
            Action::make('Set priority')->key('set_priority')->icon('flag')
                ->modalWidth(Width::Medium)
                ->modalSubmitActionLabel('Save')
                ->schema([self::priorityField()])
                ->before($authorize)
                ->action(fn (Task $record, array $data) => $record->update($data)),
        ];
    }

    public static function replicateAction(): ReplicateAction
    {
        return ReplicateAction::make()
            ->requiresConfirmation()
            // Oriel refuses a refused reader on call (403); v5 hides the button, so it asks the same ability to draw it.
            ->visible(fn (?Task $record): bool => $record === null || PolicyCheck::allows('replicate', $record))
            ->excludeAttributes(['id', 'completed_at', 'actual_hours', 'sort']);
    }

    /**
     * The demo's bulk Set status, a closure asking the resource's update of every task, and Assign, posting under `$base`, so a project's tasks manager resolves its selection over that project's tasks.
     *
     * @return list<BulkAction>
     */
    public static function workflowBulkActions(string $base = '/tasks'): array
    {
        return [
            BulkAction::make('Set status')->key('set_status')->icon('repeat')->color('gray')
                ->schema([self::statusField()])
                ->action(function (Collection $records, array $data): void {
                    $records->each(fn (Model $record) => static::authorizeMutation('update', $record));
                    $records->each(fn (Model $record) => $record->update($data));
                    $status = $data['status'] instanceof TaskStatus ? $data['status'] : TaskStatus::from($data['status']);

                    Notification::make()->title("Updated {$records->count()} tasks to {$status->getLabel()}")->success()->send();
                })
                ->deselectRecordsAfterCompletion(),
            BulkAction::make('Assign')->key('assign')->icon('user-plus')->color('info')
                ->action("{$base}/bulk-assign")
                ->schema([self::assigneeField()])
                ->deselectRecordsAfterCompletion(),
        ];
    }

    public static function statusField(): ToggleButtons
    {
        return ToggleButtons::make('status')->label('Status')->options(TaskStatus::class)->inline()->required();
    }

    public static function assigneeField(): Select
    {
        return Select::make('assigned_to')->label('Assignee')->relationship('assignee', 'name')->searchable()->preload()->required();
    }

    public static function priorityField(): ToggleButtons
    {
        return ToggleButtons::make('priority')->label('Priority')->options(TaskPriority::class)->inline()->required();
    }

    public static function actualHoursField(): TextInput
    {
        return TextInput::make('actual_hours')->label('Actual hours')->numeric()->step(0.5)->minValue(0)->maxValue(99999.9)->suffix('hours');
    }

    /** The demo's eight labels. */
    public const array LABELS = [
        'bug' => 'Bug',
        'feature' => 'Feature',
        'enhancement' => 'Enhancement',
        'documentation' => 'Documentation',
        'design' => 'Design',
        'testing' => 'Testing',
        'refactor' => 'Refactor',
        'urgent' => 'Urgent',
    ];
}
