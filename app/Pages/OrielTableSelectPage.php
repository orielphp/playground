<?php

namespace App\Pages;

use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Tables\ProjectsModalPickerTable;
use App\Tables\ProjectsPickerTable;
use App\Tables\UsersPickerTable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;

class OrielTableSelectPage extends Page
{
    protected static ?string $title = 'Oriel Table Select';

    protected static ?string $navigationLabel = 'Table select';

    protected static ?string $navigationIcon = 'table-properties';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * v5's ModalTableSelect: a task's project, picked from a table of projects in the field's own
     * slide-over rather than a dropdown, and a project's collaborators picked many at a time. Each
     * form beside it syncs a relation through a field of its own.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        $task = self::task();
        $project = self::project();

        return [
            Section::make($task->title)
                ->description('Move this task to another project, and label it')
                ->aside([
                    Text::make('The picker opens a searchable, filterable table of projects. Its records load when it opens, and its searches and pages never touch the address bar. The labels select syncs the task\'s labels when the form saves.'),
                ])
                ->schema([self::form($task)->fill($task->attributesToArray())->fillRelationships($task)]),
            Section::make($project->name)
                ->description('Choose who collaborates, and how the project is labelled')
                ->aside([
                    Text::make('The collaborators picker holds many people at once, up to six. Everyone it saves becomes a viewer, because its pivot data is written on every row it keeps. The labels list syncs the same way, one checkbox per label.'),
                ])
                ->schema([self::projectForm($project)->fill($project->attributesToArray())->fillRelationships($project)]),
            Section::make('In an action')
                ->description('The same picker inside an action\'s modal')
                ->aside([
                    Text::make('The picker opens over the action\'s own dialog. Escape closes the picker first, and choosing a project fills the field the action submits.'),
                ])
                ->schema([self::assignAction()]),
            Section::make('In a repeater')
                ->description('A picker and a dependent search in every row')
                ->aside([
                    Text::make('Each row picks a project from a table, then searches that project\'s tasks. The search reads the row it sits in, and every row shares one table.'),
                ])
                ->schema([self::planWorkAction()]),
        ];
    }

    /** A project picked in an action's modal, as a call route closure receives it. */
    public static function assignAction(): Action
    {
        return Action::make('Assign a project')
            ->key('assign-project')
            ->modalHeading('Assign a project')
            ->modalSubmitActionLabel('Assign')
            ->schema([
                ModalTableSelect::make('assigned_project_id')
                    ->label('Project')
                    ->placeholder('No project')
                    ->tableConfiguration(ProjectsModalPickerTable::class)
                    ->getOptionLabelUsing(fn (mixed $value): ?string => Project::query()->whereKey($value)->first()?->name)
                    ->required(),
            ])
            ->action(function (array $data): void {
                Notification::make()->title('Assigned project '.$data['assigned_project_id'])->success()->send();
            });
    }

    /** A repeater whose rows each pick a project, offered by the row's stage, and one of its tasks. */
    public static function planWorkAction(): Action
    {
        return Action::make('Plan work')
            ->key('plan-work')
            ->modalHeading('Plan work')
            ->modalSubmitActionLabel('Plan')
            ->schema([
                Repeater::make('work')
                    ->addActionLabel('Add a row')
                    ->defaultItems(1)
                    ->schema([
                        Select::make('stage')
                            ->label('Stage')
                            ->placeholder('Any stage')
                            ->options(['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done']),
                        ModalTableSelect::make('project_id')
                            ->label('Project')
                            ->placeholder('No project')
                            ->tableConfiguration(ProjectsModalPickerTable::class)
                            ->tableArguments(fn (Get $get): array => ['status' => $get('stage')])
                            ->getOptionLabelUsing(fn (mixed $value): ?string => Project::query()->whereKey($value)->first()?->name)
                            ->required(),
                        Select::make('task_id')
                            ->label('Task')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search, Get $get): array => Task::query()
                                ->where('project_id', $get('project_id'))
                                ->whereLike('title', '%'.addcslashes($search, '%_\\').'%')
                                ->orderBy('title')
                                ->limit(10)
                                ->pluck('title', 'id')
                                ->all())
                            ->getOptionLabelUsing(fn (mixed $value): ?string => Task::query()->whereKey($value)->first()?->title),
                    ]),
            ])
            ->action(function (array $data): void {
                Notification::make()->title('Planned '.count(Arr::array($data, 'work')).' rows')->success()->send();
            });
    }

    /** The one declaration the page draws and the request validates. */
    public static function form(Task $task): Form
    {
        return Form::make(route('oriel-table-select.store', absolute: false))
            ->submitLabel('Save task')
            ->record($task)
            ->schema([
                ModalTableSelect::make('project_id')
                    ->label('Project')
                    ->placeholder('No project')
                    ->relationship('project', 'name')
                    ->tableConfiguration(ProjectsPickerTable::class)
                    ->required(),
                Select::make('labels')
                    ->label('Labels')
                    ->multiple()
                    ->relationship(titleAttribute: 'name'),
            ])
            ->model(Task::class);
    }

    public static function projectForm(Project $project): Form
    {
        $uses = DB::table('labelables')->groupBy('label_id')->pluck(DB::raw('count(*)'), 'label_id');

        return Form::make(route('oriel-table-select.project', absolute: false))
            ->submitLabel('Save project')
            ->record($project)
            ->schema([
                ModalTableSelect::make('collaborators')
                    ->label('Collaborators')
                    ->placeholder('Nobody yet')
                    ->multiple()
                    ->maxItems(6)
                    ->relationship(titleAttribute: 'name')
                    ->pivotData(['role' => 'viewer'])
                    ->tableConfiguration(UsersPickerTable::class),
                CheckboxList::make('labels')
                    ->label('Labels')
                    ->relationship(titleAttribute: 'name')
                    ->getOptionDescriptionFromRecordUsing(fn (Label $record): string => trans_choice('{0} Not used yet|{1} Used once|[2,*] Used :count times', $count = Arr::integer($uses->all(), $record->id, 0), ['count' => $count]))
                    ->columns(2)
                    ->bulkToggleable(),
            ])
            ->model(Project::class);
    }

    /** The demo's task: the flagship's first, so the page and its controller agree. */
    public static function task(): Task
    {
        return Task::query()->orderBy('id')->firstOrFail();
    }

    /** The second project by id, so the flagship keeps the roles its relation managers show. */
    public static function project(): Project
    {
        return Project::query()->orderBy('id')->skip(1)->firstOrFail();
    }
}
