<?php

namespace Database\Seeders;

use App\Enums\HR\EmploymentType;
use App\Enums\HR\LeaveStatus;
use App\Enums\HR\LeaveType;
use Carbon\CarbonImmutable;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The HR domain's demo data: 10 departments, 106 employees and 500 leave requests, as the Filament
 * demo seeds them, with hand placed rows the screens and their tests point at by id.
 *
 * Deterministic in the manner of ShopSeeder: one seeded faker, every id written, every date an
 * offset from now(), bulk inserts. Run before HrProjectsSeeder, which reads the employees.
 *
 * The rules the demo breaks and this seeder holds: a part timer earns a part time salary, nobody
 * approves their own leave, a request's days are the span the leave form computes (end minus start
 * plus one, a half day only on a single day with its times), its status fits its dates (taken only
 * once over, pending only ahead), it is asked for after the hire and reviewed before it starts, and
 * exactly the planted departments are over their headcount limit.
 */
class HrSeeder extends Seeder
{
    /** Departments whose employees outnumber their headcount limit: the red rows. */
    public const array OVER_HEADCOUNT = [3, 8];

    public const int INACTIVE_DEPARTMENT = 10;

    /** The demo's salary anomalies for the hire date against salary chart: [months of 30 days ago, salary]. */
    public const array SALARY_ANOMALIES = [101 => [4, 168000], 102 => [8, 158000], 103 => [48, 45000], 104 => [36, 42000], 105 => [2, 41000], 106 => [24, 170000]];

    public const int DELETED_EMPLOYEE = 100;

    public const int EMPLOYEES = 100;

    public const int LEAVE_REQUESTS = 500;

    /** [name, colour, children as [name, colour]] */
    private const array DEPARTMENTS = [
        ['Engineering', '#3b82f6', [['Frontend', '#60a5fa'], ['Backend', '#2563eb']]],
        ['Operations', '#f59e0b', [['DevOps', '#fbbf24']]],
        ['Product', '#8b5cf6', [['QA', '#a78bfa']]],
        ['Marketing', '#ec4899', [['Content', '#f472b6'], ['SEO', '#db2777']]],
    ];

    /** Department id to its share of the employees. */
    private const array DEPARTMENT_WEIGHTS = [1 => 6, 2 => 14, 3 => 18, 4 => 6, 5 => 8, 6 => 8, 7 => 8, 8 => 10, 9 => 12, 10 => 6];

    private const array SKILLS = ['PHP', 'Laravel', 'JavaScript', 'TypeScript', 'React', 'Vue.js', 'Python', 'SQL', 'Docker', 'AWS'];

    private Generator $faker;

    private CarbonImmutable $now;

    private CarbonImmutable $today;

    /** @var array<int, array{hired: CarbonImmutable, active: bool}> */
    private array $employees = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $rows = [];

