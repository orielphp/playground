<?php

namespace App\Resources\HR;

use App\Http\Requests\HR\TimesheetRequest;
use App\Models\HR\Employee;
use App\Models\HR\Task;
use App\Models\HR\Timesheet;
use App\Resources\HR\Pages\CreateTimesheet;
use App\Resources\HR\Pages\EditTimesheet;
use App\Resources\HR\Pages\ListTimesheets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Range;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

/** The demo's timesheets (`app/Filament/Resources/HR/Timesheets`), at the demo's `/timesheets`: no view page. */
class TimesheetResource extends Resource
{
    protected static ?string $model = Timesheet::class;

    protected static ?string $slug = 'hr-timesheets';

    protected static ?string $navigationIcon = 'clock';

    protected static ?string $navigationGroup = 'Projects';

    protected static ?int $navigationSort = 9;

    protected static ?string $storeRequest = TimesheetRequest::class;

    protected static ?string $updateRequest = TimesheetRequest::class;

    public static function getPages(): array
    {
        return [...Arr::except(parent::getPages(), 'view'), 'index' => ListTimesheets::class, 'create' => CreateTimesheet::class, 'edit' => EditTimesheet::class];
    }

    public static function form(Form $form): Form
    {
        $total = function (Get $get, Set $set): void {
            $set('total_cost', self::totalCost($get->float('hours'), $get->float('hourly_rate')));
        };

        return $form->schema([
            Section::make('Timesheet Entry')->columns(2)->columnSpanFull()->schema([
                Select::make('employee_id')
                    ->label('Employee')
                    ->relationship('employee', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (mixed $state, Get $get, Set $set) use ($total): void {
                        $rate = is_numeric($state) ? Employee::query()->whereKey($state)->value('hourly_rate') : null;

                        if ($rate !== null) {
                            $set('hourly_rate', $rate);
                            $total($get, $set);
                        }
                    }),
                Select::make('project_id')->label('Project')->relationship('project', 'name')->searchable()->preload()->required()->live(),
                Select::make('task_id')
                    ->label('Task')
                    ->options(fn (Get $get): array => Task::query()
                        ->when($get->filled('project_id'), fn (Builder $query): Builder => $query->where('project_id', $get->integer('project_id')))
                        ->orderBy('title')
                        ->pluck('title', 'id')
                        ->all())
                    ->searchable(),
                DatePicker::make('date')->label('Date')->required()->default(fn (): string => now()->toDateString()),
                TextInput::make('hours')->label('Hours')->numeric()->step(0.5)->minValue(0)->maxValue(999.9)->suffix('hours')->required()->live(onBlur: true)->afterStateUpdated($total),
                TextInput::make('minutes')->label('Minutes')->required()->integer()->minValue(0)->maxValue(59)->mask('99')->suffix('min')->default(0),
                Toggle::make('is_billable')->label('Billable')->default(true)->columnSpanFull(),
                TextInput::make('hourly_rate')->label('Hourly rate')->required()->numeric()->prefix('$')->minValue(0)->maxValue(999999.99)->live(onBlur: true)->afterStateUpdated($total),
                TextInput::make('total_cost')->label('Total cost')->numeric()->prefix('$')->disabled()->dehydrated(),
                Textarea::make('description')->label('Description')->rows(2)->maxLength(65535)->columnSpanFull(),
            ]),
        ]);
    }

