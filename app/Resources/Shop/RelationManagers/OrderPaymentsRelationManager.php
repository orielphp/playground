<?php

namespace App\Resources\Shop\RelationManagers;

use App\Enums\CurrencyCode;
use App\Enums\PaymentMethod;
use App\Http\Requests\Shop\PaymentRequest;
use App\Models\Shop\Order;
use App\Models\Shop\Payment;
use App\Resources\Shop\OrderResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Override;

/** The demo's order payments manager (`Orders/RelationManagers/PaymentsRelationManager.php`). */
class OrderPaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?string $storeRequest = PaymentRequest::class;

    protected static ?string $updateRequest = PaymentRequest::class;

    public function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    /**
     * The demo's payment fields, shared with the customer's payments manager, whose reference sits beside the order on create and spans the row on edit.
     *
     * @return list<Field>
     */
    public static function fields(bool $besideOrder = false): array
    {
        return [
            TextInput::make('reference')
                ->label('Reference')
                ->columnSpan($besideOrder ? fn (?string $operation): array|int => $operation === 'edit' ? ['default' => 'full'] : 1 : ['default' => 'full'])
                ->required(),
            TextInput::make('amount')->label('Amount')->numeric()->rules(['min:0', 'regex:/^\d{1,6}(\.\d{0,2})?$/'])->required(),
            Select::make('currency')->label('Currency')->options(CurrencyCode::class)->searchable()->required(),
            ToggleButtons::make('provider')
                ->label('Provider')
                ->inline()
                ->grouped()
                ->options(['stripe' => 'Stripe', 'paypal' => 'PayPal'])
                ->required(),
            ToggleButtons::make('method')->label('Method')->inline()->options(PaymentMethod::class)->required(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns(static::columns())
            ->stackedOnMobile()
            ->paginationPageOptions([5, 10, 25, 50])
            // The demo's defaultSort('created_at', 'desc') names an undrawn column, so the base query carries it (Oriel's documented way).
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->latest());
    }

    /**
     * The Details and Context groups, shared with the customer's payments table, where the order number is the medium weight cell instead of the reference.
     *
     * @return list<ColumnGroup>
     */
    public static function columns(bool $referenceWeighted = true): array
    {
        return [
            ColumnGroup::make('Details', [
                TextColumn::make('reference')->searchable()->copyable()->weight($referenceWeighted ? 'medium' : null),
                TextColumn::make('amount')
                    ->sortable()
                    ->money(fn (Payment $record): string => $record->currency->value)
                    ->alignEnd(),
            ]),
            ColumnGroup::make('Context', [
                TextColumn::make('provider')->formatStateUsing(fn (string $state): string => Str::headline($state))->sortable(),
                TextColumn::make('method')->sortable(),
            ]),
        ];
    }

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof Order ? static::editableTable($parent) : static::getTable($parent);
    }

    public static function editableTable(Order $parent): Table
    {
        $owned = static::for($parent, OrderResource::class);

        return $owned->getTable()
            ->headerActions([$owned->createAction()])
            ->recordActions([$owned->editAction(), $owned->deleteAction()])
            ->toolbarActions([$owned->deleteBulkAction()]);
    }
}
