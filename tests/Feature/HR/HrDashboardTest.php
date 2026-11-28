<?php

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
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;

// The demo's HR dashboard at the envelope layer: the five widgets lazy in one header band, each
// one's figures over a small known staff under a frozen clock, its place in the sidebar and its gate.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 10:00:00'));
});

/**
 * Each widget's figures by its title once the band has loaded: a stat's value, description, icon
 * and colour, a chart's type, labels and series.
 *
 * @return array<string, mixed>
 */
function hrDashboard(): array
{
    $widgets = [];
    $walk = function (array $node) use (&$walk, &$widgets): void {
        $props = $node['props'] ?? [];

        match ($node['type'] ?? null) {
            'stat' => $widgets[$props['label']] = [$props['value'], $props['description'], $props['descriptionIcon'], $props['descriptionColor'] ?? null, $props['color'] ?? null],
            'chart' => $widgets[$props['heading']] = [$props['type'], $props['labels'] ?? [], array_map(fn (array $series): array => [$series['label'], $series['data']], $props['datasets'])],
            default => null,
        };

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            array_map($walk, $children);
        }
    };
    array_map($walk, shopHeaderWidgets('/hr'));

    return $widgets;
}

function seedHrDashboard(): void
{
    $engineering = Department::factory()->create(['name' => 'Engineering', 'headcount_limit' => 10, 'is_active' => true]);
    $closed = Department::factory()->create(['name' => 'Closed', 'headcount_limit' => 50, 'is_active' => false]);
    $staff = fn (array $attributes): Employee => Employee::factory()->create(['department_id' => $engineering->id, ...$attributes]);

    $ada = $staff(['hire_date' => '2024-11-18', 'employment_type' => EmploymentType::FullTime]);
    $grace = $staff(['hire_date' => '2025-11-18', 'employment_type' => EmploymentType::FullTime]);
    $staff(['hire_date' => '2023-11-18', 'employment_type' => EmploymentType::Contractor, 'salary' => null, 'hourly_rate' => 90]);
    $staff(['department_id' => $closed->id, 'is_active' => false]);
    $staff(['is_active' => false])->delete();

    LeaveRequest::factory()->create(['employee_id' => $ada->id, 'status' => LeaveStatus::Approved, 'start_date' => '2026-03-02', 'end_date' => '2026-03-04', 'days_requested' => 3]);
    LeaveRequest::factory()->create(['employee_id' => $grace->id, 'status' => LeaveStatus::Taken, 'start_date' => '2026-05-04', 'end_date' => '2026-05-05', 'days_requested' => 2]);
    LeaveRequest::factory()->create(['employee_id' => $grace->id, 'status' => LeaveStatus::Pending, 'start_date' => '2026-12-01', 'end_date' => '2026-12-01', 'days_requested' => 1]);

    $apollo = Project::factory()->create(['department_id' => $engineering->id, 'name' => 'Apollo guidance computer rewrite', 'status' => ProjectStatus::Active, 'budget' => 1000, 'spent' => 500, 'start_date' => '2026-11-08', 'end_date' => '2026-11-28']);
    Project::factory()->create(['department_id' => $engineering->id, 'name' => 'Shelved', 'status' => ProjectStatus::OnHold, 'budget' => 9999]);

    Timesheet::factory()->create(['employee_id' => $ada->id, 'project_id' => $apollo->id, 'date' => '2026-11-17', 'hours' => 30, 'is_billable' => true]);
    Timesheet::factory()->create(['employee_id' => $grace->id, 'project_id' => $apollo->id, 'date' => '2026-11-18', 'hours' => 10, 'is_billable' => true]);
    Timesheet::factory()->create(['employee_id' => $grace->id, 'project_id' => $apollo->id, 'date' => '2026-11-18', 'hours' => 8, 'is_billable' => false]);

    Expense::factory()->create(['employee_id' => $ada->id, 'status' => ExpenseStatus::Reimbursed, 'total_amount' => 200, 'created_at' => '2026-10-05 09:00:00']);
    Expense::factory()->create(['employee_id' => $ada->id, 'status' => ExpenseStatus::Approved, 'total_amount' => 300, 'created_at' => '2026-11-02 09:00:00']);
    Expense::factory()->create(['employee_id' => $ada->id, 'status' => ExpenseStatus::Submitted, 'total_amount' => 999, 'created_at' => '2026-11-03 09:00:00']);
}

