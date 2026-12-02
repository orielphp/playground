<?php

namespace App\Pages;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Carbon;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Support\DeferredRegion;

/**
 * The dashboard, and the demo is the composition: no Dashboard class, no widget container, no page
 * type, just a Page holding a Grid of stat tiles, a chart beside them, and a region for the half
 * that refreshes on a timer.
 *
 * The polling half lives in the region because that is the only unit a reload can address, and the
 * core refuses a polling widget anywhere else. The interval is long enough to read and short
 * enough to see move.
 */
class OrielDashboardPage extends Page
{
    protected static ?string $title = 'Team Dashboard';

    protected static ?string $navigationIcon = 'layout-dashboard';

    protected static ?int $navigationSort = 400;

    protected static ?string $navigationGroup = 'Components';

    /**
     * The name is the region's and the poll's alike; nothing else on this page
     * reloads independently.
     */
    private const string LIVE_REGION = 'live';

    /**
     * The second deferred region, below the fold, for the visible trigger: placed after two charts
     * so it starts off screen at 1280 and its observer has something to observe.
     */
    private const string BREAKDOWN_REGION = 'breakdown';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            // A plain page composes its header; this is the row the resource pages build.
            Flex::make([
                Stack::make()->gap(2)->schema([
                    Heading::make('Team Dashboard')->level(1),
                    Text::make('Everything your team is working on.')->color('gray')->size('lg'),
                ]),
                Flex::make([
                    Action::make('View projects')->url(route('projects.index')),
                ])->grow(false),
            ])->from('sm'),

            // A stats overview with no container node: v5's StatsOverviewWidget is a Section with
            // a computed column count and contained(false), so a Grid of tiles is the same picture
            // with one fewer concept.
            Grid::make(3)->schema([
                Stat::make('Projects', Project::query()->count())
                    ->description('Every project in the workspace')
                    ->descriptionIcon('waypoints')
                    ->url(route('projects.index')),

                Stat::make('Tasks done', Task::query()->where('done', true)->count())
                    ->description(sprintf('%d still open', Task::query()->where('done', false)->count()))
                    ->descriptionIcon('trending-up')
                    ->descriptionColor('success')
                    ->color('success')
                    ->chart($this->tasksCompletedPerDay()),

                Stat::make('Budget committed', '$'.number_format((float) Project::query()->sum('budget')))
                    ->description('Across active projects')
                    ->icon('circle-alert')
                    ->iconColor('warning'),
            ]),

            // Two charts, because the data table's posture is an author choice. This one takes the
            // default: the table is in the document for assistive technology with no visible
            // disclosure, which suits a glanceable summary.
            Chart::make('Projects created')
                ->chartType('bar')
                ->description('The last six months, by month created.')
                ->labels($this->monthLabels())
                ->dataset('Created', $this->projectsCreatedPerMonth())
                ->maxHeight('14rem'),

            // And this one opts in. A seven-day completion trend is a chart
            // people read numbers off rather than glance at, so the visible
            // drill-down earns the row it costs.
            Chart::make('Tasks completed')
                ->chartType('line')
                ->description('The last seven days.')
                ->labels($this->dayLabels())
                ->dataset('Completed', $this->tasksCompletedPerDay())
                ->maxHeight('14rem')
                ->dataTable()
                // The collapse pair. The heading names the control, which a chart satisfies by
                // construction, since its heading is also the canvas's only accessible name.
                ->collapsible(),

            // The empty state, on a chart declared with no points rather than one that happens to
            // have none today; a demo that shows it only on an empty database shows it to nobody.
            Chart::make('Invoices raised')
                ->chartType('bar')
                ->description('Nothing to plot yet, which is the state this demonstrates.')
                ->labels($this->monthLabels())
                ->dataset('Raised', [])
                ->maxHeight('14rem')
                ->emptyStateHeading('No invoices yet')
                ->emptyStateDescription('Invoices you raise will chart here, by the month they were raised.')
                ->emptyStateIcon('inbox'),

            // The label stays in content() and only the data is deferred: with the heading inside
            // the region, a reader waiting on it would see anonymous grey bars with nothing saying
            // what is coming. v5 renders its placeholder inside a section that is already there.
            //
            // The skeleton hints differ on purpose: the live half is a fixed box of two tiles, and
            // the breakdown below is a list whose length is the shape that matters.
            Text::make('This half refreshes on its own, without a navigation.')->color('gray'),

            Region::make(self::LIVE_REGION)->skeleton(height: '7rem', lines: 2),

