<?php

namespace App\Resources\HR;

use App\Models\HR\Department;
use App\Resources\HR\Pages\ManageDepartments;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\ColorColumn;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * The demo's HR departments (`app/Filament/Resources/HR/Departments`): a manage records resource,
 * so create, edit and every row write are modals on the list, posting to the routes
 * DepartmentActionsController answers.
 */
class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'building-2';

    protected static ?string $navigationGroup = 'HR';

    protected static ?int $navigationSort = 9;

    /** The demo's one page: no create, view or edit page. */
    public static function getPages(): array
    {
        return ['index' => ManageDepartments::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    /**
     * The demo's DepartmentForm, for the create and edit modals and the request that validates them.
     *
     * @return list<Component>
     */
    public static function fields(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('name')->label('Name')
                ->required()
                ->maxLength(255)
                ->live(onBlur: true)
                // A department is only created in a modal with no record, so the slug follows the name there alone.
                ->afterStateUpdated(fn (?Department $record, ?string $state, Set $set) => $record === null ? $set('slug', Str::slug($state ?? '')) : null),
            TextInput::make('slug')->label('Slug')->disabled()->dehydrated()->required()->maxLength(255)
                ->rules(fn (?Department $record): array => [Rule::unique('hr_departments', 'slug')->ignore($record)]),
            Select::make('parent_id')
                ->label('Parent department')
                // The demo's relationship('parent', 'name', top level only) with preload(): a page header action's modal has no model for relationship(), so the same options are listed whole.
                ->options(fn (): array => Department::query()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->columnSpanFull(),
            Textarea::make('description')->label('Description')->rows(3)->maxLength(65535)->columnSpanFull(),
            TextInput::make('budget')->label('Budget')->required()->numeric()->prefix('$')->minValue(0)->maxValue(9999999999.99)->default(0),
            TextInput::make('headcount_limit')->label('Headcount limit')->required()->integer()->minValue(0)->maxValue(2147483647)->default(0),
            ColorPicker::make('color')->label('Color'),
            Toggle::make('is_active')->label('Active')->default(true)->columnStart(1),
        ])];
    }

    /** The demo's CreateAction in ManageDepartments' header, a modal with create another. */
    public static function createAction(): Action
    {
        $action = Action::make('New department')
            ->key('create')
            ->action('/hr/departments')
            ->modalHeading('Create Department')
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel('Create')
            ->schema(static::fields());

        return $action->extraModalFooterActions([
            $action->makeModalSubmitAction('createAnother', ['another' => true])->label('Create & create another')->keepOpen(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                TextColumn::make('parent.name')->label('Parent')->toggleable()->placeholder('Top level'),
                TextColumn::make('employees_count')->counts('employees')->label('Headcount')->alignEnd(),
                TextColumn::make('budget')->money('USD')->alignEnd()->sortable(),
                ColorColumn::make('color')->toggleable(),
                IconColumn::make('is_active')->label('Active'),
            ])
            ->defaultSort('name')
            ->paginationPageOptions([5, 10, 25, 50])
            ->emptyStateHeading('No departments')
            ->recordAction('edit')
            ->recordClasses(fn (Department $record): array => [
                'bg-destructive/10' => $record->headcount_limit > 0 && $record->employees_count > $record->headcount_limit,
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('Edit')
                        ->key('edit')
                        ->icon('pencil')
                        ->action('/hr/departments/{key}')
                        ->method('put')
                        ->prefill()
                        ->modalHeading(fn (Department $record): string => "Edit {$record->name}")
                        ->modalWidth(Width::FourExtraLarge)
                        ->modalSubmitActionLabel('Save changes')
                        ->schema(static::fields()),
                    Action::make('Adjust budget')
                        ->key('adjust_budget')
                        ->icon('banknote')
                        ->color('success')
                        ->action('/hr/departments/{key}/budget')
                        ->method('patch')
                        ->prefill()
                        ->modalWidth(Width::ExtraSmall)
                        ->modalSubmitActionLabel('Save')
                        ->schema([
                            TextInput::make('budget')->label('Budget')->required()->numeric()->prefix('$')->minValue(0)->maxValue(9999999999.99),
                        ]),
                    // Run at once, with no confirmation, as the demo's toggle does. One action per state, so a call for a record already in it answers as a missing action.
                    Action::make('Deactivate')
                        ->key('deactivate')
                        ->icon('x')
                        ->color('danger')
                        ->visible(fn (?Department $record): bool => $record === null || $record->is_active)
                        ->action(fn (Department $record) => static::setActive($record, false)),
                    Action::make('Activate')
                        ->key('activate')
                        ->icon('check')
                        ->color('success')
                        ->visible(fn (?Department $record): bool => $record === null || ! $record->is_active)
                        ->action(fn (Department $record) => static::setActive($record, true)),
                    ReplicateAction::make()
                        ->requiresConfirmation()
                        // Oriel refuses a refused reader on call (403); v5 hides the button, so it asks the same ability to draw it.
                        ->visible(fn (?Department $record): bool => $record === null || PolicyCheck::allows('replicate', $record))
                        ->excludeAttributes(['id', 'employees_count'])
                        ->beforeReplicaSaved(function (Department $replica): void {
                            $replica->slug = Str::slug($replica->name).'-'.Str::lower(Str::random(5));
                        })
                        ->modalIcon('copy')
                        ->modalHeading(fn (Department $record): string => "Replicate {$record->name}")
                        ->modalSubmitActionLabel('Replicate'),
                    DeleteAction::make()
                        ->action('/hr/departments/{key}')
                        ->modalHeading(fn (Department $record): string => "Delete {$record->name}"),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action('/hr/departments/bulk-delete'),
            ]);
    }

    public static function setActive(Department $department, bool $active): void
    {
        static::authorizeMutation('update', $department);

        $department->update(['is_active' => $active]);

        Notification::make()->title($active ? 'Department activated' : 'Department deactivated')->success()->send();
    }
}
