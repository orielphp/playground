<?php

namespace App\Resources\HR;

use App\Enums\HR\ProjectStatus;
use App\Enums\HR\TaskPriority;
use App\Http\Requests\HR\ProjectRequest;
use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Resources\HR\Pages\EditProject;
use App\Resources\HR\Pages\ListProjects;
use App\Resources\HR\Pages\ViewProject;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\Builder as BuilderField;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Entries\ColorEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

/** The demo's projects (`app/Filament/Resources/HR/Projects`), at the demo's `/projects`. The slug keeps its route names apart from the older Work group's projects resource. */
class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $slug = 'hr-projects';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'folder';

    protected static ?string $navigationGroup = 'Projects';

    /** Projects, Tasks and Timesheets share 9, after HR's Departments, so the group follows HR and its items order by label, the demo's order. */
    protected static ?int $navigationSort = 9;

    protected static ?string $storeRequest = ProjectRequest::class;

    protected static ?string $updateRequest = ProjectRequest::class;

    public static function getPages(): array
    {
        return [...parent::getPages(), 'index' => ListProjects::class, 'view' => ViewProject::class, 'edit' => EditProject::class];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) Project::query()->where('status', ProjectStatus::Active)->count();
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Tabs::make('Project')->columnSpanFull()->tabs([
                Tab::make('Overview')->icon('info')->columns(2)->schema([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $operation, mixed $state, Set $set): void {
                            if ($operation === 'create') {
                                $set('slug', Str::slug((string) $state));
                            }
                        }),
                    TextInput::make('slug')
                        ->label('Slug')
                        ->disabled()
                        ->dehydrated()
                        ->required()
                        ->maxLength(255)
                        ->rules(fn (?Project $record): array => [Rule::unique('hr_projects', 'slug')->ignore($record)]),
                    RichEditor::make('description')->label('Description')->columnSpanFull(),
                    Select::make('department_id')->label('Department')->relationship('department', 'name')->searchable()->preload(),
                    ToggleButtons::make('status')->label('Status')->options(ProjectStatus::class)->inline()->required()->default(ProjectStatus::Planning->value),
                    ToggleButtons::make('priority')->label('Priority')->options(TaskPriority::class)->inline()->required()->default(TaskPriority::Medium->value),
                    ColorPicker::make('color')->label('Color'),
                    DatePicker::make('start_date')->label('Start date')->required()->live(),
                    DatePicker::make('end_date')->label('End date')->minDate(fn (Get $get): ?string => is_string($get('start_date')) ? $get('start_date') : null),
                ]),
                Tab::make('Plan')->icon('clipboard-list')->schema([
                    BuilderField::make('plan')
                        ->label('Plan')
                        ->hiddenLabel()
                        ->addActionLabel('Add to plan')
                        ->blocks([
                            Block::make('milestone')->label('Milestone')->icon('flag')->schema([
                                TextInput::make('title')->label('Title')->required(),
                                DatePicker::make('target_date')->label('Target date')->required(),
                                Textarea::make('description')->label('Description')->rows(2),
                            ]),
                            Block::make('task_group')->label('Task group')->icon('list')->schema([
                                TextInput::make('title')->label('Title')->required(),
                                Select::make('assignee')->label('Assignee')->options(fn (): array => Employee::query()->orderBy('name')->pluck('name', 'id')->all()),
                                TagsInput::make('tasks')->label('Tasks')->placeholder('Add tasks'),
                            ]),
                            Block::make('checkpoint')->label('Checkpoint')->icon('circle-check')->schema([
                                TextInput::make('title')->label('Title')->required(),
                                DatePicker::make('date')->label('Date')->required(),
                                Select::make('status')->label('Status')->options(['pending' => 'Pending', 'passed' => 'Passed', 'failed' => 'Failed']),
                            ]),
                        ])
                        ->reorderableWithButtons()
                        ->columnSpanFull(),
                ]),
                // shortcut: the demo's minValue(0) and maxValue() also set the inputs' bounds, Oriel's TextInput has no minValue() or maxValue(), a numeric bounds member unlocks it.
                Tab::make('Budget')->icon('dollar-sign')->columns(2)->schema([
                    TextInput::make('budget')->label('Budget')->required()->numeric()->prefix('$')->rules(['min:0', 'max:9999999999.99'])->default(0),
                    TextInput::make('spent')->label('Spent')->numeric()->prefix('$')->rules(['min:0', 'max:9999999999.99'])->disabled()->dehydrated()->required()->default(0),
                    TextInput::make('estimated_hours')->label('Estimated hours')->numeric()->suffix('hours')->rules(['min:0', 'max:9999999.9'])->required()->default(0),
                    TextInput::make('actual_hours')->label('Actual hours')->numeric()->suffix('hours')->rules(['min:0', 'max:9999999.9'])->disabled()->dehydrated()->required()->default(0),
                ]),
            ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Tabs::make('Project')->columnSpanFull()->tabs([
                Tab::make('Overview')->icon('info')->columns(2)->schema([
                    TextEntry::make('name')->label('Name'),
                    TextEntry::make('slug')->label('Slug')->copyable(),
                    TextEntry::make('department.name')->label('Department')->placeholder('No department'),
                    TextEntry::make('status')->label('Status')->badge(),
                    TextEntry::make('priority')->label('Priority')->badge(),
                    ColorEntry::make('color')->label('Color')->placeholder('No color'),
                    TextEntry::make('start_date')->label('Start date')->date(),
                    TextEntry::make('end_date')->label('End date')->date()->placeholder('No end date'),
                    // The demo's prose()->markdown() over the rich editor's markup: Oriel draws stored markup sanitized through html().
                    TextEntry::make('description')->label('Description')->html()->columnSpanFull()->placeholder('No description'),
                ]),
                Tab::make('Budget')->icon('dollar-sign')->columns(2)->schema([
                    TextEntry::make('budget')->label('Budget')->money('USD')->placeholder('$0.00'),
                    TextEntry::make('spent')->label('Spent')->money('USD')->placeholder('$0.00'),
                    TextEntry::make('estimated_hours')->label('Estimated hours')->numeric()->suffix(' hours')->placeholder('0'),
                    TextEntry::make('actual_hours')->label('Actual hours')->numeric()->suffix(' hours')->placeholder('0'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('department'))
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                TextColumn::make('status')->badge(),
                TextColumn::make('priority')->badge(),
                // shortcut: the demo's placeholder('No department') draws in the muted placeholder colour, Oriel's TextColumn has no placeholder(), so default() draws it as the cell's text; a column placeholder unlocks it.
                TextColumn::make('department.name')->label('Department')->sortable()->toggleable()->default('No department'),
                TextColumn::make('budget')->money('USD')->alignEnd()->sortable()->summarize(Sum::make()->money('USD')),
                TextColumn::make('spent')->money('USD')->alignEnd()->sortable()->summarize(Sum::make()->money('USD')),
                TextColumn::make('progress')->alignEnd()->state(fn (Project $record): string => self::progress($record)),
                TextColumn::make('start_date')->date()->sortable()->toggleable(),
                // The demo's nine columns overflow Oriel's content width at 1280, so End date (toggleable) shows from 2xl.
                TextColumn::make('end_date')->date()->sortable()->toggleable()->visibleFrom('2xl'),
            ])
            ->defaultSort('start_date', 'desc')
            ->paginationPageOptions([5, 10, 25, 50])
            ->emptyStateHeading('No projects')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(ProjectStatus::class),
                SelectFilter::make('priority')->label('Priority')->options(TaskPriority::class),
                SelectFilter::make('department')->label('Department')->relationship('department', 'name'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('View')->key('view')->icon('eye')->color('gray')->url(static::rowRouteUrl('view')),
                    Action::make('Edit')->key('edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
                    ...array_values(static::statusActions('/projects/{key}')),
                    static::deleteAction(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action('/projects/bulk-delete'),
            ]);
    }

    /** The demo's progress: actual over estimated hours, which may pass 100%. */
    public static function progress(Project $record): string
    {
        return (float) $record->estimated_hours > 0 ? number_format((float) $record->actual_hours / (float) $record->estimated_hours * 100).'%' : '0%';
    }

    /**
     * Change status, Put on hold, Resume and Complete, each drawn only on the statuses the demo draws it on, in the row menu and the view page's header.
     *
     * @return array<string, Action>
     */
    public static function statusActions(string $recordUrl): array
    {
        $in = fn (ProjectStatus ...$statuses): Closure => fn (?Project $record): bool => $record !== null && in_array($record->status, $statuses, true);

        return [
            'change_status' => Action::make('Change status')->key('change_status')->icon('repeat')->color('gray')
                ->action("{$recordUrl}/status")
                ->method('patch')
                ->prefill()
                ->modalWidth(Width::Medium)
                ->modalSubmitActionLabel('Save')
                ->stickyModalFooter()
                ->schema([self::statusField()]),
            'put_on_hold' => Action::make('Put on hold')->key('put_on_hold')->icon('pause')->color('warning')
                ->action("{$recordUrl}/hold")
                ->visible($in(ProjectStatus::Active))
                ->requiresConfirmation()
                ->modalHeading('Put Project On Hold')
                ->modalDescription('This will pause all work on this project.')
                ->modalIcon('triangle-alert')
                ->modalIconColor('warning'),
            'resume' => Action::make('Resume')->key('resume')->icon('play')->color('success')
                ->action("{$recordUrl}/resume")
                ->visible($in(ProjectStatus::OnHold)),
            'complete' => Action::make('Complete')->key('complete')->icon('circle-check')->color('success')
                ->action("{$recordUrl}/complete")
                ->visible($in(ProjectStatus::Active, ProjectStatus::OnHold))
                ->requiresConfirmation()
                ->modalHeading('Complete')
                ->modalDescription('Are you sure you would like to do this?'),
        ];
    }

    /** Shared with the status route, so it validates what the modal draws. */
    public static function statusField(): ToggleButtons
    {
        return ToggleButtons::make('status')->label('Status')->options(ProjectStatus::class)->inline()->required();
    }
}
