<?php

namespace App\Resources\HR;

use App\Enums\HR\EmploymentType;
use App\Http\Requests\HR\EmployeeRequest;
use App\Models\HR\Employee;
use App\Resources\HR\Pages\EditEmployee;
use App\Resources\HR\Pages\ListEmployees;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\ColorColumn;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

/** The demo's HR employees (`app/Filament/Resources/HR/Employees`). */
class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'id-card';

    protected static ?string $navigationGroup = 'HR';

    protected static ?int $navigationSort = 8;

    protected static ?string $storeRequest = EmployeeRequest::class;

    protected static ?string $updateRequest = EmployeeRequest::class;

    /** The demo's three pages: no view page. */
    public static function getPages(): array
    {
        return [...Arr::except(parent::getPages(), 'view'), 'index' => ListEmployees::class, 'edit' => EditEmployee::class];
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'job_title'];
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Employee $record */
        return ['Department' => (string) $record->department?->name];
    }

    /** @return Builder<covariant Model> */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('department');
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    public static function form(Form $form): Form
    {
        $salaried = fn (Get $get): bool => in_array(self::employmentType($get), [EmploymentType::FullTime, EmploymentType::PartTime], true);

        return $form->schema([
            Tabs::make('Employee')->tabs([
                Tab::make('Personal')->icon('user')->schema([Grid::make(2)->schema([
                    TextInput::make('name')->label('Name')->required()->maxLength(255),
                    TextInput::make('email')
                        ->label('Email')
                        ->required()
                        ->email()
                        ->maxLength(255)
                        ->rules(fn (?Employee $record): array => [Rule::unique('hr_employees', 'email')->ignore($record)]),
                    // shortcut: the demo masks the phone as (999) 999-9999 while typing, Oriel's TextInput has no mask(), an input mask member unlocks it.
                    TextInput::make('phone')->label('Phone')->tel()->maxLength(255),
                    DatePicker::make('date_of_birth')->label('Date of birth')->maxDate(fn (): string => now()->toDateString()),
                    ColorPicker::make('team_color')->label('Team color')->hex(),
                    CheckboxList::make('skills')
                        ->label('Skills')
                        ->options(array_combine(self::SKILLS, self::SKILLS))
                        // shortcut: the demo's columns(5) applies from lg and stacks on a phone, Oriel's CheckboxList::columns() takes one count for every width, so two columns keep the labels clear at 390; CheckboxList columns per breakpoint unlocks it.
                        ->columns(2)
                        ->columnSpanFull(),
                ])]),
                Tab::make('Employment')->icon('briefcase')->schema([Grid::make(2)->schema([
                    Select::make('department_id')->label('Department')->relationship('department', 'name')->searchable()->preload(),
                    TextInput::make('job_title')->label('Job title')->required()->maxLength(255),
                    ToggleButtons::make('employment_type')
                        ->label('Employment type')
                        ->options(EmploymentType::class)
                        ->inline()
                        ->required()
                        ->live()
                        ->default(EmploymentType::FullTime->value)
                        ->columnSpanFull(),
                    DatePicker::make('hire_date')->label('Hire date')->required()->default(fn (): string => now()->toDateString()),
                    // shortcut: the demo's minValue(0) and maxValue() also set the input's bounds, Oriel's TextInput has no minValue() or maxValue(), a numeric bounds member unlocks it.
                    TextInput::make('salary')->label('Salary')->numeric()->prefix('$')->rules(['min:0', 'max:99999999.99'])->visible($salaried),
                    TextInput::make('hourly_rate')->label('Hourly rate')->numeric()->prefix('$')->rules(['min:0', 'max:999999.99'])->visible(fn (Get $get): bool => ! $salaried($get) && self::employmentType($get) !== null),
                    Toggle::make('is_active')->label('Active')->default(true)->columnStart(1),
                ])]),
                Tab::make('Documents & Metadata')->icon('file-text')->schema([
                    KeyValue::make('metadata')->label('Metadata')->keyLabel('Property')->valueLabel('Value')->reorderable()->columnSpanFull(),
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
                TextColumn::make('email')->searchable()->sortable()->copyable(),
                // shortcut: the demo's placeholder('No department') draws in the muted placeholder colour, Oriel's TextColumn has no placeholder(), so default() draws it as the cell's text; a column placeholder unlocks it.
                TextColumn::make('department.name')->label('Department')->searchable()->sortable()->toggleable()->default('No department'),
                // The demo's eight columns overflow Oriel's content width at 1280, so the two widest toggleable ones show from 2xl.
                TextColumn::make('job_title')->searchable()->sortable()->toggleable()->visibleFrom('2xl'),
                TextColumn::make('employment_type')->badge(),
                TextColumn::make('salary')->money('USD')->alignEnd()->sortable()->toggleable(),
                ColorColumn::make('team_color')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('hire_date')->date()->sortable()->toggleable()->visibleFrom('2xl'),
                IconColumn::make('is_active')->label('Active')->sortable(),
            ])
            ->defaultSort('name')
            ->paginationPageOptions([5, 10, 25, 50])
            ->emptyStateHeading('No employees')
            ->filters([
                SelectFilter::make('employment_type')->label('Employment type')->options(EmploymentType::class),
                SelectFilter::make('department')->label('Department')->relationship('department', 'name'),
                TernaryFilter::make('is_active')->label('Is active'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->key('view_profile')
                        ->label('View profile')
                        ->icon('eye')
                        ->slideOver()
                        ->modalWidth(Width::FourExtraLarge)
                        ->modalHeading('View profile')
                        ->modalCancelActionLabel('Cancel')
                        ->schema([
                            TextEntry::make('name')->label('Name'),
                            TextEntry::make('email')->label('Email'),
                            TextEntry::make('phone')->label('Phone'),
                            TextEntry::make('department.name')->label('Department')->placeholder('No department'),
                            TextEntry::make('job_title')->label('Job title'),
                            TextEntry::make('employment_type')->label('Employment type')->badge(),
                            TextEntry::make('salary')->label('Salary')->money('USD'),
                            TextEntry::make('hire_date')->label('Hire date')->date(),
                            IconEntry::make('is_active')->label('Is active'),
                        ]),
                    Action::make('Edit')->key('edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
                    // One action per state, so each route refuses a record already in it.
                    Action::make('Deactivate')
                        ->key('deactivate')
                        ->icon('x')
                        ->color('danger')
                        ->action('/hr/employees/{key}/deactivate')
                        ->requiresConfirmation()
                        ->modalIcon('x')
                        ->modalHeading('Deactivate')
                        ->modalDescription('Are you sure you would like to do this?')
                        ->visible(fn (?Employee $record): bool => $record === null || $record->is_active),
                    Action::make('Activate')
                        ->key('activate')
                        ->icon('check')
                        ->color('success')
                        ->action('/hr/employees/{key}/activate')
                        ->requiresConfirmation()
                        ->modalIcon('check')
                        ->modalHeading('Activate')
                        ->modalDescription('Are you sure you would like to do this?')
                        ->visible(fn (?Employee $record): bool => $record === null || ! $record->is_active),
                    Action::make('Change department')
                        ->key('change_department')
                        ->icon('building-2')
                        ->color('gray')
                        ->action('/hr/employees/{key}/department')
                        ->method('patch')
                        ->prefill()
                        ->modalWidth(Width::Medium)
                        ->modalSubmitActionLabel('Save')
                        ->schema([self::departmentSelect()]),
                    static::deleteAction()->modalIcon('trash-2'),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                BulkAction::make('Change department')
                    ->key('change_department')
                    ->icon('building-2')
                    ->color('gray')
                    ->action('/hr/employees/bulk-department')
                    ->schema([self::departmentSelect()])
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('Toggle active')
                    ->key('toggle_active')
                    ->icon('power')
                    ->color('warning')
                    ->action('/hr/employees/bulk-active')
                    ->schema([
                        ToggleButtons::make('is_active')->label('Is active')->options(['1' => 'Active', '0' => 'Inactive'])->inline()->required(),
                    ])
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make()->action('/hr/employees/bulk-delete'),
            ]);
    }

    private static function departmentSelect(): Select
    {
        return Select::make('department_id')->label('Department')->relationship('department', 'name')->searchable()->preload()->required();
    }

    /** The picked type, whether the state holds the case or its value. */
    private static function employmentType(Get $get): ?EmploymentType
    {
        $type = $get('employment_type');

        return $type instanceof EmploymentType ? $type : EmploymentType::tryFrom((string) $type);
    }

    /** The demo's ten skills, each its own label. */
    private const array SKILLS = ['PHP', 'Laravel', 'JavaScript', 'TypeScript', 'React', 'Vue.js', 'Python', 'SQL', 'Docker', 'AWS'];
}