it('draws the workforce stats over the active staff, turnover over everyone hired, and capacity under the active departments\' limits', function () {
    seedHrDashboard();

    expect(array_intersect_key(hrDashboard(), array_flip(['Avg Tenure', 'Turnover Rate', 'Open Capacity', 'Contractor Ratio'])))->toBe([
        'Avg Tenure' => ['2 yrs', '3 active employees', 'clock', null, 'primary'],
        'Turnover Rate' => ['40%', '2 departed of 5', 'log-out', null, 'danger'],
        'Open Capacity' => ['7', 'Limit: 10, filled: 3', 'user-plus', null, 'success'],
        'Contractor Ratio' => ['33.3%', '1 contractors', 'briefcase', null, 'info'],
    ]);
});

it('colours a turnover of 20% or less warning, as the demo does, and a full house\'s open capacity gray', function () {
    $department = Department::factory()->create(['headcount_limit' => 1, 'is_active' => true]);
    Employee::factory()->count(4)->create(['department_id' => $department->id]);
    Employee::factory()->create(['department_id' => $department->id, 'is_active' => false]);

    expect(hrDashboard()['Turnover Rate'])->toBe(['20%', '1 departed of 5', 'log-out', null, 'warning'])
        ->and(hrDashboard()['Open Capacity'])->toBe(['0', 'Limit: 1, filled: 4', 'user-plus', null, 'gray']);
});

it('draws the four charts over the year\'s leave, the active projects, the last twelve weeks and the last twelve months', function () {
    seedHrDashboard();
    $widgets = hrDashboard();

    expect($widgets['Department Leave Load'])->toBe(['bar', ['Engineering'], [['Leave Days', [5]]]])
        ->and($widgets['Project Health'])->toBe(['bar', ['Apollo guidance comp...'], [['Budget Used %', [50]], ['Timeline Elapsed %', [52.1]]]])
        ->and($widgets['Utilization Rate'][0])->toBe('line')
        ->and($widgets['Utilization Rate'][1])->toHaveCount(12)
        ->and(end($widgets['Utilization Rate'][1]))->toBe('Nov 16')
        ->and($widgets['Utilization Rate'][2][0][0])->toBe('Utilization %')
        ->and(end($widgets['Utilization Rate'][2][0][1]))->toBe(50)
        ->and($widgets['Utilization Rate'][2][1])->toBe(['Target (80%)', array_fill(0, 12, 80)])
        ->and($widgets['Budget Burn Rate'][1][0])->toBe('Dec 2025')
        ->and(array_slice($widgets['Budget Burn Rate'][2][0][1], -3))->toBe([0, 200, 500])
        ->and($widgets['Budget Burn Rate'][2][1])->toBe(['Total Budget', array_fill(0, 12, 1000)]);
});

it('draws the seeded utilisation\'s latest week from the seed, today\'s hours included, whatever the day', function (string $now) {
    $this->travelTo(CarbonImmutable::parse($now));
    $this->seed([HrSeeder::class, HrProjectsSeeder::class]);
    $series = hrDashboard()['Utilization Rate'][2][0][1];

    // As the demo seeds them: dated over the last 90 days up to today, so the week in progress counts today's.
    expect(Timesheet::query()->whereDate('date', today())->where('is_billable', true)->exists())->toBeTrue()
        ->and(Timesheet::query()->whereDate('date', '>', today())->exists())->toBeFalse()
        ->and(end($series))->toBeGreaterThan(0)
        ->and(array_filter($series))->toHaveCount(12);
})->with([
    'a Monday morning' => '2026-11-16 10:00:00',
    'a Thursday' => '2026-10-15 10:00:00',
    'a Sunday' => '2026-11-22 10:00:00',
]);

