<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * The first node of a given type in a wire tree, or null.
 *
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function findNode(array $node, string $type): ?array
{
    if (($node['type'] ?? null) === $type) {
        return $node;
    }

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = findNode($child, $type);

            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

/**
 * The table node's props from a decoded envelope schema.
 *
 * @param  array<string, mixed>  $schema
 * @return array<string, mixed>
 */
function tableProps(array $schema): array
{
    $table = findNode($schema, 'table');

    expect($table)->not->toBeNull();

    return $table['props'];
}

/**
 * Visit the users page and return the serialized table props.
 *
 * @return array<string, mixed>
 */
function usersTableProps(string $query = ''): array
{
    $captured = [];

    test()->get('/oriel-users'.$query)
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $page->component('OrielUsers');
            $schema = json_decode(json_encode($page->toArray()['props']['envelope']['schema']), associative: true);
            $captured = tableProps($schema);
        });

    return $captured;
}

/** Three users whose name, email, and created_at orders are all distinct. */
function seedThreeUsers(): void
{
    User::factory()->create(['name' => 'Charlie', 'email' => 'c@example.com', 'created_at' => now()->subDay()]);
    User::factory()->create(['name' => 'Alice', 'email' => 'a@example.com', 'created_at' => now()->subDays(3)]);
    User::factory()->create(['name' => 'Bob', 'email' => 'b@example.com', 'created_at' => now()->subDays(2)]);
}

it('renders the users page from a live envelope with a table node', function () {
    seedThreeUsers();

    $props = usersTableProps();

    expect($props['id'])->toBe('users')
        ->and($props['columns'])->toBe([
            ['key' => 'name', 'label' => 'Name', 'sortable' => true],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'created_at', 'label' => 'Registered', 'sortable' => true],
        ]);
});

it('applies the default sort of created_at descending', function () {
    seedThreeUsers();

    $props = usersTableProps();

    expect($props['sort'])->toBe(['column' => 'created_at', 'direction' => 'desc'])
        ->and(array_column($props['rows'], 'name'))->toBe(['Charlie', 'Bob', 'Alice']);
});

it('reorders rows when a whitelisted sort param is given', function () {
    seedThreeUsers();

    expect(array_column(usersTableProps('?sort=name')['rows'], 'name'))->toBe(['Alice', 'Bob', 'Charlie'])
        ->and(array_column(usersTableProps('?sort=-name')['rows'], 'name'))->toBe(['Charlie', 'Bob', 'Alice']);
});

it('ignores a non-whitelisted sort param and keeps the default order', function () {
    seedThreeUsers();

    // email is not sortable; email-ascending order would be Alice, Bob, Charlie,
    // so the default created_at-descending order proves the param was rejected.
    expect(array_column(usersTableProps('?sort=email')['rows'], 'name'))->toBe(['Charlie', 'Bob', 'Alice']);
});

it('ignores an unknown sort column safely', function () {
    seedThreeUsers();

    $props = usersTableProps('?sort=ghost');

    expect($props['sort'])->toBe(['column' => 'created_at', 'direction' => 'desc'])
        ->and(array_column($props['rows'], 'name'))->toBe(['Charlie', 'Bob', 'Alice']);
});

it('clamps the page above the last page and bounds the page size', function () {
    User::factory()->count(30)->create();

    // 30 users at 10 per page is 3 pages; page 999 clamps to the last.
    expect(usersTableProps('?page=999')['pagination'])
        ->toMatchArray(['page' => 3, 'perPage' => 10, 'total' => 30, 'lastPage' => 3]);

    // a per_page outside the declared options falls back to the default
    expect(usersTableProps('?per_page=999')['pagination']['perPage'])->toBe(10);

    // a per_page within the declared options is honoured
    expect(usersTableProps('?per_page=25')['pagination'])
        ->toMatchArray(['perPage' => 25, 'lastPage' => 2]);
});

it('serializes only the declared column keys and the row key', function () {
    seedThreeUsers();

    $row = usersTableProps()['rows'][0];

    expect(array_keys($row))->toEqualCanonicalizing(['_key', 'name', 'email', 'created_at'])
        ->and($row)->not->toHaveKey('password')
        ->and($row)->not->toHaveKey('email_verified_at')
        ->and($row)->not->toHaveKey('id')
        ->and($row)->not->toHaveKey('updated_at');
});
