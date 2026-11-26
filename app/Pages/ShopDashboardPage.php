<?php

namespace App\Pages;

use App\Enums\OrderStatus;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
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
 * the seeded shop: a filter form, four KPI stats, six charts and the flagged orders table.
 */
class ShopDashboardPage extends Page
{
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
        $filters = $this->filters();

        return $this->withHeader([
            $this->filtersForm($filters),
            Grid::make(['md' => 2, 'xl' => 4])->schema($this->kpis($filters)),
            Grid::make(2)->schema([
                $this->ordersYearOverYear($filters),
                $this->customerGrowth($filters),
            ]),
            // shortcut: the demo spans the flagged orders across the dashboard's grid (columnSpan full), a Table drops columnSpan() inside a Grid, so the grid is split around it; a table that takes a column span unlocks one grid.
            $this->flaggedOrders(),
            Grid::make(2)->schema([
                $this->topProductsByRevenue($filters),
                $this->customerSegments($filters),
                $this->orderValueDistribution($filters),
                $this->productMarginAnalysis($filters),
            ]),
        ]);
    }

    /**
     * The filters the URL carries, each dropped when it does not hold: a date that is not a
     * Y-m-d day or lies ahead, an end before the start, an unknown status or category.
     *
     * @return array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}
     */
    public function filters(): array
    {
        $query = $this->request()->query();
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

    /**
     * shortcut: the demo's filtersForm() is live (each change re-renders every widget) under `filters[...]` in the URL, this is a GET form the reader applies whose fields ride the URL as plain keys; a dashboard filters form in core unlocks the live form.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     */
    private function filtersForm(array $filters): Form
    {
        return Form::make(route('shop.dashboard', absolute: false))
            ->method('get')
            ->id('shop-dashboard-filters')
            ->submitLabel('Apply filters')
            ->schema([
                Section::make()
                    ->columns(['md' => 2, 'xl' => 4])
                    ->schema([
                        DatePicker::make('startDate')
                            ->label('Start date')
                            ->maxDate($filters['endDate'] ?? now())
                            ->default(fn (): ?string => $filters['startDate']?->toDateString()),
                        DatePicker::make('endDate')
                            ->label('End date')
                            ->minDate($filters['startDate'] ?? now())
                            ->maxDate(now())
                            ->default(fn (): ?string => $filters['endDate']?->toDateString()),
                        Select::make('orderStatuses')
                            ->label('Order status')
                            ->options(OrderStatus::class)
                            ->multiple()
                            ->searchable()
                            ->default($filters['orderStatuses']),
                        Select::make('productCategory')
                            ->label('Product category')
                            ->options(fn (): array => ProductCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->default(fn (): ?int => $filters['productCategory']),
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

        // Seven months to this one, as the demo's sparklines; the customers' order counts come in one query.
        $months = collect(range(6, 0))->map(fn (int $ago): CarbonImmutable => CarbonImmutable::now()->subMonthsNoOverflow($ago)->startOfMonth());
        $monthOrders = Order::query()
            ->where('created_at', '>=', $months->first())
            ->when($filters['orderStatuses'] !== [], fn (Builder $query): Builder => $query->whereIn('status', $filters['orderStatuses']))
            ->withCount('orderItems')
            ->get()
            ->groupBy(fn (Order $order): string => (string) $order->created_at?->format('Y-m'));
        $monthCustomers = Customer::query()->where('created_at', '>=', $months->first())->withCount('orders')->get()
            ->groupBy(fn (Customer $customer): string => (string) $customer->created_at?->format('Y-m'));
        $series = fn (callable $value): array => array_values($months->map(fn (CarbonImmutable $month): float => $value(
            $monthOrders->get($month->format('Y-m'), collect()),
            $monthCustomers->get($month->format('Y-m'), collect()),
        ))->all());

        return [
            Stat::make('Repeat Customer Rate', $repeatRate.'%')
                ->description("{$repeat} of {$totalCustomers} customers")
                ->descriptionIcon('refresh-cw')
                ->chart($series(fn (Collection $orders, Collection $customers): float => self::percent($customers->where('orders_count', '>=', 2)->count(), $customers->count())))
                ->color('success'),
            Stat::make('Avg Items / Order', (string) ($totalOrders > 0 ? round($items / $totalOrders, 1) : 0))
                ->description("{$items} items, {$totalOrders} orders")
                ->descriptionIcon('shopping-cart')
                ->chart($series(fn (Collection $orders): float => $orders->isEmpty() ? 0 : round($orders->sum('order_items_count') / $orders->count(), 1)))
                ->color('info'),
            Stat::make('Cancellation Rate', $cancellationRate.'%')
                ->description("{$cancelled} cancelled orders")
                ->descriptionIcon('circle-x')
                ->chart($series(fn (Collection $orders): float => self::percent($orders->where('status', OrderStatus::Cancelled)->count(), $orders->count())))
                ->color($cancellationRate > 10 ? 'danger' : 'warning'),
            Stat::make('Revenue / Customer', (string) Number::currency($totalCustomers > 0 ? round($totalRevenue / $totalCustomers, 2) : 0, in: 'USD'))
                ->description(Number::currency($totalRevenue, in: 'USD', precision: 0).' total revenue')
                ->descriptionIcon('dollar-sign')
                ->chart($series(fn (Collection $orders, Collection $customers): float => $customers->isEmpty() ? 0 : round((float) $orders->sum('total_price') / $customers->count(), 2)))
                ->color('success'),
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
        $counts = Order::query()
            ->where('created_at', '>=', $months->first())
            ->when($filters['orderStatuses'] !== [], fn (Builder $query): Builder => $query->whereIn('status', $filters['orderStatuses']))
            ->pluck('created_at')
            ->countBy(fn (mixed $at): string => CarbonImmutable::parse($at)->format('Y-m'));
        $count = fn (CarbonImmutable $month): int => $counts->get($month->format('Y-m'), 0);

        return Chart::make('Orders Year-over-Year')
            ->chartType('line')
            ->labels($months->slice(12)->map(fn (CarbonImmutable $month): string => $month->format('M Y'))->values()->all())
            ->dataset('Last 12 Months', $months->slice(12)->map($count)->values()->all(), 'info', ['fill' => 'start', 'backgroundColor' => 'rgba(59, 130, 246, 0.1)'])
            ->dataset('Prior 12 Months', $months->take(12)->map($count)->values()->all(), 'gray', ['borderDash' => [5, 5], 'backgroundColor' => 'rgba(156, 163, 175, 0.05)']);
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

        $counts = Customer::query()->whereBetween('created_at', [$start, $end])->pluck('created_at')
            ->countBy(fn (mixed $at): string => CarbonImmutable::parse($at)->format('Y-m'));

        return Chart::make('Customer Growth')
            ->chartType('line')
            ->labels($months->map(fn (CarbonImmutable $month): string => $month->format('M Y'))->all())
            ->dataset('New Customers', $months->map(fn (CarbonImmutable $month): int => $counts->get($month->format('Y-m'), 0))->all(), 'success', ['fill' => 'start', 'backgroundColor' => 'rgba(34, 197, 94, 0.1)']);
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
        $products = DB::table('shop_order_items')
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
            ->get();

        return Chart::make('Top Products by Revenue')
            ->chartType('bar')
            // shortcut: with nothing sold in the range the chart draws its empty state, yet core refuses a bar chart with no labels() even when every series is empty, so it gets one placeholder label; an empty chart without labels unlocks dropping it.
            ->labels($products->isEmpty() ? ['Revenue'] : $products->map(fn (object $product): string => Str::limit((string) $product->name, 25, '...'))->all())
            ->dataset('Revenue', $products->map(fn (object $product): float => round((float) $product->revenue, 2))->all(), 'info')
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
        $counts = Customer::query()->withCount(['orders' => fn (Builder $query): Builder => $this->orders($filters, $query)])->pluck('orders_count');
        $segments = [
            'One-time (1)' => $counts->filter(fn (int $count): bool => $count === 1)->count(),
            'Occasional (2-3)' => $counts->filter(fn (int $count): bool => $count >= 2 && $count <= 3)->count(),
            'Regular (4-9)' => $counts->filter(fn (int $count): bool => $count >= 4 && $count <= 9)->count(),
            'VIP (10+)' => $counts->filter(fn (int $count): bool => $count >= 10)->count(),
        ];

        return Chart::make('Customer Segments')
            ->chartType('doughnut')
            ->labels(array_keys($segments))
            ->dataset('Customers', array_values($segments), options: ['backgroundColor' => ['#9ca3af', '#3b82f6', '#22c55e', '#f59e0b']]);
    }

    /**
     * The demo's OrderValueDistributionChart: orders by total, under the dates and statuses.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     */
    private function orderValueDistribution(array $filters): Chart
    {
        $counts = ['$0-50' => 0, '$50-100' => 0, '$100-250' => 0, '$250-500' => 0, '$500-1k' => 0, '$1k+' => 0];

        foreach ($this->orders($filters)->whereNotNull('total_price')->pluck('total_price') as $total) {
            $counts[match (true) {
                $total < 50 => '$0-50',
                $total < 100 => '$50-100',
                $total < 250 => '$100-250',
                $total < 500 => '$250-500',
                $total < 1000 => '$500-1k',
                default => '$1k+',
            }]++;
        }

        $colors = ['#22c55e', '#3b82f6', '#8b5cf6', '#f59e0b', '#ef4444', '#ec4899'];

        return Chart::make('Order Value Distribution')
            ->chartType('bar')
            ->labels(array_keys($counts))
            ->dataset('Orders', array_values($counts), options: ['backgroundColor' => $colors, 'borderColor' => $colors]);
    }

    /**
     * The demo's ProductMarginAnalysisChart: each product's margin against its stock, under the
     * category.
     *
     * @param  array{startDate: ?CarbonImmutable, endDate: ?CarbonImmutable, orderStatuses: list<string>, productCategory: ?int}  $filters
     */
    private function productMarginAnalysis(array $filters): Chart
    {
        $points = Product::query()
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

    private static function percent(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0;
    }
}
