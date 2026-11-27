<?php

namespace App\Resources\Shop\Pages;

use App\Models\Shop\Customer;
use App\Resources\Shop\CustomerResource;
use App\Resources\Shop\RelationManagers\CustomerAddressesRelationManager;
use App\Resources\Shop\RelationManagers\CustomerPaymentsRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

class EditCustomer extends EditRecord
{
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
                    Tab::make(CustomerPaymentsRelationManager::getTitle())->schema([Region::make(CustomerPaymentsRelationManager::getQueryStringIdentifier())]),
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
            CustomerPaymentsRelationManager::getQueryStringIdentifier() => fn (): array => [CustomerPaymentsRelationManager::getDeclaredTable($this->customer())],
        ];
    }

    private function customer(): Customer
    {
        /** @var Customer $customer */
        $customer = $this->getRecord();

        return $customer;
    }
}
