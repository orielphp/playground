<?php

namespace App\Support;

use App\Models\User;
use RuntimeException;

/**
 * THE DEMO SHORTCUT, IN ONE PLACE (ADR-0035 amendment, DB3).
 *
 * This playground has no login, deliberately: every Oriel page is reachable
 * anonymously so the browser suite can drive them without an auth dance. A
 * notifications reader needs a notifiable anyway, so the demo pins one.
 *
 * A real application does NOT do this. It resolves `auth()->user()`, and the
 * reader query is scoped to that user. The scoping is not cosmetic: the
 * `notifications` table holds every notifiable's rows in one place, so a reader
 * that queries the table instead of the relation shows one person another
 * person's notifications. That is the single most important line in
 * `docs/07-notifications.md`, and this class exists so the shortcut is one
 * obvious, greppable place rather than a habit spread across a page, a seeder,
 * and three routes.
 */
final class DemoNotifiable
{
    /** The seeded account the demo pretends is signed in (see UserSeeder). */
    public const string EMAIL = 'ada@example.com';

    /**
     * The stand-in for `auth()->user()`, or null on a database with no users at
     * all. Nullable rather than throwing, because the unread count is shared on
     * EVERY response: a freshly migrated database, and every feature test that
     * creates no user, must still render a page rather than a 500.
     *
     * Falls back to the oldest user so the demo works on a database seeded some
     * other way.
     */
    public static function current(): ?User
    {
        return User::query()->firstWhere('email', self::EMAIL)
            ?? User::query()->oldest('id')->first();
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
