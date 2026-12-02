<?php

use Illuminate\Support\Facades\DB;

// SQLite does not index a foreign key by itself. These are the reads the showcase makes by an
// unindexed child key, which grow with the data: a plan that scans the table fails here.

it('reads a child table by its key through an index', function (string $table, string $where) {
    $plan = collect(DB::select("explain query plan select * from {$table} where {$where}"))->pluck('detail')->implode(' ');

    expect($plan)->toContain('USING')->and($plan)->toContain('INDEX');
})->with([
    'timesheets by employee' => ['hr_timesheets', 'employee_id = 1'],
    'timesheets by project' => ['hr_timesheets', 'project_id = 1'],
    'timesheets sorted by date' => ['hr_timesheets', '1 = 1 order by date'],
    'expense lines by expense' => ['hr_expense_lines', 'expense_id = 1'],
    'payments by order' => ['shop_payments', 'order_id = 1'],
    'categories of a product' => ['shop_product_category_product', 'product_id = 1'],
    'products of a category' => ['shop_product_category_product', 'product_category_id = 1'],
]);
