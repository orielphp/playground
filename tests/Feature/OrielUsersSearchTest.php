<?php

use App\Models\Team;
use App\Models\User;

/**
 * ADR-0051, the playground demo half: the users table (App\Resources\UserResource)
 * carries per-column search on name and email, an individual-only column (role),
 * and a table-level extra target with no column (team.name). This asserts the
 * SERVER's resolved rows for a given query string, per the rule 9 doctrine
 * (../oriel-playground/CLAUDE.md): the behaviour under test is what the server
 * does with `column_search[...]`/`search`, not only what the DOM shows.
 *
 * Reuses usersTableProps()/tableProps()/findNode() from OrielUsersTest.php: Pest
 * runs this suite in one process (`artisan test`, no --parallel), so a top-level
 * function declared in one Feature test file is already in scope for every other
 * one loaded in the same run. Redeclaring any of them here would be the redeclare
 * gotcha that has already bitten this repo once; this file deliberately declares
 * no seeding helper with a name any existing Feature test already uses.
 */
it('narrows the rows to a column_search[name] term', function () {
    User::factory()->create(['name' => 'Alice Amaro', 'email' => 'alice@example.com']);
    User::factory()->create(['name' => 'Bob Baxter', 'email' => 'bob@example.com']);

    expect(array_column(usersTableProps('?column_search[name]=Amaro')['rows'], 'name'))
        ->toBe(['Alice Amaro']);
});

// The staging that matters: "nova" is a substring of row 1's NAME and, wholly
// independently, of row 2's EMAIL. A "search all columns regardless of which key
// was asked for" bug would pull row 2 into a column_search[name] result too,
// because "nova" really does appear somewhere in that row. Scoping to the
// SEARCHED column is what a column_search[name] narrows on must prove, and the
// mirrored column_search[email] assertion is the same fixture's other half: it
// isolates on row 2 alone, showing the scoping holds in both directions.
it('scopes column_search[name] to the name column, not to a DIFFERENT row whose email happens to match the same term', function () {
    User::factory()->create(['name' => 'Nova Adams', 'email' => 'adams@example.com']);
    User::factory()->create(['name' => 'Priya Kapoor', 'email' => 'nova@example.com']);

    expect(array_column(usersTableProps('?column_search[name]=nova')['rows'], 'name'))
        ->toBe(['Nova Adams']);

    expect(array_column(usersTableProps('?column_search[email]=nova')['rows'], 'name'))
        ->toBe(['Priya Kapoor']);
});

it('ANDs two individual column searches (name and email) together', function () {
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
    User::factory()->create(['name' => 'Grace Kelly', 'email' => 'kelly@other.test']);

    expect(array_column(usersTableProps('?column_search[name]=Grace&column_search[email]=example')['rows'], 'name'))
        ->toBe(['Grace Hopper']);
});

it('ANDs an individual column search with the global search term', function () {
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    // The global term matches both example.com addresses; the individual name
    // search then narrows to the one whose name also matches.
    expect(array_column(usersTableProps('?search=example.com&column_search[name]=Grace')['rows'], 'name'))
        ->toBe(['Grace Hopper']);
});

it('excludes the individual-only role column from the global term but still narrows it through column_search[role]', function () {
    User::factory()->admin()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    User::factory()->create(['name' => 'Bob Baxter', 'email' => 'bob@example.com']);

    // "admin" appears in no name, email, or team, so a global search for it must
    // match nothing: role is searchable(isGlobal: false) and rides no other
    // column's targets.
    expect(usersTableProps('?search=admin')['pagination']['total'])->toBe(0);

    // The identical term still narrows through the individual channel.
    expect(array_column(usersTableProps('?column_search[role]=admin')['rows'], 'name'))
        ->toBe(['Ada Lovelace']);
});

it('narrows a global search on the team.name extra target, a value that appears in no column', function () {
    $team = Team::create(['name' => 'Nightingale Collective']);
    User::factory()->create(['name' => 'Cara Nguyen', 'email' => 'cara@example.com', 'team_id' => $team->id]);
    User::factory()->create(['name' => 'Dee Osei', 'email' => 'dee@example.com']);

    // "Nightingale" is in no user's name, email, or role; only the extra
    // whereRelation() target on team.name can produce this match.
    expect(array_column(usersTableProps('?search=Nightingale')['rows'], 'name'))
        ->toBe(['Cara Nguyen']);
});

it('splits a two-word global term into an AND of words, each matched by a different column', function () {
    // "Lovelace" only ever appears in a name; "example" only ever appears in an
    // email. Only the row satisfying BOTH words survives the AND.
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
    User::factory()->create(['name' => 'Ada Lovelace II', 'email' => 'aida@nova.test']);

    expect(array_column(usersTableProps('?search=Lovelace example')['rows'], 'name'))
        ->toBe(['Ada Lovelace']);
});

it('composes column_search with sort and page, and ignores a non-declared column_search key rather than throwing', function () {
    User::factory()->create(['name' => 'Amara Singh', 'email' => 'amara@example.com', 'created_at' => now()->subDays(3)]);
    User::factory()->create(['name' => 'Amir Farah', 'email' => 'amir@example.com', 'created_at' => now()->subDays(1)]);
    User::factory()->create(['name' => 'Bea Lund', 'email' => 'bea@example.com', 'created_at' => now()->subDays(2)]);

    $props = usersTableProps('?column_search[name]=Am&sort=name&page=1&column_search[bogus]=explode');

    // Both "Am..." names survive the column search, sorted ascending by name
    // rather than the table's created_at-descending default, and the undeclared
    // "bogus" key raised nothing.
    expect(array_column($props['rows'], 'name'))->toBe(['Amara Singh', 'Amir Farah'])
        ->and($props['sort'])->toBe(['column' => 'name', 'direction' => 'asc'])
        ->and($props['pagination']['page'])->toBe(1);
});
