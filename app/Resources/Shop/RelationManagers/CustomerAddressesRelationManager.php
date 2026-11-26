<?php

namespace App\Resources\Shop\RelationManagers;

use App\Models\Shop\Customer;
use App\Resources\Shop\CustomerResource;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Components\Table;
use Override;

/** The demo's customer addresses manager: the brand's form and table over the same morph to many. */
class CustomerAddressesRelationManager extends BrandAddressesRelationManager
{
    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof Customer ? static::customerTable($parent) : static::getTable($parent);
    }

    public static function customerTable(Customer $parent): Table
    {
        $owned = static::for($parent, CustomerResource::class);

        return $owned->getTable()
            ->headerActions([$owned->attachAction(), $owned->createAction()])
            ->recordActions([$owned->editAction(), $owned->detachAction(), $owned->deleteAction()])
            ->toolbarActions([$owned->detachBulkAction(), $owned->deleteBulkAction()]);
    }
}
