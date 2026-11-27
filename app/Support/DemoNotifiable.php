<?php

namespace App\Support;

use App\Models\User;
use RuntimeException;

/**
 * The demo shortcut, in one place. This playground has no login, so every Oriel page is reachable
 * anonymously for the browser suite, and the notifications reader pins a notifiable instead.
 *
 * A real application resolves `auth()->user()` and scopes the reader to that user. The scoping
 * matters: the `notifications` table holds every notifiable's rows, so a reader querying the table
 * instead of the relation shows one person another's notifications (the key line of
 * `docs/notifications/database.mdx`). This class keeps the shortcut greppable in one place.
 */
final class DemoNotifiable
{
    /** The seeded account the demo pretends is signed in (see UserSeeder). */
    public const string EMAIL = 'ada@example.com';

    /**
     * The stand-in for `auth()->user()`, or null with no users at all. Nullable because the unread
     * count is shared on every response, so a fresh database and every feature test that creates
     * no user must still render. Falls back to the oldest user for a database seeded some other
     * way. Looked up once a request: the sidebar badge and the bell both read it.
     */
    public static function current(): ?User
    {
        return RequestMemo::remember(self::class, fn (): ?User => User::query()->firstWhere('email', self::EMAIL)
            ?? User::query()->oldest('id')->first());
    }

    /**
     * The same account where the caller genuinely cannot proceed without one
     * (the seeder). Loud, because an unscoped or misdirected write into a shared
     * notifications table is the failure this class exists to prevent.
     */
    public static function currentOrFail(): User
    {
        return self::current() ?? throw new RuntimeException(
            'The notifications demo needs a user to stand in for auth()->user(). Run `php artisan db:seed`.'
        );
    }
}
