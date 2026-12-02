<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Table;

// P1-07: a list page's header stats read the page's own table through getFilteredTableQuery(), so
// the table is built once per request however many stats ask, where each page used to build it a
// second time for them.

afterEach(fn () => Table::flushConfiguration());

it('builds the list table once for the page and its stats', function (string $url): void {
    $built = 0;
    Table::configureUsing(function () use (&$built): void {
        $built++;
    });

    expect(findFirstNodeOfType(shopPartialProps($url, ['envelope'])['envelope']['schema'], 'grid')['children'])->not->toBeEmpty()
        ->and($built)->toBe(1);
})->with([
    'projects' => '/oriel-projects',
    'hr expenses' => '/hr/expenses',
    'hr employees' => '/hr/employees',
    'timesheets' => '/timesheets',
    'hr projects' => '/projects',
    'products' => '/shop/products',
    'orders' => '/shop/orders',
]);
