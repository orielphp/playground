<?php

namespace App\Pages;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Carbon;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Text;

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
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Dashboard')->level(1),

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
                ->dataTable(),

            Region::make(self::LIVE_REGION),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            self::LIVE_REGION => fn (): array => [
                Text::make('This half refreshes on its own, without a navigation.')->color('gray'),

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
            ],
        ];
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
