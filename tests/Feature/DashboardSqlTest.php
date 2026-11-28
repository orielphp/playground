<?php

use Illuminate\Database\Events\QueryExecuted;

// The dashboards' month and conditional sums run where PostgreSQL and SQL Server accept them too:
// neither groups by a select alias (SQL Server refuses one) nor sums a bare comparison (PostgreSQL refuses sum(boolean)).
it('groups the dashboards\' months by the expression and sums no bare comparison', function () {
    $sql = array_map(fn (QueryExecuted $query): string => $query->sql, queriesDuring(function (): void {
        shopPartialProps('/shop', array_map(fn (int $index): string => "regions.widgets-footer-{$index}", range(0, 7)));
        shopPartialProps('/hr', array_map(fn (int $index): string => "regions.widgets-header-{$index}", range(0, 4)));
    }));
    $monthly = array_values(array_filter($sql, fn (string $query): bool => str_contains($query, ' as month')));

    expect($monthly)->toHaveCount(5)
        ->and(array_filter($monthly, fn (string $query): bool => ! str_ends_with($query, "group by strftime('%Y-%m', created_at)")))->toBe([])
        ->and(preg_grep('/sum\((?!case when)[^()]*[=<>]/', $sql))->toBe([]);
});
