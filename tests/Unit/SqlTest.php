<?php

use App\Support\Sql;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

// The dashboards group by month on whatever database the application runs; the sqlite form runs in
// tests/Feature/Shop/ShopDashboardTest.php and HrDashboardTest.php.
it('reads a column\'s year and month in each connection\'s dialect', function (string $connection, string $sql) {
    expect(Sql::yearMonth(DB::connection($connection)->query(), 'created_at'))->toBe($sql);
})->with([
    'sqlite' => ['sqlite', "strftime('%Y-%m', created_at)"],
    'mysql' => ['mysql', "date_format(created_at, '%Y-%m')"],
    'mariadb' => ['mariadb', "date_format(created_at, '%Y-%m')"],
    'pgsql' => ['pgsql', "to_char(created_at, 'YYYY-MM')"],
    'sqlsrv' => ['sqlsrv', "format(created_at, 'yyyy-MM')"],
]);