    public static function totalCost(mixed $hours, mixed $rate): string
    {
        return number_format((is_numeric($hours) ? (float) $hours : 0.0) * (is_numeric($rate) ? (float) $rate : 0.0), 2, '.', '');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['employee', 'project', 'task']))
            // The demo names none, so v5 would name every row's link "timesheet"; the employee and day name the record.
            ->recordTitle(fn (Timesheet $record): string => "{$record->employee?->name}, {$record->date->toFormattedDateString()}")
            ->columns([
                // The demo's Count::make() on Employee draws nothing live (checklist, "Inventory items not found live"), so it is left out.
                TextColumn::make('employee.name')->label('Employee')->searchable()->sortable()->weight('medium'),
                TextColumn::make('project.name')->label('Project')->searchable()->sortable(),
                TextColumn::make('task.title')
                    ->label('Task')
                    ->searchable()
                    ->limit(30)
                    ->tooltip(fn (?string $state): ?string => filled($state) && mb_strlen($state) > 30 ? $state : null)
                    ->toggleable()
                    ->placeholder('No task'),
                TextColumn::make('date')->date()->sortable()->summarize(Range::make()->minimalDateTimeDifference()),
                TextColumn::make('hours')->numeric(1)->alignEnd()->sortable()->summarize([Sum::make()->label('Total'), Average::make()->label('Avg')]),
                IconColumn::make('is_billable')->label('Billable')->toggleable(),
                TextColumn::make('hourly_rate')->money('USD')->alignEnd()->sortable()->toggleable()->copyable(),
                TextColumn::make('total_cost')->money('USD')->alignEnd()->sortable()->summarize(Sum::make()->money('USD')),
            ])
            ->defaultSort('date', 'desc')
            ->groups([
                Group::make('employee')->column('employee.name')->label('Employee')->collapsible(),
                Group::make('project')->column('project.name')->label('Project')->collapsible(),
                Group::make('date')->label('Date')->date('M j, Y')->collapsible(),
            ])
            ->filters([
                SelectFilter::make('employee')->label('Employee')->relationship('employee', 'name'),
                SelectFilter::make('project')->label('Project')->relationship('project', 'name'),
                TernaryFilter::make('is_billable')->label('Is billable'),
                Filter::make('date_range')
                    ->label('Date range')
                    ->schema([DatePicker::make('from')->label('From'), DatePicker::make('until')->label('Until')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(filled($data['from'] ?? null), fn (Builder $query): Builder => $query->whereDate('date', '>=', Arr::string($data, 'from')))
                        ->when(filled($data['until'] ?? null), fn (Builder $query): Builder => $query->whereDate('date', '<=', Arr::string($data, 'until'))))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        'from' => filled($data['from'] ?? null) ? 'From '.CarbonImmutable::parse($data['from'])->toFormattedDateString() : null,
                        'until' => filled($data['until'] ?? null) ? 'Until '.CarbonImmutable::parse($data['until'])->toFormattedDateString() : null,
                    ])),
            ])
            ->recordActions([
                Action::make('Toggle billable')
                    ->key('toggle_billable')
                    ->iconButton()
                    ->tooltip('Toggle billable')
                    ->icon(fn (?Timesheet $record): string => $record?->is_billable ? 'dollar-sign' : 'ban')
                    ->color(fn (?Timesheet $record): string => $record?->is_billable ? 'success' : 'gray')
                    ->disabled(fn (?Timesheet $record): bool => $record !== null && self::isLocked($record))
                    ->authorize(fn (?Timesheet $record): bool => $record === null || PolicyCheck::allows('update', $record))
                    ->action(fn (Timesheet $record) => $record->update(['is_billable' => ! $record->is_billable])),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('Mark billable')->key('mark_billable')->icon('dollar-sign')->color('success')
                    ->requiresConfirmation()
                    ->authorizeIndividualRecords(fn (Model $record): bool => PolicyCheck::allows('update', $record))
                    ->action(fn (Collection $records) => self::setBillable($records, true))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('Mark non billable')->key('mark_non_billable')->icon('ban')->color('gray')
                    ->requiresConfirmation()
                    ->authorizeIndividualRecords(fn (Model $record): bool => PolicyCheck::allows('update', $record))
                    ->action(fn (Collection $records) => self::setBillable($records, false))
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ]);
    }

    /** @param  Collection<int, Timesheet>  $records */
    private static function setBillable(Collection $records, bool $billable): void
    {
        $records->each(fn (Timesheet $record) => $record->update(['is_billable' => $billable]));
    }

    /** The demo disables Toggle billable on an entry more than a week old. */
    public static function isLocked(Timesheet $timesheet): bool
    {
        return $timesheet->date->isBefore(now()->subDays(7));
    }
}