    public function run(): void
    {
        // As ShopSeeder: a stray Faker\Generator calls mt_srand() when freed, so free any now.
        gc_collect_cycles();
        $this->faker = FakerFactory::create('en_US');
        $this->faker->seed(2026);
        $this->now = CarbonImmutable::now()->startOfSecond();
        $this->today = $this->now->startOfDay();
        $this->rows = [];
        $this->employees = [];

        $this->departments();
        $this->staff();
        $this->leaveRequests();

        DB::transaction(function (): void {
            foreach (['hr_departments', 'hr_employees', 'hr_leave_requests'] as $table) {
                foreach (array_chunk($this->rows[$table], 500) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
        });
    }

    private function departments(): void
    {
        $id = 0;
        $at = $this->at($this->now->subDays(6 * 365));

        foreach (self::DEPARTMENTS as [$name, $color, $children]) {
            $parent = ++$id;
            $this->rows['hr_departments'][] = $this->department($parent, $name, $color, null, $at);

            foreach ($children as [$childName, $childColor]) {
                $this->rows['hr_departments'][] = $this->department(++$id, $childName, $childColor, $parent, $at);
            }
        }
    }

    /** @return array<string, mixed> */
    private function department(int $id, string $name, string $color, ?int $parent, string $at): array
    {
        return [
            'id' => $id,
            'parent_id' => $parent,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $this->faker->sentence(),
            'budget' => $this->money($this->faker->numberBetween(50, 500) * 100_000),
            // Set from the seeded headcount once the employees are placed.
            'headcount_limit' => 0,
            'color' => $color,
            'is_active' => $id !== self::INACTIVE_DEPARTMENT,
            'created_at' => $at,
            'updated_at' => $at,
        ];
    }

    private function staff(): void
    {
        foreach (range(1, self::EMPLOYEES) as $id) {
            $type = $this->weighted([EmploymentType::FullTime->value => 60, EmploymentType::PartTime->value => 15, EmploymentType::Contractor->value => 20, EmploymentType::Intern->value => 5]);
            $hired = $this->today->subDays($this->faker->numberBetween(0, 5 * 365));
            $active = $id !== self::DELETED_EMPLOYEE && $this->faker->boolean(90);
            $this->employee($id, EmploymentType::from($type), $hired, null, $active);
        }

        foreach (self::SALARY_ANOMALIES as $id => [$monthsAgo, $salary]) {
            $this->employee($id, EmploymentType::FullTime, $this->today->subDays(30 * $monthsAgo), $salary * 100, true);
        }

        $headcount = array_count_values(array_map(fn (array $row): int => Arr::integer($row, 'department_id'), array_filter($this->rows['hr_employees'], fn (array $row): bool => $row['deleted_at'] === null)));

        foreach ($this->rows['hr_departments'] as &$department) {
            $count = $headcount[Arr::integer($department, 'id')] ?? 0;
            $department['headcount_limit'] = in_array($department['id'], self::OVER_HEADCOUNT, true)
                ? max(1, $count - $this->faker->numberBetween(1, 3))
                : $count + $this->faker->numberBetween(0, 5);
        }
    }

    private function employee(int $id, EmploymentType $type, CarbonImmutable $hired, ?int $salary, bool $active): void
    {
        $name = $this->faker->name();
        $years = $hired->diffInDays($this->today) / 365;
        // The demo's curve: about 2K a year more for recent hires, within -35% and +40%.
        $salary ??= match ($type) {
            EmploymentType::FullTime => (int) round((78000 + (5 - $years) * 2000) * $this->faker->numberBetween(65, 140)),
            EmploymentType::PartTime => (int) round((78000 + (5 - $years) * 2000) * $this->faker->numberBetween(65, 140) / 2),
            default => null,
        };
        $hourly = match ($type) {
            EmploymentType::Contractor => $this->faker->numberBetween(50, 200) * 100,
            EmploymentType::Intern => $this->faker->numberBetween(15, 30) * 100,
            default => null,
        };
        $age = $type === EmploymentType::Intern ? $this->faker->numberBetween(19, 23) : $this->faker->numberBetween(22, 55);
        $at = $this->at($hired->setTime(9, 0));
        $deleted = $id === self::DELETED_EMPLOYEE;

        $this->employees[$id] = ['hired' => $hired, 'active' => $active];
        $this->rows['hr_employees'][] = [
            'id' => $id,
            'department_id' => $this->weighted(self::DEPARTMENT_WEIGHTS),
            'name' => $name,
            'email' => Str::slug($name, '.').'.'.$id.'@example.com',
            // 555-0100 to 555-0199 are reserved for fiction.
            'phone' => '(202) 555-01'.$this->faker->numberBetween(10, 99),
            // A quarter day a year keeps the age at hire whole while the date stays a day offset from today.
            'date_of_birth' => $hired->subDays((int) round(365.25 * $age) + $this->faker->numberBetween(0, 364))->toDateString(),
            'hire_date' => $hired->toDateString(),
            'job_title' => $this->faker->jobTitle(),
            'employment_type' => $type->value,
            'salary' => $salary === null ? null : $this->money($salary),
            'hourly_rate' => $hourly === null ? null : $this->money($hourly),
            'team_color' => $this->faker->hexColor(),
            'skills' => json_encode($this->faker->randomElements(self::SKILLS, $this->faker->numberBetween(2, 6))),
            'metadata' => json_encode([
                'certification' => $this->faker->randomElement(['AWS Certified', 'PMP', 'Scrum Master', 'None']),
                'office' => $this->faker->randomElement(['New York', 'San Francisco', 'London', 'Remote']),
            ]),
            'is_active' => $active,
            'created_at' => $at,
            'updated_at' => $deleted ? $this->at($this->now->subDays(61)) : $at,
            'deleted_at' => $deleted ? $this->at($this->now->subDays(61)) : null,
        ];
    }

    private function leaveRequests(): void
    {
        $staff = array_keys(array_filter($this->employees, fn (array $employee, int $id): bool => $id !== self::DELETED_EMPLOYEE, ARRAY_FILTER_USE_BOTH));
        $active = array_keys(array_filter($this->employees, fn (array $employee): bool => $employee['active']));

        for ($id = 1; $id <= self::LEAVE_REQUESTS; $id++) {
            // A request comes a month after the hire at the earliest; a leaver's requests all lie behind.
            do {
                $employee = $this->pick($staff);
                $from = max($this->employees[$employee]['hired']->addDays(30), $this->today->subDays(730));
                $until = $this->employees[$employee]['active'] ? $this->today->addDays(91) : $this->today->subDays(30);
            } while ($from->gt($until));

            $start = $from->addDays($this->faker->numberBetween(0, (int) $from->diffInDays($until)));
            $days = $this->pick([0.5, 1, 1, 1, 2, 2, 3, 5, 5, 10]);
            $half = $days === 0.5;
            $end = $half ? $start : $start->addDays((int) $days - 1);

            $status = LeaveStatus::from($this->weighted(match (true) {
                $end->lt($this->today) => [LeaveStatus::Taken->value => 75, LeaveStatus::Rejected->value => 12, LeaveStatus::Cancelled->value => 13],
                $start->gt($this->today) => [LeaveStatus::Pending->value => 45, LeaveStatus::Approved->value => 35, LeaveStatus::Rejected->value => 10, LeaveStatus::Cancelled->value => 10],
                default => [LeaveStatus::Approved->value => 1],
            }));

            $created = $start->setTime(9, 0)->subDays($this->faker->numberBetween(3, 30));
            $created = min(max(min($created, $this->today->subHours($this->faker->numberBetween(1, 72))), $this->employees[$employee]['hired']->setTime(9, 0)), $this->now);
            $reviewed = in_array($status, [LeaveStatus::Approved, LeaveStatus::Taken, LeaveStatus::Rejected], true)
                ? min($created->addHours($this->faker->numberBetween(1, 48)), $this->now)
                : null;
            $approver = $reviewed !== null || ($status === LeaveStatus::Pending && $this->faker->boolean(40))
                ? $this->approver($active, $employee, $created)
                : null;

            $this->rows['hr_leave_requests'][] = [
                'id' => $id,
                'employee_id' => $employee,
                'approver_id' => $approver,
                'type' => $this->weighted([LeaveType::Annual->value => 40, LeaveType::Sick->value => 25, LeaveType::Personal->value => 18, LeaveType::Unpaid->value => 10, LeaveType::Parental->value => 7]),
                'status' => $status->value,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'start_time' => $half ? '09:00:00' : null,
                'end_time' => $half ? '13:00:00' : null,
                'days_requested' => number_format($days, 1, '.', ''),
                'reason' => $this->faker->sentence(),
                'reviewer_notes' => $status === LeaveStatus::Rejected || ($reviewed !== null && $this->faker->boolean(50)) ? $this->faker->sentence() : null,
                'reviewed_at' => $reviewed === null ? null : $this->at($reviewed),
                'created_at' => $this->at($created),
                'updated_at' => $this->at($reviewed ?? $created),
            ];
        }
    }

    /**
     * An active colleague already hired when the request was made, never the requester.
     *
     * @param  list<int>  $active
     */
    private function approver(array $active, int $employee, CarbonImmutable $at): ?int
    {
        $candidates = array_values(array_filter($active, fn (int $id): bool => $id !== $employee && $this->employees[$id]['hired']->lte($at)));

        return $candidates === [] ? null : $this->pick($candidates);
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
