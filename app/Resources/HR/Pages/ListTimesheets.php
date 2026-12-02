<?php

namespace App\Resources\HR\Pages;

use App\Models\HR\Timesheet;
use App\Resources\Concerns\ReadsTheFilteredTable;
use App\Resources\HR\TimesheetResource;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stat;

/** The demo's ListTimesheets: its TimesheetStats over the table's set. */
class ListTimesheets extends ListRecords
{
    use ReadsTheFilteredTable;

    /**
     * The demo's TimesheetStats over the table's search and filters: no descriptions, no charts, so its stat colours draw nothing.
     *
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        /** @var Closure(): Builder<Timesheet> $inView */
        $inView = $this->filteredTableQuery(TimesheetResource::class);
        $billable = function () use ($inView): string {
            $total = $inView()->count();

            return ($total > 0 ? round($inView()->where('is_billable', true)->count() / $total * 100) : 0).'%';
        };

        return [
            Stat::make('Hours This Week', fn (): string => number_format((float) $inView()->whereBetween('date', [now()->startOfWeek(), now()->endOfWeek()])->sum('hours'), 1)),
            Stat::make('Billable %', $billable),
            Stat::make('Total Entries', fn (): string => number_format($inView()->count())),
            Stat::make('Total Cost', fn (): string => '$'.number_format((float) $inView()->sum('total_cost'))),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 4;
    }
}
