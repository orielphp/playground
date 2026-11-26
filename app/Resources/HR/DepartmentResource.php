<?php

namespace App\Resources\HR;

use App\Models\HR\Department;
use App\Resources\HR\Pages\ManageDepartments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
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

    /**
     * shortcut: the demo links a result to the list with its View modal open (`?tableAction=view&tableActionRecord=`), Oriel has no table action addressed by url, so the result opens the list searched for the department; a url addressed record action unlocks it.
     */
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        /** @var Department $record */
        return static::getUrl('index').'?'.http_build_query(['search' => $record->name]);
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
                ->afterStateUpdated(fn (?Department $record, mixed $state, Set $set) => $record === null ? $set('slug', Str::slug((string) $state)) : null),
            TextInput::make('slug')->label('Slug')->disabled()->dehydrated()->required()->maxLength(255),
            Select::make('parent_id')
                ->label('Parent department')
                // The demo's relationship('parent', 'name', top level only) with preload(): a page header action's modal has no model for relationship(), so the same options are listed whole.
                ->options(fn (): array => Department::query()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->columnSpanFull(),
            Textarea::make('description')->label('Description')->rows(3)->maxLength(65535)->columnSpanFull(),
            // shortcut: the demo's minValue(0) and maxValue() also set the input's bounds, Oriel's TextInput has no minValue() or maxValue(), a numeric bounds member unlocks it.
            TextInput::make('budget')->label('Budget')->required()->numeric()->prefix('$')->rules(['min:0', 'max:9999999999.99'])->default(0),
            TextInput::make('headcount_limit')->label('Headcount limit')->required()->integer()->rules(['min:0', 'max:2147483647'])->default(0),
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
            ->modalHeading('Create department')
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
                // shortcut: the demo's placeholder('Top level') draws in the muted placeholder colour, Oriel's TextColumn has no placeholder(), so default() draws it as the cell's text; a column placeholder unlocks it.
                TextColumn::make('parent.name')->label('Parent')->toggleable()->default('Top level'),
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
                        ->modalHeading('Edit department')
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
                            TextInput::make('budget')->label('Budget')->required()->numeric()->prefix('$')->rules(['min:0', 'max:9999999999.99']),
                        ]),
                    // Run at once, with no confirmation, as the demo's toggle does. One action per state, so each route refuses a record already in it.
                    Action::make('Deactivate')
                        ->key('deactivate')
                        ->icon('x')
                        ->color('danger')
                        ->action('/hr/departments/{key}/deactivate')
                        ->visible(fn (?Department $record): bool => $record === null || $record->is_active),
                    Action::make('Activate')
                        ->key('activate')
                        ->icon('check')
                        ->color('success')
                        ->action('/hr/departments/{key}/activate')
                        ->visible(fn (?Department $record): bool => $record === null || ! $record->is_active),
                    ReplicateAction::make()
                        ->icon('copy')
                        ->action('/hr/departments/{key}/replicate')
                        ->requiresConfirmation()
                        ->modalIcon('copy')
                        ->modalHeading('Replicate department')
                        ->modalDescription('Are you sure you would like to do this?')
                        ->modalSubmitActionLabel('Replicate'),
                    DeleteAction::make()
                        ->action('/hr/departments/{key}')
                        ->modalIcon('trash-2')
                        ->modalHeading('Delete department'),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action('/hr/departments/bulk-delete'),
            ]);
    }
}
