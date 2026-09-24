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
 * ADR-0059 layer 4: the dashboard, and the demo IS the composition finding.
 *
 * There is no Dashboard class, no widget container and no page type: this is an
 * ADR-0021 Page holding an ADR-0028 Grid of stat tiles, a chart beside them,
 * and an ADR-0039 region for the half that refreshes on a timer. Everything
 * above the two new node types was already here.
 *
 * The polling half lives in the region because that is the only unit a reload
 * can address, and the core refuses a polling widget anywhere else. Its
 * interval is deliberately long enough to read on screen and short enough to
 * see move.
 */
class OrielDashboardPage extends Page
{
    protected static ?string $title = 'Dashboard';

    /**
     * The name is the region's and the poll's alike; nothing else on this page
     * reloads independently.
     */
    private const string LIVE_REGION = 'live';

    /**
     * The second deferred region, below the fold, and the one that demonstrates
     * the OTHER trigger (ADR-0070 D2b). Deliberately placed after two charts so
     * it starts off screen at 1280 and its observer has something to observe.
     */
    private const string BREAKDOWN_REGION = 'breakdown';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            // ADR-0100 D1: a plain page composes its header, and this is the
            // docs/15-pages.md recipe verbatim, the same row the resource
            // pages build (v5's header.css:2).
            Flex::make([
                Stack::make()->gap(2)->schema([
                    Heading::make('Dashboard')->level(1),
                    Text::make('Everything your team is working on.')->color('gray')->size('lg'),
                ]),
                Flex::make([
                    Action::make('View projects')->url(route('projects.index')),
                ])->grow(false),
            ])->from('sm'),

            // A stats overview with no container node above it, which is the
            // whole point: v5's StatsOverviewWidget is a Section with a
            // computed column count and contained(false), so a Grid of tiles
            // is the same picture with one fewer concept.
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

            // TWO charts, because the ADR-0059 amendment of 2026-08-11 made the
            // data table's posture an author choice and a one-posture demo does
            // not demo a choice. This one takes the DEFAULT: the table is in the
            // document for assistive technology and carries no visible
            // disclosure, which is what a glanceable summary chart wants.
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
                // ADR-0082: the collapse pair over the shared vocabulary. The
                // heading names the control, which a chart satisfies by
                // construction because its heading is also the canvas's only
                // accessible name.
                ->collapsible(),

            // ADR-0082's empty state, demoed on a chart declared with no points
            // rather than on one that happens to have none today: the state is
            // what a query returning nothing produces, and a demo that only
            // shows it on an empty database shows it to nobody.
            Chart::make('Invoices raised')
                ->chartType('bar')
                ->description('Nothing to plot yet, which is the state this demonstrates.')
                ->labels($this->monthLabels())
                ->dataset('Raised', [])
                ->maxHeight('14rem')
                ->emptyStateHeading('No invoices yet')
                ->emptyStateDescription('Invoices you raise will chart here, by the month they were raised.')
                ->emptyStateIcon('inbox'),

            // ADR-0070, and the PLACEMENT here is the authoring lesson rather
            // than incidental: the label stays in content() and only the DATA is
            // deferred. A first draft put each region's own heading inside the
            // region, and the visual review caught what that costs — while the
            // region is in flight the reader sees anonymous grey bars with
            // nothing saying what is coming. v5 avoids the same thing by
            // rendering its placeholder inside a section that is already there.
            //
            // The two skeleton hints differ on purpose: the live half knows its
            // own height because a grid of two tiles is a fixed box, and the
            // breakdown below is a list whose length is the shape that matters.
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
            // ADR-0070: the same content this region always had, arriving on its
            // own request instead of blocking the page's first paint. The poll
            // composes on top unchanged, which is the D4b lifecycle: the defer
            // resolves, and only then does the timer this region's widgets
            // declare begin.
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

            // The visible trigger, which is Filament v5's own default: nothing
            // is requested until the region scrolls into view. It carries no
            // poll, because a region a reader has not looked at yet has nothing
            // to keep fresh.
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
     * The six months ending with this one, oldest first. Formatted HERE rather
     * than on the client, which is the whole reason the renderer needs no date
     * adapter and no time scale (ADR-0059 D1's OUT list).
     *
     * @return list<Carbon>
     */
    private function months(): array
    {
        $months = [];

        for ($offset = 5; $offset >= 0; $offset--) {
            $months[] = Carbon::today()->subMonths($offset)->startOfMonth();
        }

        return $months;
    }
}
