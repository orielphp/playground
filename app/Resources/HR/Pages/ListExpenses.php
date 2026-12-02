<?php

namespace App\Resources\HR\Pages;

use App\Enums\HR\ExpenseStatus;
use App\Models\HR\Expense;
use App\Resources\Concerns\ReadsTheFilteredTable;
use App\Resources\HR\ExpenseResource;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

/** The demo's ListExpenses: its ExpenseStats over the table's set, and a tab per status. */
class ListExpenses extends ListRecords
{
    use ReadsTheFilteredTable;

    /**
     * Each badge counts the table's own query with that tab's scope.
     *
     * @return array<string|int, Tab>
     */
    public function getTabs(): array
    {
        $tabs = ['' => Tab::make('All')->badge(fn (Builder $query): int => $query->count())->lazyLoadedBadge()];

        foreach (ExpenseStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make($status->getLabel())
                ->badge(fn (Builder $query): int => $query->count())
                ->badgeColor($status->getColor())
                ->lazyLoadedBadge()
                ->query(fn (Builder $query): Builder => $query->where('status', $status));
        }

        return $tabs;
    }

    /**
     * The demo's ExpenseStats over the table's tab, search and filters: no descriptions, no charts. Its stat colours colour only a description or chart, so with neither they draw nothing.
     *
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        /** @var Closure(): Builder<Expense> $inView */
        $inView = $this->filteredTableQuery(ExpenseResource::class);

        return [
            Stat::make('Pending Approval', fn (): int => $inView()->where('status', ExpenseStatus::Submitted)->count()),
            Stat::make('Approved This Month', fn (): int => $inView()->where('status', ExpenseStatus::Approved)->where('approved_at', '>=', now()->startOfMonth())->count()),
            Stat::make('Avg Expense', fn (): string => '$'.number_format((float) $inView()->avg('total_amount'))),
            Stat::make('Total Reimbursed', fn (): string => '$'.number_format((float) $inView()->where('status', ExpenseStatus::Reimbursed)->sum('total_amount'))),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 4;
    }
}
