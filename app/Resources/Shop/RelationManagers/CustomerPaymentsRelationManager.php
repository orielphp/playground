<?php

namespace App\Resources\Shop\RelationManagers;

use App\Http\Requests\Shop\CustomerPaymentRequest;
use App\Http\Requests\Shop\PaymentRequest;
use App\Models\Shop\Customer;
use App\Models\Shop\Payment;
use App\Resources\Shop\CustomerResource;
use App\Resources\Shop\OrderResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Override;

/** The demo's customer payments manager (`Customers/RelationManagers/PaymentsRelationManager.php`), over the customer's payments through their orders. */
class CustomerPaymentsRelationManager extends OrderPaymentsRelationManager
{
    protected static ?string $storeRequest = CustomerPaymentRequest::class;

    protected static ?string $updateRequest = PaymentRequest::class;

    #[Override]
    public function form(Form $form): Form
    {
        return $form->schema([
            Select::make('order_id')
                ->label('Order')
                ->relationship('order', 'number', fn (Builder $query): Builder => $query->whereBelongsTo($this->getOwnerRecord()))
                ->searchable()
                ->hiddenOn('edit')
                ->required(),
            ...static::fields(besideOrder: true),
        ]);
    }

    #[Override]
    public function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('order.number')
                ->label('Order')
                ->url(fn (Payment $record): string => OrderResource::getUrl('edit', ['record' => $record->order_id]))
                ->searchable()
                ->sortable()
                ->weight('medium'),
            ...static::columns(referenceWeighted: false),
        ])
            ->emptyStateHeading('No payments')
            ->emptyStateDescription('Create a payment to get started.');
    }

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof Customer ? static::customerTable($parent) : static::getTable($parent);
    }

    public static function customerTable(Customer $parent): Table
    {
        $owned = static::for($parent, CustomerResource::class);

        return $owned->getTable()
            ->headerActions([$owned->createAction()])
            ->recordActions([$owned->editAction(), $owned->deleteAction()])
            ->toolbarActions([$owned->deleteBulkAction()]);
    }
}
