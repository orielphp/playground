<?php

namespace App\Resources\Shop\Pages;

use App\Models\Shop\Customer;
use App\Models\Shop\Payment;
use App\Resources\Shop\CustomerResource;
use App\Resources\Shop\OrderResource;
use App\Resources\Shop\RelationManagers\CustomerAddressesRelationManager;
use App\Resources\Shop\RelationManagers\OrderPaymentsRelationManager;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

class EditCustomer extends EditRecord
{
    public const string PAYMENTS = 'payments';

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $record = ['record' => $this->customer()];

        return [
            CustomerResource::sendEmailAction()->action("/shop/customers/{$this->customer()->getKey()}/email"),
            DeleteAction::make()->action(CustomerResource::routeUrl('destroy', $record)),
            RestoreAction::make()->action(CustomerResource::routeUrl('restore', $record)),
            ForceDeleteAction::make()->action(CustomerResource::routeUrl('forceDelete', $record)),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            ...parent::content(),
            // Two managers draw as tabs, as v5 draws them, with the open one in `relation`.
            Tabs::make('Relations')
                ->persistTabInQueryString('relation')
                ->tabs([
                    Tab::make(CustomerAddressesRelationManager::getTitle())->schema([Region::make(CustomerAddressesRelationManager::getQueryStringIdentifier())]),
                    Tab::make('Payments')->schema([Region::make(self::PAYMENTS)]),
                ]),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            CustomerAddressesRelationManager::getQueryStringIdentifier() => fn (): array => [CustomerAddressesRelationManager::getDeclaredTable($this->customer())],
            self::PAYMENTS => fn (): array => [self::paymentsTable($this->customer())],
        ];
    }

    /**
     * The customer's payments, through their orders.
     *
     * shortcut: the demo manages these through a relation manager over the customer's HasManyThrough (create with an order picker, edit, delete, bulk delete), Oriel's managers refuse HasManyThrough, so this is a read only table and payments are written on the order's page; a HasManyThrough relation manager unlocks it.
     */
    public static function paymentsTable(Customer $customer): Table
    {
        return Table::make('customer-payments')
            ->queryStringIdentifier(self::PAYMENTS)
            ->heading('Payments')
            ->query(Payment::query()->whereHas('order', fn (Builder $query): Builder => $query->whereBelongsTo($customer))->with('order'))
            ->columns([
                TextColumn::make('order.number')
                    ->url(fn (Payment $record): string => OrderResource::getUrl('edit', ['record' => $record->order_id]))
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                ...OrderPaymentsRelationManager::columns(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->latest())
            ->stackedOnMobile()
            ->emptyStateHeading('No payments')
            ->emptyStateDescription('Create a payment to get started.');
    }

    private function customer(): Customer
    {
        /** @var Customer $customer */
        $customer = $this->getRecord();

        return $customer;
    }
}
