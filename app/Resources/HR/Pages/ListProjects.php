<?php

namespace App\Resources\HR\Pages;

use App\Enums\HR\ProjectStatus;
use App\Models\HR\Project;
use App\Resources\HR\ProjectResource;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stat;

/** The demo's ListProjects: its ProjectStats over the table's set. */
class ListProjects extends ListRecords
{
    /**
     * The demo's ProjectStats over the table's search and filters: no descriptions, no charts, so its stat colours draw nothing.
     *
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        // The table's filtered query is read only when a stat is drawn, so the first paint builds the table once.
        $query = null;
        /** @var Closure(): Builder<Project> $inView */
        $inView = function () use (&$query): Builder {
            $query ??= ProjectResource::getTable()->filteredQuery($this->request()) ?? Project::query();

            return clone $query;
        };

        return [
            Stat::make('Active Projects', fn (): int => $inView()->where('status', ProjectStatus::Active)->count()),
            Stat::make('Total Budget', fn (): string => '$'.number_format((float) $inView()->sum('budget'))),
            Stat::make('Total Spent', fn (): string => '$'.number_format((float) $inView()->sum('spent'))),
            Stat::make('Avg Completion', fn (): string => number_format((float) $inView()->where('estimated_hours', '>', 0)->get(['actual_hours', 'estimated_hours'])
                ->avg(fn (Project $project): float => (float) $project->actual_hours / (float) $project->estimated_hours * 100)).'%'),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 4;
    }
}
