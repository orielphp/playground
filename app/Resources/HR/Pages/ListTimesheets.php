<?php

namespace App\Resources\HR\Pages;

use App\Models\HR\Timesheet;
use App\Resources\HR\TimesheetResource;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stat;

/** The demo's ListTimesheets: its TimesheetStats over the table's set. */
class ListTimesheets extends ListRecords
{
    /**
     * The demo's TimesheetStats over the table's search and filters: no descriptions, no charts, so its stat colours draw nothing.
     *
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        /** @var Builder<Timesheet> $inView */
        $inView = TimesheetResource::getTable()->filteredQuery($this->request()) ?? Timesheet::query();
        $billable = function () use ($inView): string {
            $total = (clone $inView)->count();

            return ($total > 0 ? round((clone $inView)->where('is_billable', true)->count() / $total * 100) : 0).'%';
        };

        return [
            Stat::make('Hours This Week', fn (): string => number_format((float) (clone $inView)->whereBetween('date', [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()])->sum('hours'), 1)),
            Stat::make('Billable %', $billable),
            Stat::make('Total Entries', fn (): string => number_format((clone $inView)->count())),
            Stat::make('Total Cost', fn (): string => '$'.number_format((float) (clone $inView)->sum('total_cost'))),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 4;
    }
}
