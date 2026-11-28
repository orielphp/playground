<?php

namespace App\Pages;

use App\Enums\HR\EmploymentType;
use App\Enums\HR\ExpenseStatus;
use App\Enums\HR\LeaveStatus;
use App\Enums\HR\ProjectStatus;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Models\HR\Expense;
use App\Models\HR\LeaveRequest;
use App\Models\HR\Project;
use App\Models\HR\Timesheet;
use App\Support\Sql;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Stat;

/**
 * The demo's HR dashboard (`app/Filament/Pages/HrDashboard.php` and its five widgets): the workforce
 * stats over the four charts, two a row, each loaded after the page as v5's lazy widgets are. No
 * filters, as the demo has none.
 */
class HrDashboardPage extends Page
{
    use InteractsWithHeader;

    protected static ?string $title = 'HR Dashboard';

    protected static ?string $navigationIcon = 'briefcase';

    protected static ?int $navigationSort = 2;

    /** The widgets read the employees, departments, leave, projects, timesheets and expenses. */
    public static function canAccess(): bool
    {
        foreach ([Employee::class, Department::class, LeaveRequest::class, Project::class, Timesheet::class, Expense::class] as $model) {
            if (! PolicyCheck::allows('viewAny', $model)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<Component> */
    protected function content(): array
    {
        return $this->withHeader([]);
    }

    /** @return array<Component> */
    protected function getHeaderWidgets(): array
    {
        return [
            Grid::make(['md' => 2, 'xl' => 4])->columnSpanFull()->schema($this->workforceInsights()),
            $this->departmentLeaveLoad(),
            $this->projectHealth(),
            $this->utilizationRate(),
            $this->budgetBurnRate(),
        ];
    }

    /**
     * v5's dashboard grid: two columns.
     *
     * @return int|array<string, int>
     */
    public function getHeaderWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * The demo's WorkforceInsightsStats: tenure and the contractor share over the active staff,
     * turnover over everyone ever hired, open capacity under the active departments' limits. Each
     * figure is a closure, so the band's placeholder on the first paint runs no query.
     *
     * @return list<Stat>
     */
    private function workforceInsights(): array
    {
        $read = null;
        $figures = function () use (&$read): array {
            return $read ??= $this->workforceFigures();
        };

        return [
            Stat::make('Avg Tenure', fn (): string => "{$figures()['tenure']} yrs")->description(fn (): string => "{$figures()['active']} active employees")->descriptionIcon('clock')->color('primary'),
            Stat::make('Turnover Rate', fn (): string => "{$figures()['turnover']}%")->description(fn (): string => "{$figures()['departed']} departed of {$figures()['everyone']}")->descriptionIcon('log-out')->color(fn (): string => $figures()['turnover'] > 20 ? 'danger' : 'warning'),
            Stat::make('Open Capacity', fn (): string => (string) $figures()['capacity'])->description(fn (): string => "Limit: {$figures()['limit']}, filled: {$figures()['active']}")->descriptionIcon('user-plus')->color(fn (): string => $figures()['capacity'] > 0 ? 'success' : 'gray'),
            Stat::make('Contractor Ratio', fn (): string => "{$figures()['contractorRatio']}%")->description(fn (): string => "{$figures()['contractors']} contractors")->descriptionIcon('briefcase')->color('info'),
        ];
    }

    /**
     * The workforce stats' figures.
     *
     * @return array{active: int, everyone: int, departed: int, tenure: float, turnover: float|int, limit: int, capacity: int, contractors: int, contractorRatio: float|int}
     */
    private function workforceFigures(): array
    {
        $active = Employee::query()->where('is_active', true)->get(['hire_date', 'employment_type']);
        $everyone = Employee::withTrashed()->count();
        $departed = Employee::withTrashed()->where('is_active', false)->count();
        $totalActive = $active->count();
        $limit = (int) Department::query()->where('is_active', true)->sum('headcount_limit');
        $contractors = $active->where('employment_type', EmploymentType::Contractor)->count();

        return [
            'active' => $totalActive,
            'everyone' => $everyone,
            'departed' => $departed,
            'tenure' => round((float) ($active->avg(fn (Employee $employee): float => $employee->hire_date->diffInMonths(now()) / 12) ?? 0), 1),
            'turnover' => $everyone > 0 ? round($departed / $everyone * 100, 1) : 0,
            'limit' => $limit,
            'capacity' => max(0, $limit - $totalActive),
            'contractors' => $contractors,
            'contractorRatio' => $totalActive > 0 ? round($contractors / $totalActive * 100, 1) : 0,
        ];
    }

    /** The demo's DepartmentLeaveLoadChart: this year's approved and taken leave days by department, most first. */
    private function departmentLeaveLoad(): Chart
    {
        $read = null;
        $days = function () use (&$read): Collection {
            return $read ??= LeaveRequest::query()
                ->whereIn('status', [LeaveStatus::Approved, LeaveStatus::Taken])
                ->whereYear('start_date', now()->year)
                ->join('hr_employees', 'hr_employees.id', '=', 'hr_leave_requests.employee_id')
                ->whereNull('hr_employees.deleted_at')
                ->join('hr_departments', 'hr_departments.id', '=', 'hr_employees.department_id')
                ->groupBy('hr_departments.id', 'hr_departments.name')
                ->orderByRaw('sum(hr_leave_requests.days_requested) desc, min(hr_leave_requests.id)')
                ->toBase()
                ->selectRaw('hr_departments.name as department, sum(hr_leave_requests.days_requested) as days')
                ->pluck('days', 'department')
                ->map(fn (mixed $sum): float => is_numeric($sum) ? round((float) $sum, 1) : 0.0);
        };

        return Chart::make('Department Leave Load')
            ->chartType('bar')
            ->labels(fn (): array => $days()->keys()->all())
            ->dataset('Leave Days', fn (): array => $days()->values()->all(), options: ['backgroundColor' => '#8b5cf6', 'borderColor' => '#8b5cf6']);
    }

    /** The demo's ProjectHealthChart: the first ten active projects by name, budget used against time elapsed, each capped at 200%. */
    private function projectHealth(): Chart
    {
        $read = null;
        $projects = function () use (&$read): Collection {
            return $read ??= Project::query()->where('status', ProjectStatus::Active)->orderBy('name')->limit(10)->get();
        };
        $percent = fn (float $part, float $whole): float => $whole > 0 ? min(200, round($part / $whole * 100, 1)) : 0;

        return Chart::make('Project Health')
            ->chartType('bar')
            ->labels(fn (): array => $projects()->map(fn (Project $project): string => Str::length($project->name) > 20 ? Str::substr($project->name, 0, 20).'...' : $project->name)->all())
            ->dataset('Budget Used %', fn (): array => $projects()->map(fn (Project $project): float => $percent((float) $project->spent, (float) $project->budget))->all(), options: ['backgroundColor' => '#3b82f6'])
            ->dataset('Timeline Elapsed %', fn (): array => $projects()->map(fn (Project $project): float => $project->end_date === null
                ? 0
                : $percent($project->start_date->diffInDays(now()), $project->start_date->diffInDays($project->end_date)))->all(), options: ['backgroundColor' => '#f59e0b']);
    }

    /** The demo's UtilizationRateChart: billable hours a week over the full timers' 40 hour capacity, the last twelve weeks, against an 80% target. */
    private function utilizationRate(): Chart
    {
        $weeks = collect(range(11, 0))->map(fn (int $ago): CarbonImmutable => CarbonImmutable::now()->subWeeks($ago)->startOfWeek());
        $utilization = function () use ($weeks): array {
            $capacity = max(1, Employee::query()->where('is_active', true)->where('employment_type', EmploymentType::FullTime)->count() * 40);
            // Summed a day in the database, then the at most 84 days folded into their weeks.
            $hours = Timesheet::query()
                ->where('is_billable', true)
                ->whereBetween('date', [$weeks->first(), CarbonImmutable::now()->endOfWeek()])
                ->toBase()
                ->selectRaw('date(date) as day, sum(hours) as hours')
                ->groupBy('day')
                ->pluck('hours', 'day')
                ->map(fn (mixed $sum): float => is_numeric($sum) ? (float) $sum : 0.0)
                ->groupBy(fn (mixed $sum, string $day): string => CarbonImmutable::parse($day)->startOfWeek()->toDateString(), preserveKeys: true)
                ->map(fn (Collection $days): float => array_sum($days->all()));

            return $weeks->map(fn (CarbonImmutable $week): float => round($hours->get($week->toDateString(), 0) / $capacity * 100, 1))->all();
        };

        return Chart::make('Utilization Rate')
            ->chartType('line')
            ->labels($weeks->map(fn (CarbonImmutable $week): string => $week->format('M d'))->all())
            ->dataset('Utilization %', $utilization, options: ['borderColor' => '#8b5cf6', 'backgroundColor' => 'rgba(139, 92, 246, 0.1)', 'fill' => 'start'])
            ->dataset('Target (80%)', array_fill(0, 12, 80), options: ['borderColor' => '#ef4444', 'backgroundColor' => '#ef4444', 'borderDash' => [5, 5], 'pointRadius' => 0, 'fill' => false]);
    }

    /** The demo's BudgetBurnRateChart: approved and reimbursed expenses summed month on month over the last twelve, against the active projects' total budget. */
    private function budgetBurnRate(): Chart
    {
        $months = collect(range(11, 0))->map(fn (int $ago): CarbonImmutable => CarbonImmutable::now()->subMonthsNoOverflow($ago)->startOfMonth());
        $cumulative = function () use ($months): array {
            $spent = Expense::query()
                ->whereIn('status', [ExpenseStatus::Approved, ExpenseStatus::Reimbursed])
                ->where('created_at', '>=', $months->first())
                ->toBase();
            $month = Sql::yearMonth($spent, 'created_at');
            $spent = $spent
                ->selectRaw("{$month} as month, sum(total_amount) as total")
                ->groupByRaw($month)
                ->pluck('total', 'month')
                ->map(fn (mixed $sum): float => is_numeric($sum) ? (float) $sum : 0.0);
            $total = 0.0;

            return $months->map(function (CarbonImmutable $month) use ($spent, &$total): float {
                $total += $spent->get($month->format('Y-m'), 0);

                return round($total, 2);
            })->all();
        };

        return Chart::make('Budget Burn Rate')
            ->chartType('line')
            ->labels($months->map(fn (CarbonImmutable $month): string => $month->format('M Y'))->all())
            ->dataset('Cumulative Expenses', $cumulative, options: ['borderColor' => '#ef4444', 'backgroundColor' => 'rgba(239, 68, 68, 0.1)', 'fill' => 'start'])
            ->dataset('Total Budget', fn (): array => array_fill(0, 12, round((float) Project::query()->where('status', ProjectStatus::Active)->sum('budget'), 2)), options: ['borderColor' => '#22c55e', 'backgroundColor' => '#22c55e', 'borderDash' => [5, 5], 'pointRadius' => 0, 'fill' => false]);
    }
}
