<?php

namespace App\Resources\HR\RelationManagers;

use App\Enums\HR\TaskPriority;
use App\Enums\HR\TaskStatus;
use App\Http\Requests\HR\ProjectTaskRequest;
use App\Models\HR\Project;
use App\Resources\HR\ProjectResource;
use App\Resources\HR\TaskResource;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Width;

/** The demo's project tasks manager (`Projects/RelationManagers/TasksRelationManager.php`): the tasks table without its project column, the workflow actions posting to the tasks' own routes. */
class ProjectTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = ProjectTaskRequest::class;

    protected static ?string $updateRequest = ProjectTaskRequest::class;

    public function form(Form $form): Form
    {
        return $form->schema([Grid::make(2)->schema([
            TextInput::make('title')->label('Title')->required(),
            Select::make('assigned_to')->label('Assignee')->relationship('assignee', 'name')->searchable()->preload(),
            ToggleButtons::make('status')->label('Status')->options(TaskStatus::class)->inline()->required()->default(TaskStatus::Backlog->value),
            ToggleButtons::make('priority')->label('Priority')->options(TaskPriority::class)->inline()->required()->default(TaskPriority::Medium->value),
            // shortcut: the demo's minValue(0) and maxValue(99999.9) also set the input's bounds, Oriel's TextInput has no minValue() or maxValue(), a numeric bounds member unlocks it.
            TextInput::make('estimated_hours')->label('Estimated hours')->numeric()->step(0.5)->rules(['min:0', 'max:99999.9'])->suffix('hours'),
            DatePicker::make('due_date')->label('Due date'),
        ])]);
    }

    public function table(Table $table): Table
    {
        return TaskResource::tasksTable($table, projectScoped: true);
    }

    /** The edit page's manager: New task, the whole row menu and the bulk actions. */
    public static function editableTable(Project $parent): Table
    {
        $owned = static::for($parent, ProjectResource::class);

        return $owned->getTable()
            ->headerActions([$owned->createAction()->modalWidth(Width::FourExtraLarge)])
            ->recordActions([
                ActionGroup::make([
                    $owned->editAction()->modalWidth(Width::FourExtraLarge),
                    ...TaskResource::workflowActions(),
                    TaskResource::replicateAction(),
                    $owned->deleteAction(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([...TaskResource::workflowBulkActions("/projects/{$parent->getKey()}/tasks"), $owned->deleteBulkAction()]);
    }

    /** The view page's manager: read only, keeping the workflow actions and their bulk pair, as the demo's view page draws them. */
    public static function readOnlyTable(Project $parent): Table
    {
        return static::getTable($parent, readOnly: true)
            ->recordActions([ActionGroup::make(TaskResource::workflowActions())->key('row-actions')])
            ->toolbarActions(TaskResource::workflowBulkActions("/projects/{$parent->getKey()}/tasks"));
    }
}
