<?php

namespace App\Resources\Shop\Pages;

use App\Models\Shop\Product;
use App\Resources\Shop\ProductResource;
use Illuminate\Support\Number;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stat;

/** The demo's ProductStats header widget, counted over the table's filtered set. */
class ListProducts extends ListRecords
{
    /**
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        $inView = ProductResource::getTable()->filteredQuery($this->request()) ?? Product::query();

        return [
            Stat::make('Total products', fn (): int => (clone $inView)->count()),
            Stat::make('Product inventory', fn (): int => (int) (clone $inView)->sum('qty')),
            Stat::make('Average price', fn (): string => (string) Number::currency((float) (clone $inView)->avg('price'), in: 'USD')),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 3;
    }
}
