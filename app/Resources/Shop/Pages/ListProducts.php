<?php

namespace App\Resources\Shop\Pages;

use App\Models\Shop\Product;
use App\Resources\Concerns\ReadsTheFilteredTable;
use App\Resources\Shop\ProductResource;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stat;

/** The demo's ProductStats header widget, counted over the table's filtered set. */
class ListProducts extends ListRecords
{
    use ReadsTheFilteredTable;

    /**
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        /** @var Closure(): Builder<Product> $inView */
        $inView = $this->filteredTableQuery(ProductResource::class);

        return [
            Stat::make('Total products', fn (): int => $inView()->count()),
            Stat::make('Product inventory', fn (): int => (int) $inView()->sum('qty')),
            Stat::make('Average price', fn (): string => (string) Number::currency((float) $inView()->avg('price'), in: 'USD')),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 3;
    }
}
