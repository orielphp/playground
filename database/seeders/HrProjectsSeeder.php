<?php

namespace Database\Seeders;

use App\Enums\HR\EmploymentType;
use App\Enums\HR\ExpenseCategory;
use App\Enums\HR\ExpenseStatus;
use App\Enums\HR\ProjectStatus;
use App\Enums\HR\TaskPriority;
use App\Enums\HR\TaskStatus;
use Carbon\CarbonImmutable;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The Projects domain's demo data over HrSeeder's employees: 25 projects, 200 tasks, 5000
 * timesheets over the last 90 days up to today, and 300 expenses with their lines, as the Filament demo seeds
 * them, with hand placed rows the screens and their tests point at by id.
 *
 * Deterministic in the manner of ShopSeeder. Expenses are seeded here rather than in HrSeeder
 * because they point at projects.
 *
 * The rules the demo breaks and this seeder holds: a timesheet's cost is its hours at the
 * employee's own rate (a salary over a year of working hours), logged on a day the project ran and
 * the employee was hired, on a task of that project open that day; a project's status fits its
 * dates; a task is created inside its project, completed only when Completed, and overdue only
 * where planted; an expense's total is the sum of its lines, each line its quantity at its unit
 * price, dated before the claim and after the hire; a rejected claim was submitted, an approved
 * one has an approver who is not the claimant.
 */
class HrProjectsSeeder extends Seeder
{
    /** The demo's budget anomalies for the budget against spend chart: [budget, spent, status]. */
    public const array BUDGET_ANOMALIES = [
        21 => [400000, 50000, ProjectStatus::Active],
        22 => [20000, 95000, ProjectStatus::Active],
        23 => [300000, 300000, ProjectStatus::Completed],
        24 => [15000, 45000, ProjectStatus::OnHold],
        25 => [500000, 10000, ProjectStatus::Active],
    ];

    /** Project 25 is the massive budget, just started: two weeks old. */
    public const int JUST_STARTED_PROJECT = 25;

    public const int DELETED_PROJECT = 20;

    /** Open tasks past their due date: the red rows, and the only ones. */
    public const array OVERDUE_TASKS = [1, 2, 3, 4, 5, 6, 7, 8];

    public const int TASKS = 200;

    public const int TIMESHEETS = 5000;

    public const int EXPENSES = 300;

    /** Statuses of projects 1 to 20, in id order. */
    private const array STATUSES = [
        'active', 'active', 'planning', 'active', 'completed', 'on_hold', 'active', 'completed', 'planning', 'active',
        'cancelled', 'active', 'on_hold', 'completed', 'active', 'planning', 'on_hold', 'completed', 'active', 'cancelled',
    ];

    /** Projects 1 to 25, in id order. */
    private const array NAMES = [
        'Customer Portal Redesign', 'Payments Migration', 'Mobile App 2.0', 'Data Warehouse', 'Brand Refresh',
        'Onboarding Revamp', 'Search Relevance', 'Partner API', 'Office Move', 'Pricing Experiments',
        'Legacy CRM Sunset', 'Accessibility Audit', 'Support Chatbot', 'Q3 Campaign', 'Observability Stack',
        'Localization', 'Warehouse Robotics Pilot', 'Annual Report', 'Security Hardening', 'Loyalty Programme',
        'Analytics Platform', 'Checkout Rebuild', 'Cloud Cost Review', 'Hardware Refresh', 'Global Expansion',
    ];

    private const array LABELS = ['bug', 'feature', 'enhancement', 'documentation', 'design', 'testing', 'refactor', 'urgent'];

    private const array LINE_ITEMS = ['Flight ticket', 'Hotel room', 'Taxi fare', 'Team lunch', 'Office supplies', 'Software license', 'Conference ticket', 'Training materials', 'Client dinner', 'Parking fee'];

    private Generator $faker;

    private CarbonImmutable $now;

    private CarbonImmutable $today;

    /** @var array<int, array{hired: CarbonImmutable, active: bool, deleted: bool, rate: int}> rate in cents */
    private array $employees = [];

    /** @var array<int, array{status: ProjectStatus, start: CarbonImmutable, end: ?CarbonImmutable, created: CarbonImmutable}> */
    private array $projects = [];

    /** @var array<int, array{project: int, created: CarbonImmutable, completed: ?CarbonImmutable, status: TaskStatus, assignee: ?int}> */
    private array $tasks = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $rows = [];

