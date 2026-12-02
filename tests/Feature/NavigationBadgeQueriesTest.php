<?php

use App\Models\User;
use App\Support\DemoNotifiable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Oriel\Oriel\Notifications\Notification;

// What the sidebar's badges and the bell cost every request: each figure counted once, each count
// served by an index, and nothing kept past the request that read it.

/** @return list<QueryExecuted> */
function navigationQueries(): array
{
    return queriesDuring(fn () => test()->get('/')->assertOk());
}

it('counts the unread notifications once and looks the demo account up once a request', function () {
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL]);
    Notification::make()->title('One')->sendToDatabase($demo);

    $queries = navigationQueries();

    expect(queriesOn($queries, 'notifications'))->toHaveCount(1)
        ->and(array_filter(queriesOn($queries, 'users'), fn (string $sql): bool => str_contains($sql, '"email" = ?')))->toHaveCount(1);
});

it('counts no table twice for the badges', function () {
    User::factory()->create(['email' => DemoNotifiable::EMAIL]);

    $counted = array_map(
        fn (QueryExecuted $query): string => preg_match('/from "(\w+)"/', $query->sql, $match) ? $match[1] : $query->sql,
        array_values(array_filter(navigationQueries(), fn (QueryExecuted $query): bool => str_starts_with($query->sql, 'select count(*)'))),
    );

    // The positive control: the badges are counted at all.
    expect($counted)->toContain('notifications', 'shop_orders', 'hr_expenses', 'hr_leave_requests', 'hr_projects', 'hr_tasks', 'shop_products', 'users')
        ->and(array_count_values($counted))->each->toBe(1);
});

it('reads each badge count through an index, the low stock comparison of two columns aside', function () {
    User::factory()->create(['email' => DemoNotifiable::EMAIL]);

    $plans = [];
    foreach (navigationQueries() as $query) {
        if (str_starts_with($query->sql, 'select count(*)') && ! str_contains($query->sql, '"qty" < "security_stock"')) {
            $plans[$query->sql] = implode(' / ', array_column(DB::select('explain query plan '.$query->sql, $query->bindings), 'detail'));
        }
    }

    expect($plans)->toHaveCount(7)
        ->each->toMatch('/USING (COVERING )?INDEX/');
});

it('counts the unread notifications afresh on the next request after a mark read', function () {
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL]);
    Notification::make()->title('One')->sendToDatabase($demo);
    Notification::make()->title('Two')->sendToDatabase($demo);

    $unread = fn (): array => [notificationBadgeProps()['unreadNotifications'], notificationBadgeProps()['unreadNotifications']];

    expect($unread())->toBe([2, 2]);

    $this->post('/oriel-notifications/read', ['mode' => 'explicit', 'records' => [$demo->notifications()->where('data->title', 'One')->sole()->getKey()]])
        ->assertRedirect();

    expect($unread())->toBe([1, 1]);
});

/** @return array<string, mixed> */
function notificationBadgeProps(): array
{
    return test()->get('/oriel-notifications')->assertOk()->viewData('page')['props'];
}

it('looks the demo account up once on the reader, where the unread count and the table both scope to it', function () {
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL]);
    Notification::make()->title('One')->sendToDatabase($demo);

    $queries = queriesDuring(fn () => test()->get('/oriel-notifications')->assertOk());

    // The positive control: the reader drew the unread count it scoped to the account.
    expect(notificationBadgeProps()['unreadNotifications'])->toBe(1)
        ->and(array_filter(queriesOn($queries, 'users'), fn (string $sql): bool => str_contains($sql, '"email" = ?')))->toHaveCount(1);
});
