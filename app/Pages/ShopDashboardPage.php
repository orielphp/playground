<?php

namespace App\Pages;

use App\Enums\OrderStatus;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use App\Support\Sql;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Pages\Dashboard\Concerns\HasFiltersForm;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\PaginationMode;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * The demo's Shop dashboard (`app/Filament/Pages/ShopDashboard.php` and its eight widgets), over
 * the seeded shop: a filter form, four KPI stats, six charts and the flagged orders table, each
 * widget loaded after the page as v5's lazy widgets are. Every figure is a closure, so the band's
 * placeholder on the first paint runs no query.
 */
class ShopDashboardPage extends Page
{
    use HasFiltersForm;
    use InteractsWithHeader;

    protected static ?string $title = 'Shop Dashboard';

    protected static ?string $navigationIcon = 'shopping-cart';

    protected static ?int $navigationSort = 1;

    /** The demo flags a New order from this many days and a Processing one from the second. */
    public const array FLAGGED_AFTER_DAYS = [3, 7];

    /** Every widget reads the shop's orders, customers and products, so the reader needs all three. */
    public static function canAccess(): bool
    {
        return PolicyCheck::allows('viewAny', Order::class)
            && PolicyCheck::allows('viewAny', Customer::class)
            && PolicyCheck::allows('viewAny', Product::class);
    }

    /** @return array<Component> */
    protected function content(): array
    {
        return $this->withHeader([$this->getFiltersForm()]);
    }

    /**
     * The demo's getWidgets(), below the filters form as v5's dashboard draws them.
     *
     * @return array<Component>
     */
    protected function getFooterWidgets(): array
    {
        $filters = $this->filters();

        return [
            Grid::make(['md' => 2, 'xl' => 4])->columnSpanFull()->schema($this->kpis($filters)),
            $this->ordersYearOverYear($filters),
            $this->customerGrowth($filters),
            $this->flaggedOrders()->columnSpanFull(),
            $this->topProductsByRevenue($filters),
            $this->customerSegments($filters),
            $this->orderValueDistribution($filters),
            $this->productMarginAnalysis($filters),
        ];
    }

