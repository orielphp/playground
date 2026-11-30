<?php

// The showcase's lists offer v5's page sizes, as the demo's do; only the users page carries the
// application wide configureUsing() set (ADR-0013 demo).
it('gives every showcase list v5\'s page sizes 5, 10, 25 and 50', function (string $url) {
    expect(tableProps(shopProps($url)['envelope']['schema'])['pagination'])
        ->pageOptions->toBe([5, 10, 25, 50])
        ->perPage->toBe(10);
})->with([
    '/shop/products', '/shop/orders', '/shop/customers', '/shop/brands', '/shop/categories',
    '/hr/employees', '/hr/departments', '/hr/leave-requests', '/hr/expenses',
    '/projects', '/tasks', '/timesheets',
    '/blog/posts', '/blog/categories', '/blog/authors',
]);

it('keeps the configureUsing() page sizes on the users page alone', function () {
    expect(usersTableProps()['pagination']['pageOptions'])->toBe([10, 25, 100])
        ->and(tableProps(shopProps('/oriel-projects')['envelope']['schema'])['pagination']['pageOptions'])->toBe([5, 10, 25, 50]);
});
