<?php

declare(strict_types=1);

// A date filter's value comes from the query string, so a crafted one must draw no chip, not a 500.
// Each URL carries a real date beside it as the positive control that the chip draws at all.

/** @return list<string> the chip labels of one filter of the page's table */
function chipLabels(string $url, string $filter): array
{
    $table = findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'table')['props'];

    return array_column(collect($table['filters'])->firstWhere('name', $filter)['indicators'], 'label');
}

it('draws no chip for a date the query string made up, and draws one for a real date', function (string $path, string $filter, string $from, string $until, string $fromLabel): void {
    $crafted = chipLabels("{$path}?filter[{$filter}][{$from}]=not-a-date&filter[{$filter}][{$until}]=2030-12-31", $filter);
    $real = chipLabels("{$path}?filter[{$filter}][{$from}]=2020-01-02", $filter);

    expect($crafted)->toHaveCount(1)->and($crafted[0])->toEndWith('Dec 31, 2030')
        ->and($real)->toBe([$fromLabel.' Jan 2, 2020']);
})->with([
    'posts' => ['/blog/posts', 'published_at', 'published_from', 'published_until', 'Published from'],
    'orders' => ['/shop/orders', 'created_at', 'created_from', 'created_until', 'Order from'],
    'timesheets' => ['/timesheets', 'date_range', 'from', 'until', 'From'],
]);