    /**
     * v5's dashboard grid: two columns.
     *
     * @return int|array<string, int>
     */
    public function getFooterWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * The filters `filters[...]` in the URL or the session carry, each dropped when it does not hold: a date that is not a
     * Y-m-d day or lies ahead, an end before the start, an unknown status or category.
     *
     * @return array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}
     */
    public function filters(): array
    {
        $query = $this->filters ?? [];
        $valid = fn (string $key, array $rules): bool => Validator::make($query, [$key => $rules])->passes();
        $day = fn (string $key): ?CarbonImmutable => is_string($query[$key] ?? null) && $valid($key, ['date_format:Y-m-d', 'before_or_equal:today'])
            ? CarbonImmutable::parse($query[$key])
            : null;

        $start = $day('startDate');
        $end = $day('endDate');
        $statuses = array_values(array_filter((array) ($query['orderStatuses'] ?? []), fn (mixed $status): bool => is_string($status) && OrderStatus::tryFrom($status) !== null));
        $category = is_scalar($query['productCategory'] ?? null) && ProductCategory::query()->whereKey($query['productCategory'])->exists() ? (int) $query['productCategory'] : null;

        return [
            'startDate' => $start,
            'endDate' => $start !== null && $end?->lt($start) ? null : $end,
            'orderStatuses' => $statuses,
            'productCategory' => $category,
        ];
    }

    /** The demo's filtersForm(): live, so each change visits the page with the new filters. */
    public function filtersForm(Form $form): Form
    {
        $filters = $this->filters();

        return $form->schema([
            Section::make()
                ->columns(['md' => 2, 'xl' => 4])
                ->schema([
                    DatePicker::make('startDate')->label('Start date')->maxDate($filters['endDate'] ?? now()),
                    DatePicker::make('endDate')->label('End date')->minDate($filters['startDate'] ?? now())->maxDate(now()),
                    Select::make('orderStatuses')->label('Order status')->options(OrderStatus::class)->multiple()->searchable(),
                    Select::make('productCategory')
                        ->label('Product category')
                        ->options(fn (): array => ProductCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable(),
                ]),
        ]);
    }

    /**
     * The demo's ShopKpisStats: the dates and statuses narrow the orders, the dates alone the
     * customers; each sparkline covers the last seven months under the statuses.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     * @return list<Stat>
     */
    private function kpis(array $filters): array
    {
        $figures = self::once(fn (): array => $this->kpiFigures($filters));
        $series = fn (string $key): Closure => fn (): array => $figures()['series'][$key];

        return [
            Stat::make('Repeat Customer Rate', fn (): string => $figures()['repeatRate'].'%')
                ->description(fn (): string => "{$figures()['repeat']} of {$figures()['totalCustomers']} customers")
                ->descriptionIcon('refresh-cw')
                ->chart($series('repeatRate'))
                ->color('success'),
            Stat::make('Avg Items / Order', fn (): string => (string) $figures()['itemsPerOrder'])
                ->description(fn (): string => "{$figures()['items']} items, {$figures()['totalOrders']} orders")
                ->descriptionIcon('shopping-cart')
                ->chart($series('itemsPerOrder'))
                ->color('info'),
            Stat::make('Cancellation Rate', fn (): string => $figures()['cancellationRate'].'%')
                // A tile's action runs on the page's call route and has no record (Oriel's own surface, v5 has no Stat::action()).
                ->action(
                    Action::make('Count cancelled')->key('count-cancelled')->color('gray')
                        ->action(fn () => Notification::make()->title('Cancelled orders in the shop: '.Order::query()->where('status', OrderStatus::Cancelled)->count())->success()->send()),
                )
                ->description(fn (): string => "{$figures()['cancelled']} cancelled orders")
                ->descriptionIcon('circle-x')
                ->chart($series('cancellationRate'))
                ->color(fn (): string => $figures()['cancellationRate'] > 10 ? 'danger' : 'warning'),
            Stat::make('Revenue / Customer', fn (): string => (string) Number::currency($figures()['revenuePerCustomer'], in: 'USD'))
                ->description(fn (): string => Number::currency($figures()['totalRevenue'], in: 'USD', precision: 0).' total revenue')
                ->descriptionIcon('dollar-sign')
                ->chart($series('revenuePerCustomer'))
                ->color('success'),
        ];
    }

    /**
     * The KPI stats' figures and their seven month sparklines.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     * @return array{repeat: int, totalCustomers: int, repeatRate: float, items: int, totalOrders: int, itemsPerOrder: float|int, cancelled: int, cancellationRate: float, totalRevenue: float, revenuePerCustomer: float|int, series: array<string, list<float>>}
     */
    private function kpiFigures(array $filters): array
    {
        $end = $filters['endDate']?->endOfDay() ?? now();
        $orders = $this->orders($filters)->where('created_at', '<=', $end);
        $customers = Customer::query()
            ->when($filters['startDate'], fn (Builder $query, CarbonImmutable $start): Builder => $query->where('created_at', '>=', $start))
            ->where('created_at', '<=', $end);

        $totalOrders = (clone $orders)->count();
        $totalRevenue = (float) (clone $orders)->sum('total_price');
        $cancelled = (clone $orders)->where('status', OrderStatus::Cancelled)->count();
        $items = OrderItem::query()->whereIn('order_id', (clone $orders)->select('id'))->count();
        $totalCustomers = (clone $customers)->count();
        $repeat = (clone $customers)->has('orders', '>=', 2)->count();

        $repeatRate = self::percent($repeat, $totalCustomers);
        $cancellationRate = self::percent($cancelled, $totalOrders);

        // Seven months to this one, as the demo's sparklines, each month's figures summed in the database.
        $months = collect(range(6, 0))->map(fn (int $ago): CarbonImmutable => CarbonImmutable::now()->subMonthsNoOverflow($ago)->startOfMonth());
        $monthOrders = self::monthly(Order::query()
            ->where('created_at', '>=', $months->first())
            ->when($filters['orderStatuses'] !== [], fn (Builder $query): Builder => $query->whereIn('status', $filters['orderStatuses']))
            ->withCount('orderItems'))
            ->selectRaw('count(*) as orders, sum(case when status = ? then 1 else 0 end) as cancelled, sum(total_price) as revenue, sum(order_items_count) as items', [OrderStatus::Cancelled->value])
            ->get()->keyBy('month');
        $monthCustomers = self::monthly(Customer::query()->where('created_at', '>=', $months->first())->withCount('orders'))
            ->selectRaw('count(*) as customers, sum(case when orders_count >= 2 then 1 else 0 end) as repeaters')
            ->get()->keyBy('month');
        $series = fn (callable $value): array => array_values($months->map(fn (CarbonImmutable $month): float => $value(
            (array) ($monthOrders->get($month->format('Y-m')) ?? []) + ['orders' => 0, 'cancelled' => 0, 'revenue' => 0, 'items' => 0],
            (array) ($monthCustomers->get($month->format('Y-m')) ?? []) + ['customers' => 0, 'repeaters' => 0],
        ))->all());

        return [
            'repeat' => $repeat,
            'totalCustomers' => $totalCustomers,
            'repeatRate' => $repeatRate,
            'items' => $items,
            'totalOrders' => $totalOrders,
            'itemsPerOrder' => $totalOrders > 0 ? round($items / $totalOrders, 1) : 0,
            'cancelled' => $cancelled,
            'cancellationRate' => $cancellationRate,
            'totalRevenue' => $totalRevenue,
            'revenuePerCustomer' => $totalCustomers > 0 ? round($totalRevenue / $totalCustomers, 2) : 0,
            'series' => [
                'repeatRate' => $series(fn (array $orders, array $customers): float => self::percent((int) $customers['repeaters'], (int) $customers['customers'])),
                'itemsPerOrder' => $series(fn (array $orders): float => $orders['orders'] == 0 ? 0 : round($orders['items'] / $orders['orders'], 1)),
                'cancellationRate' => $series(fn (array $orders): float => self::percent((int) $orders['cancelled'], (int) $orders['orders'])),
                'revenuePerCustomer' => $series(fn (array $orders, array $customers): float => $customers['customers'] == 0 ? 0 : round((float) $orders['revenue'] / $customers['customers'], 2)),
            ],
        ];
    }

    /**
     * The demo's OrdersYearOverYearChart: the last twelve months against the twelve before, under
     * the statuses.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     */
    private function ordersYearOverYear(array $filters): Chart
    {
        $months = collect(range(23, 0))->map(fn (int $ago): CarbonImmutable => CarbonImmutable::now()->subMonthsNoOverflow($ago)->startOfMonth());
        $counts = self::once(fn (): array => self::monthly(Order::query()
            ->where('created_at', '>=', $months->first())
            ->when($filters['orderStatuses'] !== [], fn (Builder $query): Builder => $query->whereIn('status', $filters['orderStatuses'])))
            ->selectRaw('count(*) as total')->pluck('total', 'month')->all());
        $count = fn (CarbonImmutable $month): int => Arr::integer($counts(), $month->format('Y-m'), 0);

        return Chart::make('Orders Year-over-Year')
            ->chartType('line')
            ->labels($months->slice(12)->map(fn (CarbonImmutable $month): string => $month->format('M Y'))->values()->all())
            ->dataset('Last 12 Months', fn (): array => $months->slice(12)->map($count)->values()->all(), 'info', ['fill' => 'start', 'backgroundColor' => 'rgba(59, 130, 246, 0.1)'])
            ->dataset('Prior 12 Months', fn (): array => $months->take(12)->map($count)->values()->all(), 'gray', ['borderDash' => [5, 5], 'backgroundColor' => 'rgba(156, 163, 175, 0.05)']);
    }

    /**
     * The demo's CustomerGrowthChart: new customers a month, the last twelve months unless the
     * dates say otherwise.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     */
    private function customerGrowth(array $filters): Chart
    {
        $start = ($filters['startDate'] ?? CarbonImmutable::now()->subMonthsNoOverflow(11))->startOfMonth();
        $end = $filters['endDate']?->endOfMonth() ?? now();
        $months = collect();

        for ($month = $start; $month->lte($end); $month = $month->addMonthNoOverflow()) {
            $months->push($month);
        }

        $counts = self::once(fn (): array => self::monthly(Customer::query()->whereBetween('created_at', [$start, $end]))->selectRaw('count(*) as total')->pluck('total', 'month')->all());

        return Chart::make('Customer Growth')
            ->chartType('line')
            ->labels($months->map(fn (CarbonImmutable $month): string => $month->format('M Y'))->all())
            ->dataset('New Customers', fn (): array => $months->map(fn (CarbonImmutable $month): int => Arr::integer($counts(), $month->format('Y-m'), 0))->all(), 'success', ['fill' => 'start', 'backgroundColor' => 'rgba(34, 197, 94, 0.1)']);
    }

    /** The demo's FlaggedOrders: New three days or more, Processing seven days or more; no filter reads it. */
    private function flaggedOrders(): Table
    {
        [$new, $processing] = self::FLAGGED_AFTER_DAYS;

        return Table::make('flagged-orders')
            ->heading('Flagged Orders')
            ->queryStringIdentifier('flagged')
            ->query(Order::query()
                ->where(fn (Builder $query): Builder => $query
                    ->where(fn (Builder $query): Builder => $query->where('status', OrderStatus::New)->where('created_at', '<=', now()->subDays($new)))
                    ->orWhere(fn (Builder $query): Builder => $query->where('status', OrderStatus::Processing)->where('created_at', '<=', now()->subDays($processing))))
                ->with('customer'))
            ->columns([
                TextColumn::make('number')->searchable()->sortable()->copyable()->weight('medium'),
                TextColumn::make('customer.name')->searchable()->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('total_price')->money('USD')->alignEnd()->sortable(),
                // Older is more days, so the days ascend as the dates descend.
                TextColumn::make('days_old')
                    ->label('Days old')
                    ->alignEnd()
                    ->state(fn (Order $record): int => (int) $record->created_at?->diffInDays(now()))
                    ->sortable(sortUsing: fn (string $direction): SortExpression => SortExpression::column('created_at')->{$direction === 'asc' ? 'descending' : 'ascending'}())
                    ->weight('bold'),
                TextColumn::make('issue')
                    ->label('Issue')
                    ->state(fn (Order $record): string => $record->status === OrderStatus::New ? 'Awaiting processing' : 'Stuck in processing')
                    ->badge()
                    ->color(fn (Order $record): string => $record->status === OrderStatus::New ? 'warning' : 'danger'),
            ])
            // The demo's defaultSort('created_at') names a column the table does not draw; Days old descending is the same order.
            ->defaultSort('days_old', 'desc')
            ->paginationMode(PaginationMode::Simple)
            ->paginationPageOptions([5, 10, 25, 50])
            ->defaultPaginationPageOption(5)
            ->stackedOnMobile();
    }

    /**
     * The demo's TopProductsByRevenueChart: the ten products that took most, under every filter.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     */
    private function topProductsByRevenue(array $filters): Chart
    {
        $products = self::once(fn (): Collection => DB::table('shop_order_items')
            ->join('shop_products', 'shop_order_items.product_id', '=', 'shop_products.id')
            ->join('shop_orders', 'shop_order_items.order_id', '=', 'shop_orders.id')
            ->whereNull('shop_orders.deleted_at')
            ->when($filters['startDate'], fn (QueryBuilder $query, CarbonImmutable $start): QueryBuilder => $query->where('shop_orders.created_at', '>=', $start))
            ->when($filters['endDate'], fn (QueryBuilder $query, CarbonImmutable $end): QueryBuilder => $query->where('shop_orders.created_at', '<=', $end->endOfDay()))
            ->when($filters['orderStatuses'] !== [], fn (QueryBuilder $query): QueryBuilder => $query->whereIn('shop_orders.status', $filters['orderStatuses']))
            ->when($filters['productCategory'], fn (QueryBuilder $query, int $category): QueryBuilder => $query->whereExists(fn (QueryBuilder $linked): QueryBuilder => $linked
                ->select(DB::raw(1))
                ->from('shop_product_category_product')
                ->whereColumn('shop_product_category_product.product_id', 'shop_products.id')
                ->where('shop_product_category_product.product_category_id', $category)))
            ->select('shop_products.name', DB::raw('SUM(shop_order_items.qty * shop_order_items.unit_price) as revenue'))
            ->groupBy('shop_products.id', 'shop_products.name')
            ->orderByDesc('revenue')
            ->orderBy('shop_products.name')
            ->limit(10)
            ->get());

        return Chart::make('Top Products by Revenue')
            ->chartType('bar')
            ->labels(fn (): array => $products()->map(fn (object $product): string => Str::limit((string) $product->name, 25, '...'))->all())
            ->dataset('Revenue', fn (): array => $products()->map(fn (object $product): float => round((float) $product->revenue, 2))->all(), 'info')
            ->options(['indexAxis' => 'y']);
    }

    /**
     * The demo's CustomerSegmentsChart: customers by how many orders they placed under the dates
     * and statuses, those with none left out.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     */
    private function customerSegments(array $filters): Chart
    {
        // Customers a number of orders, counted in the database: a row per distinct number.
        $customers = self::once(fn (): array => DB::query()
            ->fromSub(Customer::query()->withCount(['orders' => fn (Builder $query): Builder => $this->orders($filters, $query)])->toBase(), 'customers')
            ->groupBy('orders_count')
            ->pluck(DB::raw('count(*)'), 'orders_count')
            ->map(fn (mixed $count): int => is_numeric($count) ? (int) $count : 0)
            ->all());
        $within = fn (int $low, int $high): int => array_sum(array_filter($customers(), fn (int $orders): bool => $orders >= $low && $orders <= $high, ARRAY_FILTER_USE_KEY));
        $segments = ['One-time (1)' => [1, 1], 'Occasional (2-3)' => [2, 3], 'Regular (4-9)' => [4, 9], 'VIP (10+)' => [10, PHP_INT_MAX]];

        return Chart::make('Customer Segments')
            ->chartType('doughnut')
            ->labels(array_keys($segments))
            ->dataset('Customers', fn (): array => array_values(array_map(fn (array $range): int => $within(...$range), $segments)), options: ['backgroundColor' => ['#9ca3af', '#3b82f6', '#22c55e', '#f59e0b']]);
    }

    /**
     * The demo's OrderValueDistributionChart: orders by total, under the dates and statuses.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     */
    private function orderValueDistribution(array $filters): Chart
    {
        $buckets = ['$0-50' => 0, '$50-100' => 0, '$100-250' => 0, '$250-500' => 0, '$500-1k' => 0, '$1k+' => 0];
        $counts = function () use ($buckets, $filters): array {
            foreach ($this->orders($filters)->whereNotNull('total_price')->pluck('total_price') as $total) {
                $buckets[match (true) {
                    $total < 50 => '$0-50',
                    $total < 100 => '$50-100',
                    $total < 250 => '$100-250',
                    $total < 500 => '$250-500',
                    $total < 1000 => '$500-1k',
                    default => '$1k+',
                }]++;
            }

            return array_values($buckets);
        };

        $colors = ['#22c55e', '#3b82f6', '#8b5cf6', '#f59e0b', '#ef4444', '#ec4899'];

        return Chart::make('Order Value Distribution')
            ->chartType('bar')
            ->labels(array_keys($buckets))
            ->dataset('Orders', $counts, options: ['backgroundColor' => $colors, 'borderColor' => $colors]);
    }

    /**
     * The demo's ProductMarginAnalysisChart: each product's margin against its stock, under the
     * category.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     */
    private function productMarginAnalysis(array $filters): Chart
    {
        $points = fn (): array => Product::query()
            ->where('price', '>', 0)
            ->where('cost', '>', 0)
            ->when($filters['productCategory'], fn (Builder $query, int $category): Builder => $query->whereHas('productCategories', fn (Builder $linked): Builder => $linked->whereKey($category)))
            ->orderBy('id')
            ->get(['id', 'price', 'cost', 'qty'])
            ->map(fn (Product $product): array => [
                'x' => round(((float) $product->price - (float) $product->cost) / (float) $product->price * 100, 1),
                'y' => (int) $product->qty,
            ])
            ->all();

        return Chart::make('Product Margin Analysis')
            ->chartType('scatter')
            ->dataset('Products', $points, 'info');
    }

    /**
     * Orders under the start date and the statuses; the end date too when given, as the charts
     * read it (the stats default it to now).
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     * @param  Builder<Order>|null  $query
     * @return Builder<Order>
     */
    private function orders(array $filters, ?Builder $query = null): Builder
    {
        return ($query ?? Order::query())
            ->when($filters['startDate'], fn (Builder $query, CarbonImmutable $start): Builder => $query->where('created_at', '>=', $start))
            ->when($filters['endDate'], fn (Builder $query, CarbonImmutable $end): Builder => $query->where('created_at', '<=', $end->endOfDay()))
            ->when($filters['orderStatuses'] !== [], fn (Builder $query): Builder => $query->whereIn('status', $filters['orderStatuses']));
    }

    /**
     * A query's rows grouped by the month they were created in, the month selected as `month`.
     *
     * @param  Builder<covariant Model>  $query
     */
    private static function monthly(Builder $query): QueryBuilder
    {
        $rows = $query->toBase()->newQuery()->fromSub($query->toBase(), 'rows');
        $month = Sql::yearMonth($rows, 'created_at');

        return $rows->selectRaw("{$month} as month")->groupByRaw($month);
    }

    /**
     * A read that runs once, on its first call: the widget's figures share it, and building the
     * widget for its placeholder runs none.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return Closure(): T
     */
    private static function once(Closure $read): Closure
    {
        $memo = [];

        return function () use ($read, &$memo): mixed {
            return ($memo['value'] ??= [$read()])[0];
        };
    }

    private static function percent(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0;
    }
}
