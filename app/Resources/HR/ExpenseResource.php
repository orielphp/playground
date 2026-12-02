<?php

namespace App\Resources\HR;

use App\Enums\HR\ExpenseCategory;
use App\Enums\HR\ExpenseStatus;
use App\Http\Requests\HR\ExpenseRequest;
use App\Models\HR\Expense;
use App\Resources\HR\Pages\CreateExpense;
use App\Resources\HR\Pages\EditExpense;
use App\Resources\HR\Pages\ListExpenses;
use App\Resources\HR\Pages\ViewExpense;
use App\Support\UploadClaims;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry\TableColumn as EntryTableColumn;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Uploads\Upload;

/** The demo's HR expenses (`app/Filament/Resources/HR/Expenses`). */
class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static ?string $recordTitleAttribute = 'expense_number';

    protected static ?string $navigationIcon = 'receipt';

    protected static ?string $navigationGroup = 'HR';

    protected static ?int $navigationSort = 11;

    protected static ?string $storeRequest = ExpenseRequest::class;

    protected static ?string $updateRequest = ExpenseRequest::class;

    public static function getPages(): array
    {
        return [...parent::getPages(), 'index' => ListExpenses::class, 'create' => CreateExpense::class, 'view' => ViewExpense::class, 'edit' => EditExpense::class];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) Expense::query()->where('status', ExpenseStatus::Submitted)->count();
    }

    /** The demo's CreateExpense wizard on create, its ExpenseForm sections on edit. */
    public static function form(Form $form): Form
    {
        if ($form->getOperation() === Operation::Create) {
            return $form->schema([
                Wizard::make()->label('Create expense')->steps([
                    Step::make('Details')->icon('info')->columns(2)->schema([
                        ...self::detailFields(),
                        Textarea::make('description')->label('Description')->required()->maxLength(65535)->columnSpanFull(),
                        TextEntry::make('policy_notice')->state('Expenses over $500 require manager approval. Expenses over $5,000 require VP approval.')->columnSpanFull(),
                    ]),
                    Step::make('Line Items')->icon('list')->schema([self::linesRepeater()]),
                    Step::make('Review')->icon('circle-check')->columns(2)->schema(self::summaryFields()),
                ]),
            ]);
        }

        return $form->schema([
            Section::make('Details')->columns(2)->columnSpanFull()->schema([
                ...self::detailFields(),
                ToggleButtons::make('status')->label('Status')->options(ExpenseStatus::class)->inline()->required()->default(ExpenseStatus::Draft->value)->columnSpanFull(),
                Textarea::make('description')->label('Description')->required()->maxLength(65535)->columnSpanFull(),
            ]),
            Section::make('Line Items')->columnSpanFull()->schema([self::linesRepeater()->hiddenLabel()]),
            Section::make('Summary')->columns(2)->columnSpanFull()->schema(self::summaryFields()),
        ]);
    }

    /** @return list<Component> */
    private static function detailFields(): array
    {
        return [
            TextInput::make('expense_number')
                ->label('Expense number')
                ->default(fn (): string => 'EXP-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT))
                ->disabled()
                ->dehydrated()
                ->required()
                ->maxLength(255)
                ->rules(fn (?Expense $record): array => [Rule::unique('hr_expenses', 'expense_number')->ignore($record)]),
            Select::make('employee_id')->label('Employee')->relationship('employee', 'name')->searchable()->preload()->required(),
            Select::make('project_id')->label('Project')->relationship('project', 'name')->searchable()->preload(),
            ToggleButtons::make('category')->label('Category')->options(ExpenseCategory::class)->inline()->required()->columnSpanFull(),
        ];
    }

    /** A line's quantity (one when unset) times its unit price, read as the browser sends them. */
    private static function lineAmount(mixed $quantity, mixed $unitPrice): float
    {
        return ($quantity === null ? 1 : (is_numeric($quantity) ? (int) $quantity : 0)) * (is_numeric($unitPrice) ? (float) $unitPrice : 0.0);
    }

    /**
     * The demo's line hooks: a quantity or unit price sets its row's amount, and the repeater's own afterStateUpdated(), which runs after the field's as v5 bubbles it, sets the total, also when a row is added or deleted. The server derives both again on save (ExpenseLine), whatever the browser sent.
     */
    public static function linesRepeater(): Repeater
    {
        $amount = function (Get $get, Set $set): void {
            $set('amount', number_format(self::lineAmount($get('quantity'), $get('unit_price')), 2, '.', ''));
        };

        return Repeater::make('expenseLines')
            ->label('Expense lines')
            ->relationship('expenseLines')
            ->addActionLabel('Add to expense lines')
            ->defaultItems(1)
            ->afterStateUpdated(function (?array $state, Set $set): void {
                $set('total_amount', number_format(collect($state ?? [])
                    ->sum(fn (mixed $line): float => is_array($line) ? self::lineAmount($line['quantity'] ?? null, $line['unit_price'] ?? null) : 0.0), 2, '.', ''));
            })
            ->table([
                TableColumn::make('Description'),
                TableColumn::make('Quantity')->width('100px'),
                TableColumn::make('Unit Price')->width('120px'),
                TableColumn::make('Amount')->width('120px'),
                TableColumn::make('Date')->width('150px'),
            ])
            ->schema([
                TextInput::make('description')->label('Description')->required()->maxLength(255),
                TextInput::make('quantity')->label('Quantity')->integer()->minValue(1)->maxValue(2147483647)->default(1)->required()->live(onBlur: true)->afterStateUpdated($amount),
                TextInput::make('unit_price')->label('Unit Price')->numeric()->prefix('$')->minValue(0)->maxValue(99999999.99)->required()->live(onBlur: true)->afterStateUpdated($amount),
                TextInput::make('amount')->label('Amount')->numeric()->prefix('$')->disabled()->dehydrated(),
                DatePicker::make('date')->label('Date')->required()->default(fn (): string => now()->toDateString()),
            ])
            ->columnSpanFull();
    }

    /** @return list<Component> */
    private static function summaryFields(): array
    {
        return [
            TextInput::make('total_amount')->label('Total amount')->numeric()->prefix('$')->disabled()->dehydrated(),
            Select::make('currency')->label('Currency')->required()->options(['USD' => 'USD'])->default('USD')->disabled()->dehydrated()->rules(['in:USD']),
            static::receiptField(),
            Textarea::make('notes')->label('Notes')->maxLength(65535)->columnSpanFull(),
        ];
    }

    /** Shared with the upload route, so the endpoint validates what the field declares. */
    public static function receiptField(): FileUpload
    {
        return FileUpload::make('receipt_path')
            ->label('Receipt path')
            ->uploadUrl(fn (): string => route('hr.expenses.receipts', absolute: false))
            ->disk('public');
    }

    /** The upload field claimed after the save commits and for this record (UploadClaims). */
    private const UPLOADS = ['receipt_path' => ['public', 'expense-receipts', false]];

    /** @param  array<string, mixed>  $data */
    public static function handleRecordCreation(array $data): Model
    {
        return UploadClaims::save($data, self::UPLOADS, null, static fn (array $data): Model => parent::handleRecordCreation($data));
    }

    /** @param  array<string, mixed>  $data */
    public static function handleRecordUpdate(Model $record, array $data): Model
    {
        return UploadClaims::save($data, self::UPLOADS, $record, static fn (array $data): Model => parent::handleRecordUpdate($record, $data));
    }

    /**
     * What the create and edit pages' mutators save: the total is the lines' sum, which ExpenseLine writes as the lines save, so the browser's total is dropped.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function savedData(array $data): array
    {
        unset($data['total_amount']);

        return $data;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Expense Details')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('expense_number')->label('Expense number')->copyable(),
                TextEntry::make('employee.name')->label('Employee'),
                TextEntry::make('category')->label('Category')->badge(),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('total_amount')->label('Total amount')->money('USD'),
                TextEntry::make('currency')->label('Currency'),
                TextEntry::make('project.name')->label('Project')->placeholder('No project'),
                TextEntry::make('submitted_at')->label('Submitted at')->dateTime('M j, Y H:i:s')->placeholder('Not submitted'),
                TextEntry::make('approved_at')->label('Approved at')->dateTime('M j, Y H:i:s')->placeholder('Not approved'),
                TextEntry::make('description')->label('Description')->columnSpanFull(),
                TextEntry::make('notes')->label('Notes')->placeholder('No notes')->columnSpanFull(),
            ]),
            Section::make('Line Items')->columnSpanFull()->schema([
                RepeatableEntry::make('expenseLines')
                    ->label('Expense lines')
                    ->hiddenLabel()
                    ->table([
                        EntryTableColumn::make('Description'),
                        EntryTableColumn::make('Quantity')->width('100px'),
                        EntryTableColumn::make('Unit Price')->width('120px'),
                        EntryTableColumn::make('Amount')->width('120px'),
                        EntryTableColumn::make('Date')->width('150px'),
                    ])
                    ->schema([
                        TextEntry::make('description')->label('Description'),
                        TextEntry::make('quantity')->label('Quantity')->numeric(),
                        TextEntry::make('unit_price')->label('Unit Price')->money('USD'),
                        TextEntry::make('amount')->label('Amount')->money('USD'),
                        TextEntry::make('date')->label('Date')->date(),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // The demo's defaultSort('created_at', 'desc'): created_at draws no column, so the base query orders by it and a clicked header replaces it.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['employee', 'project'])->latest())
            ->columns([
                TextColumn::make('expense_number')->searchable()->sortable()->copyable()->weight('medium'),
                TextColumn::make('employee.name')->label('Employee')->searchable()->sortable(),
                TextColumn::make('category')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('total_amount')->money('USD')->alignEnd()->sortable()->summarize(Sum::make()->money('USD')),
                TextColumn::make('project.name')->label('Project')->sortable()->toggleable()->placeholder('No project'),
                TextColumn::make('submitted_at')->dateTime('M j, Y H:i:s')->sortable()->toggleable(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    ...static::statusActions(),
                    DeleteAction::make(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    /**
     * Approve, Reject, Submit, Reimburse and Flag, each drawn only on the statuses the demo draws it on, in the row menu (in this order) and the view page's header. Each closure runs on the page's call route, and each action is drawn only for a reader the resource's `update` allows.
     *
     * @return array<string, Action>
     */
    public static function statusActions(): array
    {
        $on = fn (ExpenseStatus $status): \Closure => fn (?Expense $record): bool => $record?->status === $status;
        $authorize = fn (?Expense $record): bool => $record === null || PolicyCheck::allows('update', $record);

        return [
            'approve' => Action::make('Approve')->key('approve')->icon('check')->color('success')
                ->visible($on(ExpenseStatus::Submitted))
                ->requiresConfirmation()
                ->authorize($authorize)
                ->action(function (Expense $record): void {
                    $record->update(['status' => ExpenseStatus::Approved, 'approved_at' => now()]);

                    Notification::make()->title('Expense approved')->success()->send();
                }),
            'reject' => Action::make('Reject')->key('reject')->icon('x')->color('danger')
                ->visible($on(ExpenseStatus::Submitted))
                ->modalWidth(Width::Medium)
                ->modalSubmitActionLabel('Reject')
                ->schema([Textarea::make('rejection_reason')->label('Reason for rejection')->required()->maxLength(65535)])
                ->authorize($authorize)
                ->action(function (Expense $record, array $data): void {
                    $record->update(['status' => ExpenseStatus::Rejected, 'notes' => $data['rejection_reason']]);

                    Notification::make()->title('Expense rejected')->danger()->send();
                }),
            'submit' => Action::make('Submit')->key('submit')->icon('send')->color('info')
                ->visible($on(ExpenseStatus::Draft))
                ->requiresConfirmation()
                ->authorize($authorize)
                ->before(function (Expense $record, Action $action): void {
                    if ($record->total_amount <= 0) {
                        Notification::make()->title('Cannot submit an expense with no amount')->danger()->send();

                        $action->halt();
                    }
                })
                ->action(function (Expense $record): void {
                    $record->update(['status' => ExpenseStatus::Submitted, 'submitted_at' => now()]);
                })
                ->after(function (Expense $record): void {
                    Notification::make()->title("Expense {$record->expense_number} submitted for approval")->success()->send();
                }),
            'reimburse' => Action::make('Reimburse')->key('reimburse')->icon('banknote')->color('success')
                ->visible($on(ExpenseStatus::Approved))
                ->requiresConfirmation()
                ->authorize($authorize)
                ->action(function (Expense $record): void {
                    $record->update(['status' => ExpenseStatus::Reimbursed]);

                    Notification::make()->title('Expense reimbursed')->success()->send();
                }),
            'flag' => Action::make('Flag')->key('flag')->icon('flag')->color('warning')
                ->modalWidth(Width::Medium)
                ->modalSubmitActionLabel('Flag')
                ->schema([Textarea::make('flag_reason')->label('Reason for flagging')->required()->maxLength(65535)])
                ->authorize($authorize)
                ->action(function (Expense $record, array $data): void {
                    $record->update(['status' => ExpenseStatus::Draft, 'notes' => $data['flag_reason']]);

                    Notification::make()->title('Expense flagged and returned to draft')->warning()->send();
                }),
        ];
    }
}
