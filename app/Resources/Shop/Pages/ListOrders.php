<?php

namespace App\Resources\Shop\Pages;

use App\Enums\OrderStatus;
use App\Models\Shop\Order;
use App\Resources\Concerns\ReadsTheFilteredTable;
use App\Resources\Shop\OrderResource;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

/** The demo's ListOrders: a tab per status above the table, and its OrderStats widget over the table's set. */
class ListOrders extends ListRecords
{
    use ReadsTheFilteredTable;

    /**
     * Each badge counts the table's own query with that tab's scope, so the counts ignore the
     * reader's search and filters, as the demo's do.
     *
     * @return array<string|int, Tab>
     */
    public function getTabs(): array
    {
        $tabs = ['' => Tab::make('All')->badge(fn (Builder $query): int => $query->count())->lazyLoadedBadge()];

        foreach (OrderStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make()
                ->badge(fn (Builder $query): int => $query->count())
                ->badgeColor($status->getColor())
                ->lazyLoadedBadge()
                ->query(fn (Builder $query): Builder => $query->where('status', $status));
        }

        return $tabs;
    }

    /**
     * Counted over the table's tab, search and filters, each with a monthly sparkline over the last
     * year.
     *
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        /** @var Closure(): Builder<Order> $inView */
        $inView = $this->filteredTableQuery(OrderResource::class);
        $open = fn (): Builder => $inView()->whereIn('status', [OrderStatus::New, OrderStatus::Processing]);

        return [
            Stat::make('Orders', fn (): int => $inView()->count())
                ->chart(fn (): array => self::monthly($inView())->map->count()->values()->all()),
            Stat::make('Open orders', fn (): int => $open()->count())
                ->chart(fn (): array => self::monthly($open())->map->count()->values()->all()),
            Stat::make('Average order value', fn (): string => (string) Number::currency((float) $inView()->avg('total_price'), in: 'USD'))
                ->chart(fn (): array => self::monthly($inView())->map(fn (EloquentCollection $orders): float => round((float) $orders->avg('total_price'), 2))->values()->all()),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 3;
    }

    /**
     * The last year's orders by month, every month present, as the demo's Trend::perMonth() fills them.
     *
     * @param  Builder<Order>  $query
     * @return Collection<string, EloquentCollection<int, Order>>
     */
    private static function monthly(Builder $query): Collection
    {
        $start = now()->subYear()->startOfMonth();
        $orders = $query->reorder()->where('created_at', '>=', $start)->get(['created_at', 'total_price']);

        return collect(range(0, 12))->mapWithKeys(fn (int $month): array => [
            $key = $start->copy()->addMonths($month)->format('Y-m') => $orders->filter(fn (Order $order): bool => $order->created_at?->format('Y-m') === $key)->values(),
        ]);
    }
}
