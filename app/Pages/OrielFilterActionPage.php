<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Pages\Dashboard\Concerns\HasFiltersAction;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\FilterAction;
use Oriel\Oriel\Schema\Components\Stat;

/**
 * v5's dashboard FilterAction: the page's filters set from a header modal rather than a live form.
 * Apply visits the page with `filters[...]` in the URL, and the stat below reads `$this->filters`.
 */
class OrielFilterActionPage extends Page
{
    use HasFiltersAction;
    use InteractsWithHeader;

    protected static ?string $title = 'Oriel Filter Action';

    protected static ?string $navigationLabel = 'Filter action';

    protected static ?string $navigationIcon = 'funnel';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 101;

    /** @return array<Component> */
    protected function getHeaderActions(): array
    {
        return [
            FilterAction::make()->schema([
                Select::make('status')->options(['new' => 'New', 'paid' => 'Paid', 'shipped' => 'Shipped']),
            ]),
        ];
    }

    /** @return array<Component> */
    protected function content(): array
    {
        return $this->withHeader([
            Stat::make('Status filter', is_string($status = $this->filters['status'] ?? null) ? $status : 'Any')->description('Set it from the Filters button above.'),
        ]);
    }
}