it('loads the five widgets after the page, in one header band two columns wide, with no filters form', function () {
    $props = shopProps('/hr');
    $band = findFirstNodeOfType($props['envelope']['schema'], 'grid');

    // The stats span the band, the charts two a row (the grid's default), each placeholder shaped as its widget.
    expect(array_column($band['children'], 'type'))->toBe(['region', 'region', 'region', 'region', 'region'])
        ->and(array_map(fn (array $region): string => $region['props']['skeleton']['shape'], $band['children']))->toBe(['grid', 'chart', 'chart', 'chart', 'chart'])
        ->and($band['children'][0]['props']['columnSpan'])->toBe(['default' => 'full'])
        ->and(findFirstNodeOfType($props['envelope']['schema'], 'form'))->toBeNull()
        ->and(findFirstNodeOfType($props['envelope']['schema'], 'heading')['props']['content'])->toBe('HR Dashboard');
});

it('runs no widget query on the first paint, and each once on the band\'s deferred request', function () {
    seedHrDashboard();
    $sql = fn (array $queries): array => array_map(fn (QueryExecuted $query): string => $query->sql, $queries);
    $onWidgetTables = fn (array $queries): array => array_merge(...array_map(fn (string $table): array => queriesOn($queries, $table), ['hr_employees', 'hr_departments', 'hr_leave_requests', 'hr_projects', 'hr_timesheets', 'hr_expenses']));

    $paint = queriesDuring(fn () => shopProps('/hr'));
    $band = queriesDuring(fn () => shopPartialProps('/hr', array_map(fn (int $index): string => "regions.widgets-header-{$index}", range(0, 4))));

    // The paint's only reads of those tables are the sidebar's badge counts. The band, each query once: the stats' four, one each for the leave and project charts, two each for the utilization and the burn rate.
    expect(array_intersect($sql($paint), $onWidgetTables($band)))->toBe([])
        ->and($onWidgetTables($band))->toHaveCount(10);
});

it('sits in the sidebar after the Shop Dashboard, as the demo places it', function () {
    $items = shopProps('/hr')['orielNavigation']['groups'][0]['items'];

    expect(array_slice(array_column($items, 'label'), 0, 4))->toBe(['Welcome', 'Team Dashboard', 'Shop Dashboard', 'HR Dashboard'])
        ->and($items[3])->toMatchArray(['url' => '/hr', 'icon' => 'briefcase']);
});

it('answers 403 for a reader refused viewAny on any model its widgets read, and hides its sidebar item', function (string $model) {
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && ($arguments[0] ?? null) === $model ? false : null);

    $this->get('/hr')->assertForbidden();
    $this->post('/hr/_oriel/reactive')->assertForbidden();

    expect(collect(json_decode(json_encode($this->get('/oriel-check')->viewData('page')['props']), true)['orielNavigation']['groups'][0]['items'])->pluck('label')->all())
        ->not->toContain('HR Dashboard');
})->with([Employee::class, Department::class, LeaveRequest::class, Project::class, Timesheet::class, Expense::class]);

it('sums the leave, timesheets and expenses in the database, hydrating none of their rows', function () {
    seedHrDashboard();
    $hydrated = [];
    Event::listen('eloquent.retrieved: *', function (string $event) use (&$hydrated): void {
        $hydrated[] = substr($event, strlen('eloquent.retrieved: '));
    });

    $widgets = hrDashboard();

    // The positive control: the figures are drawn.
    expect($widgets['Department Leave Load'][2][0][1])->toBe([5])
        ->and(array_intersect($hydrated, [LeaveRequest::class, Timesheet::class, Expense::class]))->toBe([]);
});