    public function run(): void
    {
        gc_collect_cycles();
        $this->faker = FakerFactory::create('en_US');
        $this->faker->seed(2027);
        $this->now = CarbonImmutable::now()->startOfSecond();
        $this->today = $this->now->startOfDay();
        $this->rows = [];
        $this->projects = [];
        $this->tasks = [];
        $this->employees = [];

        foreach (DB::table('hr_employees')->orderBy('id')->get() as $employee) {
            $type = EmploymentType::from($employee->employment_type);
            $this->employees[(int) $employee->id] = [
                'hired' => CarbonImmutable::parse($employee->hire_date),
                'active' => (bool) $employee->is_active,
                'deleted' => $employee->deleted_at !== null,
                // A salary over the year's working hours, half of them for a part timer.
                'rate' => $employee->hourly_rate !== null
                    ? (int) round((float) $employee->hourly_rate * 100)
                    : (int) round((float) $employee->salary * 100 / ($type === EmploymentType::PartTime ? 1040 : 2080)),
            ];
        }

        $this->projects();
        $this->tasks();
        $this->timesheets();
        $this->expenses();

        DB::transaction(function (): void {
            foreach (['hr_projects', 'hr_tasks', 'hr_timesheets', 'hr_expenses', 'hr_expense_lines'] as $table) {
                foreach (array_chunk($this->rows[$table], 500) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
        });
    }

    private function projects(): void
    {
        $departments = DB::table('hr_departments')->orderBy('id')->pluck('id')->all();

        $plans = array_combine(range(1, count(self::STATUSES)), array_map(fn (string $status): array => [null, null, ProjectStatus::from($status)], self::STATUSES)) + self::BUDGET_ANOMALIES;

        foreach ($plans as $id => [$budget, , $status]) {
            $budget ??= $this->faker->numberBetween(100, 5000) * 100;
            [$start, $end] = match ($status) {
                ProjectStatus::Planning => [$s = $this->today->addDays($this->faker->numberBetween(7, 60)), $s->addDays(30 * $this->faker->numberBetween(3, 12))],
                ProjectStatus::Active => [
                    $id === self::JUST_STARTED_PROJECT ? $this->today->subDays(14) : $this->today->subDays($this->faker->numberBetween(30, 300)),
                    $this->faker->boolean(70) ? $this->today->addDays($this->faker->numberBetween(30, 300)) : null,
                ],
                ProjectStatus::OnHold => [$this->today->subDays($this->faker->numberBetween(60, 300)), $this->faker->boolean(50) ? $this->today->addDays($this->faker->numberBetween(30, 200)) : null],
                ProjectStatus::Completed => [$s = $this->today->subDays($this->faker->numberBetween(150, 540)), max($s->addDays(60), $this->today->subDays($this->faker->numberBetween(5, 80)))],
                ProjectStatus::Cancelled => [$s = $this->today->subDays($this->faker->numberBetween(90, 400)), $s->addDays($this->faker->numberBetween(30, 80))],
            };
            [$spentShare, $hoursShare] = match ($status) {
                ProjectStatus::Planning => [[0, 0], [0, 0]],
                ProjectStatus::Active => [[10, 110], [10, 90]],
                ProjectStatus::OnHold => [[20, 90], [20, 70]],
                ProjectStatus::Completed => [[70, 125], [85, 130]],
                ProjectStatus::Cancelled => [[10, 60], [10, 50]],
            };
            $estimated = $this->faker->numberBetween(1000, 20000);
            $created = min($start->setTime(10, 0)->subDays($this->faker->numberBetween(7, 30)), $this->today->subDay()->setTime(10, 0));
            $name = self::NAMES[$id - 1];
            $this->projects[$id] = ['status' => $status, 'start' => $start, 'end' => $end, 'created' => $created];

            $this->rows['hr_projects'][] = [
                'id' => $id,
                'department_id' => $this->faker->randomElement($departments),
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $this->faker->paragraphs(2, true),
                'color' => $this->faker->hexColor(),
                'status' => $status->value,
                'priority' => $this->pick(TaskPriority::cases())->value,
                'budget' => $this->money($budget * 100),
                'spent' => $this->money((self::BUDGET_ANOMALIES[$id][1] ?? (int) round($budget * $this->faker->numberBetween(...$spentShare) / 100)) * 100),
                'estimated_hours' => number_format($estimated / 10, 1, '.', ''),
                'actual_hours' => number_format(round($estimated * $this->faker->numberBetween(...$hoursShare) / 100) / 10, 1, '.', ''),
                'start_date' => $start->toDateString(),
                'end_date' => $end?->toDateString(),
                'plan' => json_encode($this->plan($start, $end ?? $start->addDays(182))),
                'created_at' => $this->at($created),
                'updated_at' => $this->at(min($end ?? $this->now, $this->now)),
                'deleted_at' => $id === self::DELETED_PROJECT ? $this->at($this->now->subWeek()) : null,
            ];
        }
    }

    /** @return list<array{type: string, data: array<string, mixed>}> the demo's three block types, dated inside the project */
    private function plan(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $date = fn (): string => $start->addDays($this->faker->numberBetween(0, max(0, (int) $start->diffInDays($end))))->toDateString();

        return array_map(fn (string $type): array => match ($type) {
            'milestone' => ['type' => 'milestone', 'data' => ['title' => rtrim($this->faker->sentence(3), '.'), 'target_date' => $date(), 'description' => $this->faker->sentence()]],
            'task_group' => ['type' => 'task_group', 'data' => ['title' => rtrim($this->faker->sentence(3), '.'), 'assignee' => null, 'tasks' => $this->faker->words($this->faker->numberBetween(2, 5))]],
            default => ['type' => 'checkpoint', 'data' => ['title' => rtrim($this->faker->sentence(3), '.'), 'date' => $date(), 'status' => $this->faker->randomElement(['pending', 'passed', 'failed'])]],
        }, array_map(fn (): string => $this->pick(['milestone', 'task_group', 'checkpoint']), range(1, $this->faker->numberBetween(2, 5))));
    }

    private function tasks(): void
    {
        $running = array_keys(array_filter($this->projects, fn (array $project): bool => in_array($project['status'], [ProjectStatus::Active, ProjectStatus::OnHold], true)));
        $sort = [];

        foreach (range(1, self::TASKS) as $id) {
            $overdue = in_array($id, self::OVERDUE_TASKS, true);
            $projectId = $overdue ? $this->pick($running) : $this->weighted(array_map(fn (array $project): int => $project['status'] === ProjectStatus::Planning ? 1 : 3, $this->projects));
            $project = $this->projects[$projectId];
            $until = min($project['end'] ?? $this->today, $overdue ? $this->today->subDays(2) : $this->today);
            $created = $project['created']->addSeconds($this->faker->numberBetween(0, max(0, $until->getTimestamp() - $project['created']->getTimestamp())));

            $status = TaskStatus::from($this->weighted(match (true) {
                $overdue => [TaskStatus::Todo->value => 1, TaskStatus::InProgress->value => 2, TaskStatus::InReview->value => 1],
                $project['status'] === ProjectStatus::Planning => [TaskStatus::Backlog->value => 1, TaskStatus::Todo->value => 1],
                $project['status'] === ProjectStatus::Completed => [TaskStatus::Completed->value => 9, TaskStatus::Cancelled->value => 1],
                $project['status'] === ProjectStatus::Cancelled => [TaskStatus::Cancelled->value => 7, TaskStatus::Completed->value => 3],
                default => [TaskStatus::Backlog->value => 15, TaskStatus::Todo->value => 20, TaskStatus::InProgress->value => 25, TaskStatus::InReview->value => 10, TaskStatus::Completed->value => 25, TaskStatus::Cancelled->value => 5],
            }));
            $completed = $status === TaskStatus::Completed
                ? $created->addSeconds($this->faker->numberBetween(0, max(0, $until->getTimestamp() - $created->getTimestamp())))
                : null;
            $due = match (true) {
                $overdue => max($created->startOfDay(), $this->today->subDays($this->faker->numberBetween(1, 30))),
                $completed !== null => $completed->startOfDay()->addDays($this->faker->numberBetween(-5, 10)),
                $status === TaskStatus::Cancelled => null,
                default => $this->faker->boolean(80) ? $this->today->addDays($this->faker->numberBetween(1, 90)) : null,
            };
            $estimated = $this->faker->numberBetween(10, 400);
            $actual = match ($status) {
                TaskStatus::Completed => (int) round($estimated * $this->faker->numberBetween(50, 150) / 100),
                TaskStatus::InProgress, TaskStatus::InReview => (int) round($estimated * $this->faker->numberBetween(10, 80) / 100),
                default => 0,
            };
            $hired = array_keys(array_filter($this->employees, fn (array $employee): bool => $employee['active'] && $employee['hired']->lte($created)));
            $assignee = $hired !== [] && ($overdue || $this->faker->boolean(70)) ? $this->pick($hired) : null;
            $this->tasks[$id] = ['project' => $projectId, 'created' => $created, 'completed' => $completed, 'status' => $status, 'assignee' => $assignee];
            $sort[$projectId] = ($sort[$projectId] ?? 0) + 1;

            $this->rows['hr_tasks'][] = [
                'id' => $id,
                'project_id' => $projectId,
                'assigned_to' => $assignee,
                'title' => rtrim($this->faker->sentence(4), '.'),
                'description' => $this->faker->boolean(70) ? $this->faker->paragraph() : null,
                'status' => $status->value,
                'priority' => $this->pick(TaskPriority::cases())->value,
                'estimated_hours' => number_format($estimated / 10, 1, '.', ''),
                'actual_hours' => number_format($actual / 10, 1, '.', ''),
                'due_date' => $due?->toDateString(),
                'completed_at' => $completed === null ? null : $this->at($completed),
                'labels' => json_encode($this->faker->randomElements(self::LABELS, $this->faker->numberBetween(1, 3))),
                'sort' => $sort[$projectId],
                'created_at' => $this->at($created),
                'updated_at' => $this->at($completed ?? $created),
            ];
        }
    }

    private function timesheets(): void
    {
        $staff = array_keys(array_filter($this->employees, fn (array $employee): bool => $employee['active']));

        for ($id = 1; $id <= self::TIMESHEETS; $id++) {
            // The demo's weekday heavy dates, so the daily billable hours chart dips at weekends. Whether a day
            // falls at a weekend depends on today, so the weekend draw is always taken and every pick below holds
            // a day either side, wherever the weekend moves the entry.
            do {
                $daysAgo = $this->faker->numberBetween(0, 90);
                $moved = $this->faker->boolean(90);
                [$earliest, $latest] = [$this->today->subDays($daysAgo + 1), $this->today->subDays($daysAgo - 1)];
                $projects = array_keys(array_filter($this->projects, fn (array $project, int $projectId): bool => $project['status'] !== ProjectStatus::Planning
                    && $projectId !== self::DELETED_PROJECT
                    && $project['start']->lte($earliest)
                    && ($project['end'] === null || $project['end']->gte($latest)), ARRAY_FILTER_USE_BOTH));
                $employees = array_values(array_filter($staff, fn (int $employee): bool => $this->employees[$employee]['hired']->lte($earliest)));
            } while ($projects === [] || $employees === []);

            $date = $this->today->subDays($daysAgo);

            // A Sunday today stays put: moved, it would be tomorrow's.
            if ($date->isWeekend() && $moved && ! ($daysAgo === 0 && $date->isSunday())) {
                $date = $date->isSaturday() ? $date->subDay() : $date->addDay();
            }

            $project = $this->faker->randomElement($projects);
            $tasks = array_keys(array_filter($this->tasks, fn (array $task): bool => $task['project'] === $project
                && $task['status'] !== TaskStatus::Cancelled
                && $task['created']->startOfDay()->lte($earliest)
                && ($task['completed'] === null || $task['completed']->startOfDay()->gte($latest))));
            $task = $tasks === [] ? null : $this->pick($tasks);
            $assignee = $task === null ? null : $this->tasks[$task]['assignee'];
            $employee = $assignee !== null && in_array($assignee, $employees, true) && $this->faker->boolean(60) ? $assignee : $this->pick($employees);

            // Half hours, as the demo rounds: mostly a full day, then part days, short entries and long days.
            $halves = match ($this->weighted(['day' => 10, 'part' => 5, 'short' => 3, 'long' => 2])) {
                'day' => $this->faker->numberBetween(12, 16),
                'part' => $this->faker->numberBetween(8, 12),
                'short' => $this->faker->numberBetween(2, 8),
                default => $this->faker->numberBetween(16, 20),
            };
            $rate = $this->employees[$employee]['rate'];
            $at = $this->at(min($date->setTime(18, 0), $this->now));

            $this->rows['hr_timesheets'][] = [
                'id' => $id,
                'employee_id' => $employee,
                'task_id' => $task,
                'project_id' => $project,
                'date' => $date->toDateString(),
                'hours' => number_format($halves / 2, 1, '.', ''),
                'minutes' => 0,
                'description' => $this->faker->boolean(60) ? $this->faker->sentence() : null,
                'is_billable' => $this->faker->boolean(80),
                'hourly_rate' => $this->money($rate),
                'total_cost' => $this->money(intdiv($halves * $rate, 2) + ($halves * $rate) % 2),
                'created_at' => $at,
                'updated_at' => $at,
            ];
        }
    }

    private function expenses(): void
    {
        $claimants = array_keys(array_filter($this->employees, fn (array $employee): bool => ! $employee['deleted']));
        $approvers = array_keys(array_filter($this->employees, fn (array $employee): bool => $employee['active']));
        $line = 0;

        for ($id = 1; $id <= self::EXPENSES; $id++) {
            $employee = $this->pick($claimants);
            $from = max($this->employees[$employee]['hired']->setTime(9, 0), $this->today->subDays(365)->setTime(9, 0));
            $created = $from->addSeconds($this->faker->numberBetween(0, max(0, $this->today->getTimestamp() - $from->getTimestamp())));
            $age = $created->diffInDays($this->today);

            $status = ExpenseStatus::from($this->weighted(match (true) {
                $age < 14 => [ExpenseStatus::Draft->value => 35, ExpenseStatus::Submitted->value => 45, ExpenseStatus::Approved->value => 10, ExpenseStatus::Rejected->value => 10],
                $age < 60 => [ExpenseStatus::Draft->value => 10, ExpenseStatus::Submitted->value => 20, ExpenseStatus::Approved->value => 25, ExpenseStatus::Rejected->value => 15, ExpenseStatus::Reimbursed->value => 30],
                default => [ExpenseStatus::Approved->value => 10, ExpenseStatus::Rejected->value => 20, ExpenseStatus::Reimbursed->value => 70],
            }));
            $submitted = $status === ExpenseStatus::Draft ? null : min($created->addHours($this->faker->numberBetween(1, 72)), $this->now);
            $approved = in_array($status, [ExpenseStatus::Approved, ExpenseStatus::Reimbursed], true) && $submitted !== null
                ? min($submitted->addHours($this->faker->numberBetween(1, 120)), $this->now)
                : null;
            $approverPool = array_values(array_filter($approvers, fn (int $approver): bool => $approver !== $employee && $this->employees[$approver]['hired']->lte($created)));
            $projects = array_keys(array_filter($this->projects, fn (array $project, int $projectId): bool => $project['status'] !== ProjectStatus::Planning
                && $projectId !== self::DELETED_PROJECT
                && $project['start']->lte($created)
                && ($project['end'] === null || $project['end']->gte($created->subDays(30))), ARRAY_FILTER_USE_BOTH));

            $total = 0;

            foreach (range(1, $this->faker->numberBetween(1, 5)) as $ignored) {
                $quantity = $this->faker->numberBetween(1, 5);
                $unit = $this->faker->numberBetween(1000, 50000);
                $total += $quantity * $unit;
                $this->rows['hr_expense_lines'][] = [
                    'id' => ++$line,
                    'expense_id' => $id,
                    'description' => $this->faker->randomElement(self::LINE_ITEMS),
                    'amount' => $this->money($quantity * $unit),
                    'quantity' => $quantity,
                    'unit_price' => $this->money($unit),
                    'date' => max($created->subDays($this->faker->numberBetween(0, 30)), $this->employees[$employee]['hired'])->toDateString(),
                    'created_at' => $this->at($created),
                    'updated_at' => $this->at($created),
                ];
            }

            $this->rows['hr_expenses'][] = [
                'id' => $id,
                'employee_id' => $employee,
                'project_id' => $projects !== [] && $this->faker->boolean(60) ? $this->faker->randomElement($projects) : null,
                'expense_number' => sprintf('EXP-%06d', $this->faker->unique()->numberBetween(100000, 999999)),
                'status' => $status->value,
                'category' => $this->pick(ExpenseCategory::cases())->value,
                'description' => $this->faker->sentence(),
                'total_amount' => $this->money($total),
                'currency' => 'USD',
                'submitted_at' => $submitted === null ? null : $this->at($submitted),
                'approved_at' => $approved === null ? null : $this->at($approved),
                'approved_by' => $approved === null || $approverPool === [] ? null : $this->faker->randomElement($approverPool),
                'receipt_path' => null,
                'notes' => $this->faker->boolean(30) ? $this->faker->sentence() : null,
                'created_at' => $this->at($created),
                'updated_at' => $this->at($approved ?? $submitted ?? $created),
            ];
        }
    }

    /**
     * One of the items, drawn exactly as faker's randomElement() draws it (one mt_rand over the
     * indexes), so the seeded rows are unchanged, but typed.
     *
     * @template T
     *
     * @param  array<T>  $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        if ($items === []) {
            throw new LogicException('Nothing to pick from.');
        }

        return $items[array_keys($items)[$this->faker->numberBetween(0, count($items) - 1)]];
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $weights
     * @return TKey
     */
    private function weighted(array $weights): int|string
    {
        $draw = $this->faker->numberBetween(1, array_sum($weights));

        foreach ($weights as $value => $weight) {
            if (($draw -= $weight) <= 0) {
                return $value;
            }
        }

        throw new LogicException('No positive weight to draw from.');
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function at(CarbonImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s');
    }
}
