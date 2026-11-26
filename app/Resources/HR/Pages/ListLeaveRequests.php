<?php

namespace App\Resources\HR\Pages;

use App\Enums\HR\LeaveStatus;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

/** The demo's ListLeaveRequests: a tab per status above the table. */
class ListLeaveRequests extends ListRecords
{
    /**
     * Each badge counts the table's own query with that tab's scope.
     *
     * @return array<string|int, Tab>
     */
    public function getTabs(): array
    {
        $tabs = ['' => Tab::make('All')->badge(fn (Builder $query): int => $query->count())->lazyLoadedBadge()];

        foreach (LeaveStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make($status->getLabel())
                ->badge(fn (Builder $query): int => $query->count())
                ->badgeColor($status->getColor())
                ->lazyLoadedBadge()
                ->query(fn (Builder $query): Builder => $query->where('status', $status));
        }

        return $tabs;
    }
}
