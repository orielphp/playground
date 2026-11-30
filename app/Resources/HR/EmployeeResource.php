<?php

namespace App\Resources\HR;

use App\Enums\HR\EmploymentType;
use App\Http\Requests\HR\EmployeeRequest;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Resources\HR\Pages\EditEmployee;
use App\Resources\HR\Pages\ListEmployees;
use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Arr;
use Oriel\Oriel\Notifications\Notification;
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
                        ->unique(Employee::class, 'email', ignoreRecord: true),
                    TextInput::make('phone')->label('Phone')->tel()->mask('(999) 999-9999')->maxLength(255),
                    DatePicker::make('date_of_birth')->label('Date of birth')->maxDate(fn (): string => now()->toDateString()),
                    ColorPicker::make('team_color')->label('Team color')->hex(),
                    CheckboxList::make('skills')
                        ->label('Skills')
                        ->options(array_combine(self::SKILLS, self::SKILLS))
                        ->columns(5)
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
                    TextInput::make('salary')->label('Salary')->numeric()->prefix('$')->minValue(0)->maxValue(99999999.99)->visible($salaried),
                    TextInput::make('hourly_rate')->label('Hourly rate')->numeric()->prefix('$')->minValue(0)->maxValue(999999.99)->visible(fn (Get $get): bool => ! $salaried($get) && self::employmentType($get) !== null),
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
                TextColumn::make('department.name')->label('Department')->searchable()->sortable()->toggleable()->placeholder('No department'),
                TextColumn::make('job_title')->searchable()->sortable()->toggleable(),
                TextColumn::make('employment_type')->badge(),
                TextColumn::make('salary')->money('USD')->alignEnd()->sortable()->toggleable(),
                ColorColumn::make('team_color')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('hire_date')->date()->sortable()->toggleable(),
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
                    // The demo's toggle_active: one action whose label, icon, colour and heading follow the record.
                    Action::make('Toggle active')
                        ->key('toggle_active')
                        ->label(fn (Employee $record): string => $record->is_active ? 'Deactivate' : 'Activate')
                        ->icon(fn (Employee $record): string => $record->is_active ? 'x' : 'check')
                        ->color(fn (Employee $record): string => $record->is_active ? 'danger' : 'success')
                        ->requiresConfirmation()
                        ->action(function (Employee $record): void {
                            static::authorizeMutation('update', $record);
                            $record->update(['is_active' => ! $record->is_active]);

                            Notification::make()->title($record->is_active ? 'Employee activated' : 'Employee deactivated')->success()->send();
                        })
                        ->modalHeading(fn (Employee $record): string => $record->is_active ? 'Deactivate' : 'Activate'),
                    Action::make('Change department')
                        ->key('change_department')
                        ->icon('building-2')
                        ->color('gray')
                        ->modalWidth(Width::Medium)
                        ->modalSubmitActionLabel('Save')
                        ->fillForm(fn (Employee $record): array => [
                            'department_id' => $record->department_id,
                        ])
                        ->schema([self::departmentSelect()])
                        ->before(fn (Employee $record) => static::authorizeMutation('update', $record))
                        ->action(fn (Employee $record, array $data) => $record->update($data)),
                    static::deleteAction(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                // Oriel finds a closure by key across a table's row and bulk actions, so the bulk ones take their own keys.
                BulkAction::make('Change department')
                    ->key('bulk_change_department')
                    ->icon('building-2')
                    ->color('gray')
                    ->action(fn (Collection $records, array $data) => static::updateEach($records, ['department_id' => $data['department_id']]))
                    ->schema([self::departmentSelect()])
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('Toggle active')
                    ->key('bulk_toggle_active')
                    ->icon('power')
                    ->color('warning')
                    ->action(fn (Collection $records, array $data) => static::updateEach($records, ['is_active' => (bool) $data['is_active']]))
                    ->schema([
                        ToggleButtons::make('is_active')->label('Is active')->options(['1' => 'Active', '0' => 'Inactive'])->inline()->required(),
                    ])
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make()->action('/hr/employees/bulk-delete'),
            ]);
    }

    private static function departmentSelect(): Select
    {
        // The row and bulk Change department modals are drawn with the page, where v5 draws each on mount, so their two selects share one read of the departments.
        return Select::make('department_id')->label('Department')->options(fn (): array => RequestMemo::remember(self::class.'::departmentOptions', fn (): array => Department::query()->pluck('name', 'id')->all()))->searchable()->required();
    }

    /** The picked type, whether the state holds the case or its value. */
    private static function employmentType(Get $get): ?EmploymentType
    {
        $type = $get('employment_type');

        return $type instanceof EmploymentType ? $type : (is_string($type) ? EmploymentType::tryFrom($type) : null);
    }

    /** The demo's ten skills, each its own label. */
    private const array SKILLS = ['PHP', 'Laravel', 'JavaScript', 'TypeScript', 'React', 'Vue.js', 'Python', 'SQL', 'Docker', 'AWS'];

    /**
     * A bulk write: each record of the selection asked the resource's update, then written, as the playground's bulk routes did.
     *
     * @param  Collection<int, Model>  $records
     * @param  array<string, mixed>  $attributes
     */
    public static function updateEach(Collection $records, array $attributes): void
    {
        $records->each(fn (Model $record) => static::authorizeMutation('update', $record));
        $records->each(fn (Model $record) => $record->update($attributes));

        Notification::make()->title(trans_choice('1 employee updated|:count employees updated', $records->count(), ['count' => $records->count()]))->success()->send();
    }
}
