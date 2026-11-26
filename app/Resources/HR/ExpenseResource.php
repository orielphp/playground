<?php

namespace App\Resources\HR;

use App\Enums\HR\ExpenseCategory;
use App\Enums\HR\ExpenseStatus;
use App\Http\Requests\HR\ExpenseRequest;
use App\Models\HR\Expense;
use App\Resources\HR\Pages\EditExpense;
use App\Resources\HR\Pages\ListExpenses;
use App\Resources\HR\Pages\ViewExpense;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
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
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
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
        return [...parent::getPages(), 'index' => ListExpenses::class, 'view' => ViewExpense::class, 'edit' => EditExpense::class];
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
                        // shortcut: the demo draws a TextEntry with a fixed state() on the record-less create form, an Oriel entry refuses to draw without a record, so two texts stand in for its label and value; an entry whose state() needs no record unlocks it.
                        Stack::make()->columnSpanFull()->schema([
                            Text::make('Policy notice')->weight('medium'),
                            Text::make('Expenses over $500 require manager approval. Expenses over $5,000 require VP approval.'),
                        ]),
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

    /**
     * Each row's amount and the expense's total follow a quantity or unit price as it changes. The server derives both again on save (ExpenseLine), whatever the browser sent.
     *
     * shortcut: the demo's repeater recomputes the total when a row is added or deleted too, Oriel runs no repeater afterStateUpdated() on an add or delete, so the total catches up at the next edit and on save; a repeater state hook on add and delete unlocks it.
     */
    public static function linesRepeater(): Repeater
    {
        $recompute = function (Get $get, Set $set): void {
            $set('amount', number_format((int) ($get('quantity') ?? 1) * (float) ($get('unit_price') ?? 0), 2, '.', ''));
            $set('../../total_amount', number_format(collect((array) $get('../../expenseLines'))
                ->sum(fn (mixed $line): float => is_array($line) ? (int) ($line['quantity'] ?? 1) * (float) ($line['unit_price'] ?? 0) : 0.0), 2, '.', ''));
        };

        return Repeater::make('expenseLines')
            ->label('Expense lines')
            ->relationship('expenseLines')
            ->addActionLabel('Add to expense lines')
            ->defaultItems(1)
            ->table([
                TableColumn::make('Description'),
                TableColumn::make('Quantity')->width('100px'),
                TableColumn::make('Unit Price')->width('120px'),
                TableColumn::make('Amount')->width('120px'),
                TableColumn::make('Date')->width('150px'),
            ])
            ->schema([
                TextInput::make('description')->label('Description')->required()->maxLength(255),
                // shortcut: the demo's minValue() and maxValue() also set the inputs' bounds, Oriel's TextInput has no minValue() or maxValue(), a numeric bounds member unlocks it.
                TextInput::make('quantity')->label('Quantity')->integer()->rules(['min:1', 'max:2147483647'])->default(1)->required()->live(onBlur: true)->afterStateUpdated($recompute),
                TextInput::make('unit_price')->label('Unit Price')->numeric()->prefix('$')->rules(['min:0', 'max:99999999.99'])->required()->live(onBlur: true)->afterStateUpdated($recompute),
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

    /**
     * The demo's mutateFormDataBefore*(): a new expense starts as a draft, and the total is the lines' sum, which ExpenseLine writes as the lines save, so the browser's total is dropped.
     */
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return [...static::mutateFormDataBeforeSave($data), 'status' => ExpenseStatus::Draft];
    }

    public static function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['total_amount']);

        if (is_string($data['receipt_path'] ?? null) && $data['receipt_path'] !== '') {
            $data['receipt_path'] = Upload::claim($data['receipt_path'], 'receipt_path', 'public', 'expense-receipts');
        }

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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['employee', 'project']))
            ->columns([
                TextColumn::make('expense_number')->searchable()->sortable()->copyable()->weight('medium'),
                TextColumn::make('employee.name')->label('Employee')->searchable()->sortable(),
                TextColumn::make('category')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('total_amount')->money('USD')->alignEnd()->sortable()->summarize(Sum::make()->money('USD')),
                // shortcut: the demo's placeholder('No project') draws in the muted placeholder colour, Oriel's TextColumn has no placeholder(), so default() draws it as the cell's text; a column placeholder unlocks it.
                // The demo's seven columns overflow Oriel's content width at 1280, so Project (toggleable) shows from 2xl.
                TextColumn::make('project.name')->label('Project')->sortable()->toggleable()->visibleFrom('2xl')->default('No project'),
                TextColumn::make('submitted_at')->dateTime('M j, Y H:i:s')->sortable()->toggleable(),
            ])
            // shortcut: the demo sorts by created_at, which it draws no column for, Oriel refuses a default sort on an undeclared column, so the list sorts by Submitted at as the live demo was seen to; a default sort on an undeclared column unlocks it.
            ->defaultSort('submitted_at', 'desc')
            ->paginationPageOptions([5, 10, 25, 50])
            ->emptyStateHeading('No expenses')
            ->recordActions([
                ActionGroup::make([
                    Action::make('View')->key('view')->icon('eye')->color('gray')->url(static::rowRouteUrl('view')),
                    Action::make('Edit')->key('edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
                    ...static::statusActions('/hr/expenses/{key}'),
                    static::deleteAction(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action('/hr/expenses/bulk-delete'),
            ]);
    }

    /**
     * Approve, Reject, Submit, Reimburse and Flag, each drawn only on the statuses the demo draws it on, in the row menu (in this order) and the view page's header.
     *
     * @return array<string, Action>
     */
    public static function statusActions(string $recordUrl): array
    {
        $on = fn (ExpenseStatus $status): \Closure => fn (?Expense $record): bool => $record?->status === $status;

        return [
            'approve' => Action::make('Approve')->key('approve')->icon('check')->color('success')
                ->action("{$recordUrl}/approve")
                ->visible($on(ExpenseStatus::Submitted))
                ->requiresConfirmation()
                ->modalHeading('Approve')
                ->modalDescription('Are you sure you would like to do this?'),
            'reject' => Action::make('Reject')->key('reject')->icon('x')->color('danger')
                ->action("{$recordUrl}/reject")
                ->visible($on(ExpenseStatus::Submitted))
                ->modalWidth(Width::Medium)
                ->modalSubmitActionLabel('Reject')
                ->schema([Textarea::make('rejection_reason')->label('Reason for rejection')->required()->maxLength(65535)]),
            'submit' => Action::make('Submit')->key('submit')->icon('send')->color('info')
                ->action("{$recordUrl}/submit")
                ->visible($on(ExpenseStatus::Draft))
                ->requiresConfirmation()
                ->modalHeading('Submit')
                ->modalDescription('Are you sure you would like to do this?'),
            'reimburse' => Action::make('Reimburse')->key('reimburse')->icon('banknote')->color('success')
                ->action("{$recordUrl}/reimburse")
                ->visible($on(ExpenseStatus::Approved))
                ->requiresConfirmation()
                ->modalHeading('Reimburse')
                ->modalDescription('Are you sure you would like to do this?'),
            'flag' => Action::make('Flag')->key('flag')->icon('flag')->color('warning')
                ->action("{$recordUrl}/flag")
                ->modalWidth(Width::Medium)
                ->modalSubmitActionLabel('Flag')
                ->schema([Textarea::make('flag_reason')->label('Reason for flagging')->required()->maxLength(65535)]),
        ];
    }
}
