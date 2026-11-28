<?php

namespace App\Resources\HR\Pages;

use App\Enums\HR\LeaveStatus;
use App\Models\HR\Employee;
use App\Models\HR\LeaveRequest;
use App\Resources\HR\EmployeeResource;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

/** The demo's ListEmployees: the Leave requests link, the EmployeeStats widget and the active tabs. */
class ListEmployees extends ListRecords
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('Leave requests')
                ->key('leave_requests')
                ->color('gray')
                ->icon('calendar')
                ->badge((string) LeaveRequest::query()->where('status', LeaveStatus::Pending)->count())
                ->badgeColor('warning')
                ->url('/hr/leave-requests'),
            ...parent::getHeaderActions(),
        ];
    }

    /**
     * Each badge counts the table's own query with that tab's scope.
     *
     * @return array<string|int, Tab>
     */
    public function getTabs(): array
    {
        return [
            '' => Tab::make('All')->badge(fn (Builder $query): int => $query->count())->lazyLoadedBadge(),
            'active' => Tab::make('Active')
                ->badge(fn (Builder $query): int => $query->count())
                ->badgeColor('success')
                ->lazyLoadedBadge()
                ->query(fn (Builder $query): Builder => $query->where('is_active', true)),
            'inactive' => Tab::make('Inactive')
                ->badge(fn (Builder $query): int => $query->count())
                ->badgeColor('gray')
                ->lazyLoadedBadge()
                ->query(fn (Builder $query): Builder => $query->where('is_active', false)),
        ];
    }

    /**
     * The demo's EmployeeStats over the table's tab, search and filters: no descriptions, no charts.
     *
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        // The table's filtered query is read only when a stat is drawn, so the first paint builds the table once.
        $query = null;
        /** @var Closure(): Builder<Employee> $inView */
        $inView = function () use (&$query): Builder {
            $query ??= EmployeeResource::getTable()->filteredQuery($this->request()) ?? Employee::query();

            return clone $query;
        };

        return [
            Stat::make('Total Employees', fn (): int => $inView()->count()),
            Stat::make('Active Employees', fn (): int => $inView()->where('is_active', true)->count()),
            Stat::make('Avg Salary', fn (): string => '$'.number_format((float) $inView()->whereNotNull('salary')->avg('salary'))),
            Stat::make('Avg Tenure', fn (): string => number_format((float) $inView()->whereNotNull('hire_date')->get(['hire_date'])
                ->avg(fn (Employee $employee): float => $employee->hire_date->diffInDays(now()) / 365.25), 1).' years'),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 4;
    }
}
