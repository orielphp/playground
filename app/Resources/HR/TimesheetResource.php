<?php

namespace App\Resources\HR;

use App\Http\Requests\HR\TimesheetRequest;
use App\Models\HR\Employee;
use App\Models\HR\Task;
use App\Models\HR\Timesheet;
use App\Resources\HR\Pages\EditTimesheet;
use App\Resources\HR\Pages\ListTimesheets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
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
        return [...Arr::except(parent::getPages(), 'view'), 'index' => ListTimesheets::class, 'edit' => EditTimesheet::class];
    }

    public static function form(Form $form): Form
    {
        $total = function (Get $get, Set $set): void {
            $set('total_cost', self::totalCost($get('hours'), $get('hourly_rate')));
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
                        ->when(is_numeric($get('project_id')), fn (Builder $query): Builder => $query->where('project_id', $get('project_id')))
                        ->orderBy('title')
                        ->pluck('title', 'id')
                        ->all())
                    ->searchable(),
                DatePicker::make('date')->label('Date')->required()->default(fn (): string => now()->toDateString()),
                // shortcut: the demo's minValue() and maxValue() also set the inputs' bounds, Oriel's TextInput has no minValue() or maxValue(), a numeric bounds member unlocks it.
                TextInput::make('hours')->label('Hours')->numeric()->step(0.5)->rules(['min:0', 'max:999.9'])->suffix('hours')->required()->live(onBlur: true)->afterStateUpdated($total),
                // shortcut: the demo's mask('99') keeps the minutes to two digits while typing, Oriel's TextInput has no mask(), so the rules hold it to 0 to 59 on submit; an input mask member unlocks it.
                TextInput::make('minutes')->label('Minutes')->required()->integer()->rules(['min:0', 'max:59'])->suffix('min')->default(0),
                Toggle::make('is_billable')->label('Billable')->default(true)->columnSpanFull(),
                TextInput::make('hourly_rate')->label('Hourly rate')->required()->numeric()->prefix('$')->rules(['min:0', 'max:999999.99'])->live(onBlur: true)->afterStateUpdated($total),
                TextInput::make('total_cost')->label('Total cost')->numeric()->prefix('$')->disabled()->dehydrated(),
                Textarea::make('description')->label('Description')->rows(2)->maxLength(65535)->columnSpanFull(),
            ]),
        ]);
    }

    /** The demo's mutateFormDataBefore*(): the cost is the hours at the rate, whatever the browser sent. */
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'total_cost' => self::totalCost($data['hours'] ?? 0, $data['hourly_rate'] ?? 0)];
    }

    public static function mutateFormDataBeforeSave(array $data): array
    {
        return static::mutateFormDataBeforeCreate($data);
    }

    public static function totalCost(mixed $hours, mixed $rate): string
    {
        return number_format((is_numeric($hours) ? (float) $hours : 0.0) * (is_numeric($rate) ? (float) $rate : 0.0), 2, '.', '');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['employee', 'project', 'task']))
            ->columns([
                // The demo's Count::make() on Employee draws nothing live (checklist, "Inventory items not found live"), so it is left out.
                TextColumn::make('employee.name')->label('Employee')->searchable()->sortable()->weight('medium'),
                TextColumn::make('project.name')->label('Project')->searchable()->sortable(),
                // shortcut: the demo's placeholder('No task') draws in the muted placeholder colour, Oriel's TextColumn has no placeholder(), so default() draws it as the cell's text; a column placeholder unlocks it.
                TextColumn::make('task.title')
                    ->label('Task')
                    ->searchable()
                    ->limit(30)
                    ->tooltip(fn (?string $state): ?string => filled($state) && mb_strlen($state) > 30 ? $state : null)
                    ->toggleable()
                    // The demo's eight columns overflow Oriel's content width at 1280, so Task and Hourly rate (toggleable) show from 2xl.
                    ->visibleFrom('2xl')
                    ->default('No task'),
                // shortcut: the demo's Range::make()->minimalDateTimeDifference() draws the range as dates, Oriel's Range has no date formatting, so a using() summarizer formats the bounds; a date aware Range unlocks it.
                TextColumn::make('date')->date()->sortable()->summarize(Summarizer::make()->using(fn (Builder $query): ?string => self::dateRange($query))),
                TextColumn::make('hours')->numeric(1)->alignEnd()->sortable()->summarize([Sum::make()->label('Total'), Average::make()->label('Avg')]),
                IconColumn::make('is_billable')->label('Billable')->toggleable(),
                TextColumn::make('hourly_rate')->money('USD')->alignEnd()->sortable()->toggleable()->visibleFrom('2xl')->copyable(),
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
                        ->when($data['from'] ?? null, fn (Builder $query, mixed $date): Builder => $query->whereDate('date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, mixed $date): Builder => $query->whereDate('date', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        'from' => filled($data['from'] ?? null) ? 'From '.CarbonImmutable::parse($data['from'])->toFormattedDateString() : null,
                        'until' => filled($data['until'] ?? null) ? 'Until '.CarbonImmutable::parse($data['until'])->toFormattedDateString() : null,
                    ])),
            ])
            ->paginationPageOptions([5, 10, 25, 50])
            ->emptyStateHeading('No timesheets')
            ->recordActions([
                Action::make('Toggle billable')
                    ->key('toggle_billable')
                    ->iconButton()
                    ->tooltip('Toggle billable')
                    ->icon(fn (?Timesheet $record): string => $record?->is_billable ? 'dollar-sign' : 'ban')
                    ->color(fn (?Timesheet $record): string => $record?->is_billable ? 'success' : 'gray')
                    ->disabled(fn (?Timesheet $record): bool => $record !== null && self::isLocked($record))
                    ->action('/timesheets/{key}/billable'),
                Action::make('Edit')->key('edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
            ])
            ->toolbarActions([
                BulkAction::make('Mark billable')->key('mark_billable')->icon('dollar-sign')->color('success')
                    ->action('/timesheets/bulk-billable')
                    ->requiresConfirmation()
                    ->modalHeading('Mark billable')
                    ->modalDescription('Are you sure you would like to do this?')
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('Mark non billable')->key('mark_non_billable')->icon('ban')->color('gray')
                    ->action('/timesheets/bulk-non-billable')
                    ->requiresConfirmation()
                    ->modalHeading('Mark non billable')
                    ->modalDescription('Are you sure you would like to do this?')
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make()->action('/timesheets/bulk-delete'),
            ]);
    }

    /** The demo disables Toggle billable on an entry more than a week old. */
    public static function isLocked(Timesheet $timesheet): bool
    {
        return $timesheet->date->isBefore(now()->subDays(7));
    }

    /**
     * "Aug 28, 2026 - Nov 26, 2026", one date when both ends fall on the same day.
     *
     * @param  Builder<Timesheet>  $query
     */
    private static function dateRange(Builder $query): ?string
    {
        // Over a subquery, so the page summary's limit and offset pick the rows before the aggregate.
        $bounds = DB::query()->fromSub((clone $query)->toBase()->select($query->qualifyColumn('date')), 'rows')->selectRaw('min(date) as low, max(date) as high')->first();
        $low = is_string($bounds?->low) ? CarbonImmutable::parse($bounds->low)->toFormattedDateString() : null;
        $high = is_string($bounds?->high) ? CarbonImmutable::parse($bounds->high)->toFormattedDateString() : null;

        return $low === null || $high === null ? null : ($low === $high ? $low : "{$low} - {$high}");
    }
}
