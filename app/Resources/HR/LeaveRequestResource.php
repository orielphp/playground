<?php

namespace App\Resources\HR;

use App\Enums\HR\LeaveStatus;
use App\Enums\HR\LeaveType;
use App\Http\Requests\HR\LeaveRequestRequest;
use App\Models\HR\LeaveRequest;
use App\Resources\HR\Pages\CreateLeaveRequest;
use App\Resources\HR\Pages\EditLeaveRequest;
use App\Resources\HR\Pages\ListLeaveRequests;
use App\Resources\HR\Pages\ViewLeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Enums\Width;

/** The demo's HR leave requests (`app/Filament/Resources/HR/LeaveRequests`). */
class LeaveRequestResource extends Resource
{
    protected static ?string $model = LeaveRequest::class;

    protected static ?string $navigationIcon = 'calendar-days';

    protected static ?string $navigationGroup = 'HR';

    protected static ?int $navigationSort = 10;

    protected static ?string $storeRequest = LeaveRequestRequest::class;

    protected static ?string $updateRequest = LeaveRequestRequest::class;

    public static function getPages(): array
    {
        return [...parent::getPages(), 'index' => ListLeaveRequests::class, 'create' => CreateLeaveRequest::class, 'view' => ViewLeaveRequest::class, 'edit' => EditLeaveRequest::class];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) LeaveRequest::query()->where('status', LeaveStatus::Pending)->count();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Leave Details')->columns(2)->columnSpanFull()->schema([
                Select::make('employee_id')->label('Employee')->relationship('employee', 'name')->searchable()->preload()->required(),
                ToggleButtons::make('type')->label('Type')->options(LeaveType::class)->inline()->required()->columnSpanFull(),
                DatePicker::make('start_date')->label('Start date')->required()->live()->afterStateUpdated(self::calculateDays(...)),
                DatePicker::make('end_date')
                    ->label('End date')
                    ->required()
                    ->minDate(fn (Get $get): ?string => $get->string('start_date', isNullable: true))
                    ->live()
                    ->afterStateUpdated(self::calculateDays(...)),
                TimePicker::make('start_time')->label('Start time (half days)')->seconds(false),
                TimePicker::make('end_time')->label('End time (half days)')->seconds(false),
                TextInput::make('days_requested')->label('Days requested')->numeric()->step(0.5)->minValue(0)->maxValue(999.9)->disabled()->dehydrated()->required(),
                Textarea::make('reason')->label('Reason')->required()->maxLength(65535)->columnSpanFull(),
            ]),
            Section::make('Review')->hiddenOn(Operation::Create)->columns(2)->columnSpanFull()->schema([
                TextEntry::make('notice')->label('Notice')->state('Note: Approving this request will deduct days from the employee\'s leave balance.')->columnSpanFull(),
                ToggleButtons::make('status')->label('Status')->options(LeaveStatus::class)->inline()->required()->columnSpanFull(),
                Select::make('approver_id')->label('Approver')->relationship('approver', 'name')->searchable(),
                Textarea::make('reviewer_notes')->label('Reviewer notes')->maxLength(65535),
            ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Leave Details')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('employee.name')->label('Employee'),
                TextEntry::make('type')->label('Type')->badge(),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('start_date')->label('Start date')->date(),
                TextEntry::make('end_date')->label('End date')->date(),
                TextEntry::make('days_requested')->label('Days requested')->suffix(' days'),
                TextEntry::make('start_time')->label('Start time (half days)')->time('H:i')->placeholder('N/A'),
                TextEntry::make('end_time')->label('End time (half days)')->time('H:i')->placeholder('N/A'),
                TextEntry::make('reason')->label('Reason')->columnSpanFull(),
            ]),
            Section::make('Review')->columns(2)->columnSpanFull()->schema([
                TextEntry::make('approver.name')->label('Approver')->placeholder('Not yet assigned'),
                TextEntry::make('reviewed_at')->label('Reviewed at')->dateTime('M j, Y H:i:s')->placeholder('Not yet reviewed'),
                TextEntry::make('reviewer_notes')->label('Reviewer notes')->placeholder('No notes')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['employee', 'approver']))
            // The demo names none, so v5 would name every row's link "leave request"; the employee and first day name the record.
            ->recordTitle(fn (LeaveRequest $record): string => "{$record->employee?->name}, {$record->start_date->toFormattedDateString()}")
            ->columns([
                TextColumn::make('employee.name')->label('Employee')->searchable()->sortable()->weight('medium'),
                TextColumn::make('type')->badge(),
                SelectColumn::make('status')
                    ->options(LeaveStatus::class)
                    ->selectablePlaceholder(false)
                    ->rules(['required'])
                    ->updateStateUsing('/hr/leave-requests/{key}/cell', 'patch'),
                TextColumn::make('start_date')->date()->sortable(),
                TextColumn::make('end_date')->date()->sortable(),
                TextColumn::make('days_requested')->numeric(1)->alignEnd()->sortable()->summarize(Sum::make()),
                TextColumn::make('approver.name')->label('Approver')->toggleable(isToggledHiddenByDefault: true)->placeholder('Not assigned'),
            ])
            ->defaultSort('start_date', 'desc')
            ->paginationPageOptions([5, 10, 25, 50])
            ->emptyStateHeading('No leave requests')
            ->recordActions([
                ActionGroup::make([
                    static::approveAction(),
                    static::rejectAction(),
                    Action::make('View')->key('view')->icon('eye')->color('gray')->url(static::rowRouteUrl('view')),
                    Action::make('Edit')->key('edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
                    static::deleteAction(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                // Oriel finds a closure by key across a table's row and bulk actions, so the bulk ones take their own keys.
                BulkAction::make('Approve')
                    ->key('bulk_approve')
                    ->icon('check')
                    ->color('success')
                    ->action(fn (Collection $records) => static::pendingIn($records)->each->update(['status' => LeaveStatus::Approved, 'reviewed_at' => now()]))
                    ->requiresConfirmation()
                    ->modalHeading('Approve selected')
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('Reject')
                    ->key('bulk_reject')
                    ->icon('x')
                    ->color('danger')
                    ->action(fn (Collection $records, array $data) => static::pendingIn($records)->each->update(['status' => LeaveStatus::Rejected, 'reviewer_notes' => $data['reviewer_notes'], 'reviewed_at' => now()]))
                    ->schema([self::reasonField()])
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make()->action('/hr/leave-requests/bulk-delete'),
            ]);
    }

    /** Drawn on pending requests only, in the row menu and the view page's header. */
    public static function approveAction(): Action
    {
        return Action::make('Approve')
            ->key('approve')
            ->icon('check')
            ->color('success')
            ->visible(fn (?LeaveRequest $record): bool => $record?->status === LeaveStatus::Pending)
            ->requiresConfirmation()
            ->action(function (LeaveRequest $record): void {
                static::authorizeMutation('update', $record);
                $record->update(['status' => LeaveStatus::Approved, 'reviewed_at' => now()]);

                Notification::make()->title('Leave request approved')->success()->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('Reject')
            ->key('reject')
            ->icon('x')
            ->color('danger')
            ->visible(fn (?LeaveRequest $record): bool => $record?->status === LeaveStatus::Pending)
            ->modalWidth(Width::Medium)
            ->modalSubmitActionLabel('Reject')
            ->schema([self::reasonField()])
            ->action(function (LeaveRequest $record, array $data): void {
                static::authorizeMutation('update', $record);
                $record->update(['status' => LeaveStatus::Rejected, 'reviewer_notes' => $data['reviewer_notes'], 'reviewed_at' => now()]);

                Notification::make()->title('Leave request rejected')->danger()->send();
            });
    }

    /**
     * The selection's pending requests, each asked the resource's update.
     *
     * @param  Collection<int, Model>  $records
     * @return Collection<int, LeaveRequest>
     */
    public static function pendingIn(Collection $records): Collection
    {
        return $records->filter(fn (Model $record): bool => $record instanceof LeaveRequest && $record->status === LeaveStatus::Pending)
            ->values()
            ->each(fn (LeaveRequest $record) => static::authorizeMutation('update', $record));
    }

    private static function reasonField(): Textarea
    {
        return Textarea::make('reviewer_notes')->label('Reason for rejection')->required()->maxLength(65535);
    }

    private static function calculateDays(Get $get, Set $set): void
    {
        $days = self::days($get('start_date'), $get('end_date'));

        if ($days !== null) {
            $set('days_requested', $days);
        }
    }

    /** The demo's count: end minus start plus one, never under half a day. */
    public static function days(mixed $start, mixed $end): ?float
    {
        if (! is_string($start) || $start === '' || ! is_string($end) || $end === '') {
            return null;
        }

        return max(0.5, CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1);
    }
}
