<?php

use App\Models\Blog\Post;
use App\Models\Shop\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\BlogSeeder;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Every seeded row with its date columns dropped and any date inside a value (a plan's JSON) masked,
 * keyed by table.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function seededRowsWithoutDates(): array
{
    $tables = [
        'shop_brands' => 'id', 'shop_product_categories' => 'id', 'shop_products' => 'id', 'shop_product_category_product' => 'id',
        'shop_customers' => 'id', 'shop_addresses' => 'id', 'shop_addressables' => 'address_id', 'shop_orders' => 'id',
        'shop_order_items' => 'id', 'shop_order_addresses' => 'id', 'shop_payments' => 'id', 'comments' => 'id',
        'hr_departments' => 'id', 'hr_employees' => 'id', 'hr_leave_requests' => 'id',
        'hr_projects' => 'id', 'hr_tasks' => 'id', 'hr_timesheets' => 'id', 'hr_expenses' => 'id', 'hr_expense_lines' => 'id',
        'blog_post_categories' => 'id', 'blog_authors' => 'id', 'blog_posts' => 'id',
    ];
    $snapshot = [];

    foreach ($tables as $table => $key) {
        $dates = array_column(array_filter(Schema::getColumns($table), fn (array $column): bool => in_array($column['type_name'], ['date', 'datetime', 'timestamp', 'time'], true)), 'name');
        $snapshot[$table] = DB::table($table)->orderBy($key)->get()->map(fn (object $row): array => array_map(
            fn (mixed $value): mixed => is_string($value) ? preg_replace('/\d{4}-\d{2}-\d{2}/', 'date', $value) : $value,
            array_diff_key((array) $row, array_flip($dates)),
        ))->all();
    }

    // HR and Projects date every row a whole day offset from today; a timesheet alone moves off a weekend, and which days those are follows the calendar.
    $today = CarbonImmutable::today();

    foreach (['hr_departments', 'hr_employees', 'hr_leave_requests', 'hr_projects', 'hr_tasks', 'hr_expenses', 'hr_expense_lines'] as $table) {
        $dates = array_column(array_filter(Schema::getColumns($table), fn (array $column): bool => in_array($column['type_name'], ['date', 'datetime', 'timestamp'], true)), 'name');
        $snapshot["{$table} day offsets"] = DB::table($table)->orderBy('id')->get($dates)->map(fn (object $row): array => array_map(
            fn (?string $value): ?int => $value === null ? null : (int) $today->diffInDays(CarbonImmutable::parse($value)->startOfDay(), false),
            (array) $row,
        ))->all();
    }

    // The Shop's product reviews and the Blog's post comments share a table.
    $comments = collect($snapshot['comments']);
    $snapshot['comments'] = $comments->where('commentable_type', '!=', Post::class)->values()->all();
    $snapshot['blog_comments'] = $comments->where('commentable_type', Post::class)->values()->all();

    return $snapshot;
}

/**
 * Seeds the showcase under a frozen clock into a fresh database of its own, and reads it back.
 *
 * @param  (callable(): array<string, list<array<string, mixed>>>)|null  $read
 * @return array<string, list<array<string, mixed>>>
 */
function seedShowcaseAt(string $now, ?callable $read = null): array
{
    $path = tempnam(sys_get_temp_dir(), 'clock-twin-');
    config(['database.connections.clock_twin' => [...config('database.connections.sqlite'), 'database' => $path]]);

    try {
        Artisan::call('migrate', ['--database' => 'clock_twin', '--force' => true]);
        DB::setDefaultConnection('clock_twin');
        Storage::fake('public');
        test()->travelTo(CarbonImmutable::parse($now));
        test()->seed([ShopSeeder::class, HrSeeder::class, HrProjectsSeeder::class, BlogSeeder::class]);

        return ($read ?? seededRowsWithoutDates(...))();
    } finally {
        DB::setDefaultConnection('sqlite');
        DB::purge('clock_twin');
        unlink($path);
    }
}

/** @param  array<string, list<array<string, mixed>>>  $snapshot */
function tablesThatDiffer(array $snapshot, array $other): array
{
    return array_keys(array_filter($snapshot, fn (array $rows, string $table): bool => $other[$table] !== $rows, ARRAY_FILTER_USE_BOTH));
}

it('seeds the same records on a weekday morning and on a weekend night', function () {
    $weekdayMorning = seedShowcaseAt('2026-11-04 08:30:00');
    $weekendNight = seedShowcaseAt('2026-11-22 23:30:00');

    expect(CarbonImmutable::parse('2026-11-04')->isWeekday())->toBeTrue()
        ->and(CarbonImmutable::parse('2026-11-22')->isWeekend())->toBeTrue()
        ->and(array_sum(array_map('count', $weekendNight)))->toBeGreaterThan(10000)
        ->and(tablesThatDiffer($weekdayMorning, $weekendNight))->toBe([]);
});

/**
 * Seeds the showcase at `$now` and reads the given tables back, each date as its distance from now in
 * seconds, so a seeder whose every date is an offset from now reads the same at any clock.
 *
 * @param  list<string>  $tables
 * @param  class-string  $commentable  whose comments to read
 * @return array<string, list<array<string, mixed>>>
 */
function seededRowsByAge(string $now, array $tables, string $commentable): array
{
    return seedShowcaseAt($now, fn (): array => collect([...$tables, 'comments'])
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->when($table === 'comments', fn ($query) => $query->where('commentable_type', $commentable))->orderBy('id')->get()->map(fn (object $row): array => array_map(
            fn (mixed $value): mixed => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 ? CarbonImmutable::parse($value)->diffInSeconds(CarbonImmutable::parse($now), false) : $value,
            (array) $row,
        ))->all()])
        ->all());
}

it('seeds the same Shop records, dates included, on the 4th and on the 31st of a month', function () {
    $tables = ['shop_brands', 'shop_product_categories', 'shop_products', 'shop_customers', 'shop_addresses', 'shop_orders', 'shop_order_items', 'shop_payments'];
    $early = seededRowsByAge('2026-10-04 14:00:00', $tables, Product::class);
    $late = seededRowsByAge('2026-10-31 14:00:00', $tables, Product::class);

    expect(array_sum(array_map('count', $late)))->toBeGreaterThan(5000)
        ->and(tablesThatDiffer($early, $late))->toBe([]);
});

it('seeds the same Blog records, dates included, on the 4th and on the 31st of a month', function () {
    $tables = ['blog_post_categories', 'blog_authors', 'blog_posts'];
    $early = seededRowsByAge('2026-10-04 14:00:00', $tables, Post::class);
    $late = seededRowsByAge('2026-10-31 14:00:00', $tables, Post::class);

    expect(array_sum(array_map('count', $late)))->toBeGreaterThan(500)
        ->and(tablesThatDiffer($early, $late))->toBe([]);
});

it('seeds the same HR, Projects and Blog records in another month', function (string $now) {
    $november = seedShowcaseAt('2026-11-04 08:30:00');
    $other = seedShowcaseAt($now);

    // The Shop weights its orders by calendar month (the November peak), so which month it is moves an
    // order's age, and with it its status, its customer and the reviews its buyers write.
    expect(tablesThatDiffer($november, $other))->toBe(['shop_orders', 'shop_order_items', 'shop_order_addresses', 'shop_payments', 'comments']);
})->with([
    'a leap day at its last second' => '2028-02-29 23:59:59',
    'a month end two years after a leap day' => '2028-03-31 23:59:59',
]);
