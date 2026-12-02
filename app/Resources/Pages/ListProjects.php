<?php

namespace App\Resources\Pages;

use App\Models\Project;
use App\Resources\Concerns\ReadsTheFilteredTable;
use App\Resources\ProjectResource;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stat;

/**
 * v5's resource-page widgets on the list page, as two hooks rather than a splice of
 * parent::content(); the heading and Create action come from ListRecords.
 *
 * The header band counts over the table's own filtered set, so search and filters move the numbers
 * with the rows. v5 uses its page-table bridge (`InteractsWithPageTable`); here widget and table
 * are built in one request, so the band asks the table directly. That works because this table
 * declares no `checkIfRecordIsSelectableUsing()`, on which `filteredQuery()` refuses.
 */
class ListProjects extends ListRecords
{
    use ReadsTheFilteredTable;

    /**
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        /** @var Closure(): Builder<Project> $inView */
        $inView = $this->filteredTableQuery(ProjectResource::class);

        return [
            Stat::make('Projects in view', fn (): int => $inView()->count()),
            Stat::make('Active in view', fn (): int => $inView()->where('status', 'active')->count()),
            Stat::make('Budget in view', fn (): string => '$'.number_format((float) $inView()->sum('budget'))),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 3;
    }

    /**
     * @return array<Component>
     */
    protected function getFooterWidgets(): array
    {
        return [
            Stat::make('In the bin', fn (): int => Project::onlyTrashed()->count())
                ->description('Soft deleted, restorable from the trashed filter'),
        ];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 3;
    }
}