            Heading::make('Budget by status')->level(2),

            Region::make(self::BREAKDOWN_REGION)->skeleton(lines: 4),
        ];
    }

    /**
     * @return array<string, (callable(): array<Component>)|DeferredRegion>
     */
    protected function regions(): array
    {
        return [
            // The region's content, arriving on its own request instead of blocking first paint.
            // The poll composes on top: the defer resolves, and only then does the timer the
            // region's widgets declare begin.
            self::LIVE_REGION => DeferredRegion::make(fn (): array => [
                Grid::make(2)->schema([
                    // The stat that moves. Its value is read fresh on every
                    // region reload, which is the only reason a poll is worth
                    // anything here.
                    Stat::make('Open tasks', Task::query()->where('done', false)->count())
                        ->description('Recounted every five seconds')
                        ->pollingInterval('5s')
                        ->key('open-tasks'),

                    Stat::make('Featured projects', Project::query()->where('is_featured', true)->count())
                        ->description('Same region, slower cadence')
                        ->pollingInterval('15s')
                        ->key('featured-projects'),
                ]),
            ]),

            // The visible trigger, v5's default: nothing is requested until the region scrolls
            // into view. No poll, because a region nobody has looked at has nothing to keep fresh.
            self::BREAKDOWN_REGION => DeferredRegion::make(fn (): array => [
                Grid::make(2)->schema(
                    array_map(
                        fn (array $row): Stat => Stat::make(
                            ucfirst((string) $row['status']),
                            '$'.number_format((float) $row['total']),
                        )->description(sprintf('%d project%s', $row['projects'], $row['projects'] === 1 ? '' : 's')),
                        $this->budgetByStatus(),
                    ),
                ),
            ])->whenVisible(),
        ];
    }

    /**
     * An aggregate, read through the BASE builder rather than through Eloquent.
     *
     * `selectRaw` produces columns no model declares, so hydrating them onto
     * `Project` would mean reading `$row->total` off a property that does not
     * exist. `toBase()` says what this actually is (a grouped aggregate, not a
     * collection of projects) and hands back plain rows, which are then narrowed
     * by hand rather than by an annotation.
     *
     * @return list<array{status: string, total: float, projects: int}>
     */
    private function budgetByStatus(): array
    {
        $rows = Project::query()
            ->toBase()
            ->selectRaw('status, sum(budget) as total, count(*) as projects')
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            $values = (array) $row;

            $totals[] = [
                'status' => (string) ($values['status'] ?? ''),
                'total' => (float) ($values['total'] ?? 0),
                'projects' => (int) ($values['projects'] ?? 0),
            ];
        }

        return $totals;
    }

    /**
     * Seven days of completions, oldest first. A sparkline needs a shape rather
     * than a scale, which is why v5 marks its canvas decorative and so does
     * this one.
     *
     * @return list<int>
     */
    private function tasksCompletedPerDay(): array
    {
        $days = [];

        for ($offset = 6; $offset >= 0; $offset--) {
            $day = Carbon::today()->subDays($offset);

            $days[] = Task::query()
                ->where('done', true)
                ->whereBetween('updated_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
                ->count();
        }

        return $days;
    }

    /**
     * The seven days `tasksCompletedPerDay()` counts, in the same order and
     * formatted on the SERVER, which is why the renderer needs no time scale.
     *
     * @return list<string>
     */
    private function dayLabels(): array
    {
        $labels = [];

        for ($offset = 6; $offset >= 0; $offset--) {
            $labels[] = Carbon::today()->subDays($offset)->format('D');
        }

        return $labels;
    }

    /**
     * @return list<string>
     */
    private function monthLabels(): array
    {
        $labels = [];

        foreach ($this->months() as $month) {
            $labels[] = $month->format('M');
        }

        return $labels;
    }

    /**
     * @return list<int>
     */
    private function projectsCreatedPerMonth(): array
    {
        $counts = [];

        foreach ($this->months() as $month) {
            $counts[] = Project::query()
                ->whereBetween('created_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
                ->count();
        }

        return $counts;
    }

    /**
     * The six months ending with this one, oldest first, formatted here rather than on the client,
     * which is why the renderer needs no date adapter and no time scale.
     *
     * @return list<Carbon>
     */
    private function months(): array
    {
        $months = [];

        for ($offset = 5; $offset >= 0; $offset--) {
            $months[] = Carbon::today()->startOfMonth()->subMonths($offset);
        }

        return $months;
    }
}
