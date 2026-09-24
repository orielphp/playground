<?php

namespace App\Resources\Pages;

use App\Models\Project;
use App\Resources\ProjectResource;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stat;

/**
 * The ADR-0100 D1 demo: v5's resource-page widgets on the list page, as two
 * hooks rather than a splice of parent::content(). The heading and its Create
 * action come from ListRecords unchanged.
 *
 * The header band counts over the TABLE'S OWN filtered set, so a search or a
 * filter the reader applies moves the numbers with the rows. v5 reaches this
 * through its page-table bridge (`InteractsWithPageTable`); here the widget
 * and the table are built in the same request, so the band asks the table
 * directly. It works because this table declares no
 * `checkIfRecordIsSelectableUsing()`, on which `filteredQuery()` refuses.
 */
class ListProjects extends ListRecords
{
    /**
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        $inView = ProjectResource::getTable()->filteredQuery($this->request()) ?? Project::query();

        return [
            Stat::make('Projects in view', fn (): int => (clone $inView)->count()),
            Stat::make('Active in view', fn (): int => (clone $inView)->where('status', 'active')->count()),
            Stat::make('Budget in view', fn (): string => '$'.number_format((float) (clone $inView)->sum('budget'))),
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
