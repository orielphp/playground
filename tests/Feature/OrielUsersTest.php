<?php

use App\Models\Team;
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
            $page->component('OrielPage');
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
        ->and($props)->toHaveKey('reorderableColumns', true)
        ->and($props['columns'])->toBe([
            // individuallySearchable rides name and email now (ADR-0051 D1):
            // both carry their own column_search input alongside the shared
            // global term.
            // ADR-0082: width() and disabledClick() ride name. The click opt-out
            // is what moves the row anchor off this column and onto `role`, which
            // the browser suite asserts against its own positive control.
            ['key' => 'name', 'label' => 'Name', 'sortable' => true, 'searchable' => true, 'individuallySearchable' => true, 'width' => '14rem', 'disabledClick' => true, 'weight' => 'semibold'],
            ['key' => 'email', 'label' => 'Email', 'searchable' => true, 'individuallySearchable' => true, 'limit' => 30, 'icon' => 'mail', 'iconColor' => 'gray', 'copyable' => true, 'copyMessage' => 'Email address copied'],
            // role is individually searchable but NOT globally so (ADR-0051 D1):
            // no `searchable` key, since isGlobal: false, but individuallySearchable
            // is still true.
            ['key' => 'role', 'label' => 'Role', 'individuallySearchable' => true, 'toggleable' => true, 'badge' => true],
            ['key' => 'subscribed', 'label' => 'Subscribed', 'type' => 'icon', 'toggleable' => true, 'toggledHiddenByDefault' => true],
            ['key' => 'avatar', 'label' => 'Avatar', 'type' => 'image', 'fixed' => true, 'circular' => true],
            // ADR-0082: the heading's own tooltip beside the value's dateTooltip.
            ['key' => 'created_at', 'label' => 'Registered', 'sortable' => true, 'headerTooltip' => 'When the account was first created'],
        ]);
});

it('serializes the ADR-0024 display columns with structured cells', function () {
    User::factory()->admin()->create(['name' => 'Ada Lovelace', 'subscribed' => true]);

    $props = usersTableProps();
    $columns = collect($props['columns'])->keyBy('key');

    // The column definitions carry the type discriminators and static config.
    expect($columns['role'])->toMatchArray(['badge' => true])
        ->and($columns['subscribed'])->toMatchArray(['type' => 'icon'])
        ->and($columns['avatar'])->toMatchArray(['type' => 'image', 'circular' => true]);

    $row = $props['rows'][0];

    // Per-record decoration rides the structured cell (ADR-0024 D2): role is a
    // colored badge value, subscribed a boolean icon, avatar an image whose alt
    // is the record's name and whose source is the hermetic data URI. A plain
    // text column stays scalar so existing behaviour is unchanged.
    expect($row['role'])->toBe(['value' => 'admin', 'color' => 'success'])
        ->and($row['subscribed'])->toBe(['icon' => 'circle-check', 'color' => 'success', 'label' => 'Yes'])
        ->and($row['avatar']['alt'])->toBe('Ada Lovelace')
        ->and($row['avatar']['value'])->toStartWith('data:image/svg+xml;base64,')
        ->and($row['name'])->toBe('Ada Lovelace');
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

it('serializes only the declared column keys and the reserved _key/_url pair', function () {
    seedThreeUsers();

    $row = usersTableProps()['rows'][0];

    expect(array_keys($row))->toEqualCanonicalizing(['_key', '_url', 'name', 'email', 'role', 'subscribed', 'avatar', 'created_at'])
        ->and($row)->not->toHaveKey('password')
        ->and($row)->not->toHaveKey('email_verified_at')
        ->and($row)->not->toHaveKey('id')
        ->and($row)->not->toHaveKey('updated_at');
});

it('resolves _url per row to that user\'s detail route (ADR-0017 D5)', function () {
    seedThreeUsers();

    $props = usersTableProps();
    $users = User::query()->get()->keyBy(fn ($user) => (string) $user->id);

    foreach ($props['rows'] as $row) {
        expect($row['_url'])->toBe(route('oriel-users.show', $users[$row['_key']], absolute: false));
    }
});

it('formats created_at with since(), carrying the instant beside the phrase (ADR-0049 D1)', function () {
    test()->travelTo(now());

    $moment = now()->subDay();
    User::factory()->create(['name' => 'Ada Lovelace', 'created_at' => $moment]);

    // This column carried a hand-rolled formatStateUsing(diffForHumans()) until
    // ADR-0049, and the replacement is not merely shorter. The phrase is still
    // Carbon's exact wording, so the first paint is unchanged, but the cell is
    // now STRUCTURED and carries the instant too, which is the only reason the
    // renderer can keep the phrase true as the tab ages. Asserting the phrase
    // alone would pass on a cell that had lost the instant.
    $cell = usersTableProps()['rows'][0]['created_at'];

    expect($cell['value'])->toBe('1 day ago')
        ->and($cell['since'])->toBe($moment->toIso8601String())
        // dateTooltip() is the absolute date underneath, resolved per record.
        ->and($cell['tooltip'])->toBe($moment->format('M j, Y H:i'));
});

it('exposes a search control because name and email are searchable', function () {
    seedThreeUsers();

    expect(usersTableProps()['search'])->toBe(['enabled' => true]);
});

it('narrows the rows to those matching a searchable column', function () {
    seedThreeUsers();

    expect(array_column(usersTableProps('?search=ali')['rows'], 'name'))->toBe(['Alice']);
});

it('matches a searchable column partially and case-insensitively', function () {
    seedThreeUsers();

    // by email fragment, and case-insensitively by name
    expect(array_column(usersTableProps('?search=b@example')['rows'], 'name'))->toBe(['Bob'])
        ->and(array_column(usersTableProps('?search=ALICE')['rows'], 'name'))->toBe(['Alice']);
});

it('reflects the applied search term in the search prop value', function () {
    seedThreeUsers();

    expect(usersTableProps('?search=ali')['search'])->toBe(['enabled' => true, 'value' => 'ali']);
});

it('searches only across searchable columns, never a non-searchable one', function () {
    seedThreeUsers();

    // created_at is not searchable. Its raw value contains "2026", which no name
    // or email carries, so a search for it must match nothing rather than leak
    // the non-searchable column into the query.
    expect(usersTableProps('?search=2026')['pagination']['total'])->toBe(0);
});

it('ignores a blank search term and lists every row', function () {
    seedThreeUsers();

    $props = usersTableProps('?search=');

    expect($props['pagination']['total'])->toBe(3)
        ->and($props['search'])->toBe(['enabled' => true]);
});

it('clamps the page after a search narrows the results', function () {
    User::factory()->count(30)->create();
    User::factory()->create(['name' => 'Zoltan', 'email' => 'zoltan@unique.test']);

    // the distinctive email fragment matches one user; page 999 clamps to page 1
    expect(usersTableProps('?search=unique.test&page=999')['pagination'])
        ->toMatchArray(['page' => 1, 'total' => 1, 'lastPage' => 1]);
});

it('exposes the four declared filters with their per-type wire shapes (ADR-0030 D7)', function () {
    seedThreeUsers();
    $team = Team::create(['name' => 'Platform']);

    $filters = usersTableProps()['filters'];

    // The multiple() role select keeps the ADR-0012 shape plus the flag.
    expect($filters[0])->toBe([
        'name' => 'role',
        'label' => 'Role',
        'options' => [
            ['value' => 'admin', 'label' => 'Admin'],
            ['value' => 'member', 'label' => 'Member'],
        ],
        'multiple' => true,
    ])
        // The ternary carries its own labels and no options array.
        ->and($filters[1])->toBe([
            'name' => 'verified',
            'label' => 'Verified',
            'type' => 'ternary',
            'trueLabel' => 'Verified users',
            'falseLabel' => 'Not verified users',
            'placeholder' => 'All users',
        ])
        // The base filter is presentation only: its closure never serializes.
        ->and($filters[2])->toBe([
            'name' => 'recent',
            'label' => 'Recent signups',
            'type' => 'base',
            'toggle' => true,
        ])
        // The relationship select is searchable (ADR-0031 D7), so the popover
        // renders the combobox — and since ADR-0061 V5 it is LAZY by default,
        // v5's own default, so NO options ride the node and the resource's own
        // options route travels instead. This assertion is the BREAKING change,
        // read off the wire.
        ->and($filters[3])->toBe([
            'name' => 'team',
            'label' => 'Team',
            'options' => [],
            'searchable' => true,
            'optionsUrl' => '/oriel-users/options/team',
            'lazyOptions' => true,
        ])
        // The eager twin, whose preload() opts back in: its options DO ride the
        // node and it carries no lazy flag. The positive control for the pair.
        ->and($filters[4])->toBe([
            'name' => 'team_eager',
            'label' => 'Team (preloaded)',
            'options' => [
                ['value' => (string) $team->id, 'label' => 'Platform'],
            ],
            'searchable' => true,
            'optionsUrl' => '/oriel-users/options/team_eager',
        ]);
});

it('narrows the rows to the selected filter value', function () {
    User::factory()->admin()->create(['name' => 'Ada']);
    User::factory()->create(['name' => 'Bob']);

    expect(array_column(usersTableProps('?filter[role][values][]=admin')['rows'], 'name'))->toBe(['Ada']);
});

it('ignores an undeclared filter key', function () {
    User::factory()->admin()->create(['name' => 'Ada']);
    User::factory()->create(['name' => 'Bob']);

    // status is not a declared filter, so it is dropped and every row remains
    $props = usersTableProps('?filter[status][value]=active');

    expect($props['pagination']['total'])->toBe(2)
        ->and($props['filters'][0])->not->toHaveKey('value');
});

it('ignores a filter value that is not a declared option', function () {
    User::factory()->admin()->create(['name' => 'Ada']);
    User::factory()->create(['name' => 'Bob']);

    // superuser is not one of the declared options, so the filter is not applied
    $props = usersTableProps('?filter[role][values][]=superuser');

    expect($props['pagination']['total'])->toBe(2)
        ->and($props['filters'][0])->not->toHaveKey('value');
});

it('reflects the applied filter value list on the wire', function () {
    User::factory()->admin()->create();

    expect(usersTableProps('?filter[role][values][]=admin')['filters'][0]['value'])->toBe(['values' => ['admin']]);
});

it('applies a multiple role filter as whereIn and drops unknown members (security pin, ADR-0030 D2)', function () {
    User::factory()->admin()->create(['name' => 'Ada']);
    User::factory()->create(['name' => 'Bob']);
    User::factory()->create(['name' => 'Cara', 'role' => 'editor']);

    // Both declared members apply; the undeclared editor value is dropped from
    // the comma list while the valid remainder still narrows.
    //
    // The sequence is Bob before Ada because these three rows are created in one
    // test and share a created_at, so the table's `defaultSort('created_at',
    // 'desc')` ties on every one of them and the ADR-0053 key tiebreaker decides
    // them, descending with the sort. It read the other way round until the
    // tiebreaker shipped, on nothing more than the order sqlite happened to
    // return: this expectation used to be resting on exactly the instability that
    // feature exists to remove.
    expect(array_column(usersTableProps('?filter[role][values][]=admin&filter[role][values][]=member')['rows'], 'name'))->toBe(['Bob', 'Ada'])
        ->and(array_column(usersTableProps('?filter[role][values][]=admin&filter[role][values][]=editor')['rows'], 'name'))->toBe(['Ada'])
        ->and(usersTableProps('?filter[role][values][]=admin&filter[role][values][]=editor')['filters'][0]['value'])->toBe(['values' => ['admin']]);
});

it('resolves the nullable ternary through all three states (ADR-0030 D3)', function () {
    User::factory()->create(['name' => 'Ada']);
    User::factory()->unverified()->create(['name' => 'Bob']);

    expect(array_column(usersTableProps('?filter[verified][value]=1')['rows'], 'name'))->toBe(['Ada'])
        ->and(array_column(usersTableProps('?filter[verified][value]=0')['rows'], 'name'))->toBe(['Bob'])
        ->and(usersTableProps()['pagination']['total'])->toBe(2)
        ->and(usersTableProps('?filter[verified][value]=maybe')['pagination']['total'])->toBe(2);
});

it('applies the base filter closure on its activation token only (ADR-0030 D1)', function () {
    User::factory()->create(['name' => 'Ada', 'created_at' => now()->subDays(3)]);
    User::factory()->create(['name' => 'Bob', 'created_at' => now()->subMonths(3)]);

    expect(array_column(usersTableProps('?filter[recent][isActive]=1')['rows'], 'name'))->toBe(['Ada'])
        ->and(usersTableProps('?filter[recent][isActive]=yes')['pagination']['total'])->toBe(2);
});

it('applies the relationship filter as whereHas on the team key (ADR-0030 D4)', function () {
    $platform = Team::create(['name' => 'Platform']);
    $design = Team::create(['name' => 'Design']);
    User::factory()->create(['name' => 'Ada', 'team_id' => $platform->id]);
    User::factory()->create(['name' => 'Bob', 'team_id' => $design->id]);
    User::factory()->create(['name' => 'Cara']);

    expect(array_column(usersTableProps('?filter[team][value]='.$platform->id)['rows'], 'name'))->toBe(['Ada'])
        // A CONSEQUENCE OF ADR-0061 V5's breaking default, recorded here rather
        // than absorbed. This filter is lazy now, so it has no complete declared
        // whitelist and its value applies as a bound parameter — the ADR-0031 D7
        // posture an optionsUrl filter has always had. An unknown key therefore
        // matches nothing through whereHas instead of being silently ignored, so
        // a stale filter value shows an empty table rather than every record.
        ->and(usersTableProps('?filter[team][value]=999')['pagination']['total'])->toBe(0)
        // The eager twin keeps the whitelist, because its options really are
        // complete: there an unknown key is still dropped and every row remains.
        ->and(usersTableProps('?filter[team_eager][value]=999')['pagination']['total'])->toBe(3);
});

it('reproduces a combined search, filter, sort, and page from the URL', function () {
    User::factory()->admin()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    User::factory()->admin()->create(['name' => 'Cara', 'email' => 'cara@example.com']);
    User::factory()->create(['name' => 'Bob', 'email' => 'bob@example.com']);

    // the search matches the shared email domain, the filter keeps only admins,
    // and the sort orders the survivors by name
    $props = usersTableProps('?search=example.com&filter[role][values][]=admin&sort=name&per_page=25&page=1');

    expect(array_column($props['rows'], 'name'))->toBe(['Ada', 'Cara'])
        ->and($props['search'])->toBe(['enabled' => true, 'value' => 'example.com'])
        ->and($props['filters'][0]['value'])->toBe(['values' => ['admin']])
        ->and($props['sort'])->toBe(['column' => 'name', 'direction' => 'asc']);
});

it('groups every row action into a kebab now that the row itself navigates (ADR-0017 D5)', function () {
    User::factory()->create();

    $actions = usersTableProps()['recordActions'];

    // The inline "View" action is gone: row click supersedes it (recordUrl()
    // above). Only the kebab group remains.
    expect($actions)->toHaveCount(1)
        ->and($actions[0]['type'])->toBe('action-group');

    $group = $actions[0];

    expect($group['props']['translations']['openMenu'])->toBe('Open menu')
        ->and($group['children'])->toHaveCount(3)
        ->and($group['children'][0]['props'])->toMatchArray(['label' => 'Edit', 'action' => '/oriel-users/{key}', 'method' => 'put'])
        ->and($group['children'][0]['props']['modal']['heading'])->toBe('Edit user')
        ->and($group['children'][0]['children'])->toHaveCount(4)
        ->and($group['children'][1]['props'])->toMatchArray(['label' => 'Send reminder', 'action' => '/oriel-users/{key}/remind'])
        ->and($group['children'][2]['type'])->toBe('action-group')
        ->and($group['children'][2]['props']['label'])->toBe('Danger zone');

    $deactivate = $group['children'][2]['children'][0];

    expect($deactivate['props']['action'])->toBe('/oriel-users/{key}/deactivate')
        ->and($deactivate['props']['color'])->toBe('danger')
        ->and($deactivate['props'])->toHaveKey('confirm');
});

it('renders a user detail page from the view route', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    test()->get('/oriel-users/'.$user->id)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielPage')
            ->has('envelope'));
});

it('returns the user field values as JSON for the modal prefill (ADR-0018 D3)', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'admin']);

    test()->getJson('/oriel-users/'.$user->id)
        ->assertOk()
        ->assertExactJson(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'admin', 'team_id' => $user->team_id]);
});

it('updates the user and flashes a success notification with no closeModal effect (ADR-0018 amendment A1)', function () {
    $user = User::factory()->create(['name' => 'Ada', 'role' => 'member']);

    test()->put('/oriel-users/'.$user->id, [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'role' => 'admin',
    ])->assertRedirect();

    expect($user->fresh()->name)->toBe('Ada Lovelace')
        ->and($user->fresh()->role)->toBe('admin');

    $notifications = session('oriel::notifications');

    // The client closes the modal on a successful submit now, so the handler
    // sends no effect at all (ADR-0018 amendment A1).
    expect(session('oriel::effects'))->toBeNull()
        ->and($notifications)->toHaveCount(1)
        ->and($notifications[0]['title'])->toContain('was updated');
});

it('keeps the modal open with errors and flashes no effect on an invalid update (ADR-0018 D5)', function () {
    $user = User::factory()->create(['name' => 'Ada']);

    test()->put('/oriel-users/'.$user->id, ['name' => '', 'email' => 'not-an-email', 'role' => 'admin'])
        ->assertSessionHasErrors(['name', 'email']);

    expect(session('oriel::effects'))->toBeNull()
        ->and($user->fresh()->name)->toBe('Ada');
});

it('flashes a warning notification and redirects back when deactivating', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace']);

    test()->from(route('users.index'))
        ->post('/oriel-users/'.$user->id.'/deactivate')
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('oriel::notifications', function (array $notifications) use ($user): bool {
            return count($notifications) === 1
                && $notifications[0]['status'] === 'warning'
                && str_contains($notifications[0]['title'], $user->name);
        });
});

it('flashes a success notification and redirects back when a grouped reminder fires', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace']);

    test()->from(route('users.index'))
        ->post('/oriel-users/'.$user->id.'/remind')
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('oriel::notifications', function (array $notifications) use ($user): bool {
            return count($notifications) === 1
                && $notifications[0]['status'] === 'success'
                && str_contains($notifications[0]['title'], $user->name);
        });
});

// Part 1: back() over to_route() is the table-state-preserving convention. A
// real Inertia POST carries the pushState'd, query-bearing URL as its Referer,
// and back() resolves through the Referer (the session previous URL is stale by
// design for ajax GET navigations, so the Referer is the trustworthy source).
// These pin the redirect Location keeping the full query when a Referer is
// present; against the old redirect()->route() they fail on the bare Location.

it('keeps the full table query string in the deactivate redirect when a Referer is present', function () {
    $user = User::factory()->create();

    $referer = route('users.index').'?filter%5Brole%5D=member&search=ada&page=2';

    test()->withHeader('referer', $referer)
        ->post('/oriel-users/'.$user->id.'/deactivate')
        ->assertRedirect($referer);
});

it('keeps the full table query string in the reminder redirect when a Referer is present', function () {
    $user = User::factory()->create();

    $referer = route('users.index').'?filter%5Brole%5D=member&search=ada&page=2';

    test()->withHeader('referer', $referer)
        ->post('/oriel-users/'.$user->id.'/remind')
        ->assertRedirect($referer);
});

it('offers the globally configured page-size options (ADR-0013 demo)', function () {
    User::factory()->create();

    // AppServiceProvider registers Table::configureUsing(paginationPageOptions([10, 25, 100])),
    // a non-default set, so the users table carries it without a per-table call.
    expect(usersTableProps()['pagination']['pageOptions'])->toBe([10, 25, 100]);
});

it('always carries the node-owned translated chrome strings (ADR-0014)', function () {
    User::factory()->create();

    expect(usersTableProps()['translations'])->toMatchArray([
        'perPage' => 'Rows per page',
        'search' => 'Search',
        'filters' => 'Filters',
        'clearFilters' => 'Clear filters',
        'actions' => 'Actions',
    ]);
});

it('resolves the table chrome through the app locale at serialization (ADR-0014)', function () {
    // The cleanest proof: fake the loaded oriel:: translations for a locale and
    // set it, then assert the serialized wire string changes with the locale. No
    // published files are needed for the assertion.
    app('translator')->addLines([
        'tables.per_page' => 'Zeilen pro Seite',
        'tables.search' => 'Suchen',
    ], 'de', 'oriel');
    app()->setLocale('de');

    User::factory()->create();

    expect(usersTableProps()['translations'])->toMatchArray([
        'perPage' => 'Zeilen pro Seite',
        'search' => 'Suchen',
    ]);
});

// ADR-0019 bulk actions.

it('carries the create, keepOpen, bulk deactivate, bulk change-role form, and grouped bulk toolbar actions (ADR-0019 D1, ADR-0021 keepOpen, ADR-0026 bulk form, ADR-0015 grouped bulk)', function () {
    User::factory()->create();

    $toolbar = usersTableProps()['toolbarActions'];

    expect($toolbar)->toHaveCount(5)
        ->and($toolbar[0]['type'])->toBe('action')
        ->and($toolbar[0]['props'])->toMatchArray(['label' => 'New user', 'action' => '/oriel-users'])
        ->and($toolbar[0]['children'])->toHaveCount(3)
        ->and($toolbar[0]['props']['modal'])->not->toHaveKey('keepOpen')
        // The additive "Quick add" action demos keepOpen() (ADR-0021): the
        // renderer resets the form instead of closing the modal on success.
        ->and($toolbar[1]['type'])->toBe('action')
        ->and($toolbar[1]['props'])->toMatchArray(['label' => 'Quick add', 'action' => '/oriel-users'])
        ->and($toolbar[1]['props']['modal'])->toMatchArray([
            'heading' => 'Quick add user',
            'submitLabel' => 'Create another',
            'keepOpen' => true,
        ])
        ->and($toolbar[2]['type'])->toBe('bulk-action')
        ->and($toolbar[2]['props'])->toMatchArray([
            'label' => 'Deactivate selected',
            'action' => '/oriel-users/bulk-deactivate',
            'color' => 'danger',
        ])
        ->and($toolbar[2]['props']['confirm'])->toBeTrue()
        ->and($toolbar[2]['props']['modal']['description'])->toContain(':count')
        // The "Change role" bulk FORM action (ADR-0026): a schema'd bulk action
        // carrying a role select, no confirm, posting to its own route.
        ->and($toolbar[3]['type'])->toBe('bulk-action')
        ->and($toolbar[3]['props'])->toMatchArray([
            'label' => 'Change role',
            'action' => '/oriel-users/bulk-change-role',
        ])
        ->and($toolbar[3]['props'])->not->toHaveKey('confirm')
        ->and($toolbar[3]['props']['modal']['description'])->toContain(':count')
        // ADR-0050 D1: the prefill marker rides the existing modal chrome bag as
        // the custom url, and nothing else on the node changed. What makes it
        // selection-aware is that the node is a bulk-action.
        ->and($toolbar[3]['props']['modal']['prefill'])->toBe('/oriel-users/bulk-change-role/prefill')
        ->and($toolbar[3]['children'])->toHaveCount(1)
        ->and($toolbar[3]['children'][0]['type'])->toBe('select')
        ->and($toolbar[3]['children'][0]['props']['name'])->toBe('role')
        // The grouped bulk menu, reshaped by ADR-0050 D3 to carry both nesting
        // readings: a plain entry, a FLATTENED group (dropdown false, no label,
        // spliced into this menu), and a second-level SUBMENU.
        ->and($toolbar[4]['type'])->toBe('action-group')
        ->and($toolbar[4]['props']['label'])->toBe('More bulk actions')
        ->and($toolbar[4]['children'])->toHaveCount(3)
        ->and($toolbar[4]['children'][0]['type'])->toBe('bulk-action')
        ->and($toolbar[4]['children'][0]['props'])->toMatchArray([
            'label' => 'Deactivate now',
            'action' => '/oriel-users/bulk-deactivate',
        ])
        ->and($toolbar[4]['children'][0]['props'])->not->toHaveKey('confirm')
        // The flattened block carries the explicit false and NO label, which is
        // the pair that distinguishes it from the ADR-0015 labelled section it
        // replaces. Asserting the whole props array, not just the flag, is what
        // catches a label creeping back in.
        ->and($toolbar[4]['children'][1]['type'])->toBe('action-group')
        ->and($toolbar[4]['children'][1]['props'])->toBe(['dropdown' => false])
        ->and($toolbar[4]['children'][1]['children'][0]['props']['label'])->toBe('Export selected')
        // The submenu carries its label and, being nested, no openMenu bag.
        ->and($toolbar[4]['children'][2]['type'])->toBe('action-group')
        ->and($toolbar[4]['children'][2]['props'])->toBe(['label' => 'Danger zone'])
        ->and($toolbar[4]['children'][2]['children'][0]['type'])->toBe('bulk-action')
        ->and($toolbar[4]['children'][2]['children'][0]['props'])->toMatchArray([
            'label' => 'Deactivate permanently',
            'action' => '/oriel-users/bulk-deactivate',
            'color' => 'danger',
        ])
        ->and($toolbar[4]['children'][2]['children'][0]['props']['confirm'])->toBeTrue();
});

it('pulls the selection chrome into the table translations when a bulk action exists (ADR-0019 D6)', function () {
    User::factory()->create();

    expect(usersTableProps()['translations'])->toMatchArray([
        'selectedCount' => ':count selected',
        'clearSelection' => 'Clear selection',
        'selectRow' => 'Select row',
        'selectPage' => 'Select all on this page',
    ]);
});

it('creates a user, flashing a success notification with no closeModal effect (ADR-0018 amendment A1)', function () {
    test()->from(route('users.index'))
        ->post(route('oriel-users.store'), ['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'admin'])
        ->assertRedirect(route('users.index'));

    expect(User::query()->where('email', 'ada@example.com')->exists())->toBeTrue();

    $notifications = session('oriel::notifications');

    // The client closes the create modal on success, so no effect is flashed.
    expect(session('oriel::effects'))->toBeNull()
        ->and($notifications[0]['title'])->toContain('was created')
        ->and($notifications[0]['status'])->toBe('success');
});

it('rejects a bulk deactivate carrying an unknown record key (security pin, ADR-0019 D7)', function () {
    $user = User::factory()->create();

    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-deactivate'), [
            'records' => [(string) $user->id, '999999'],
            'mode' => 'explicit',
        ])
        ->assertSessionHasErrors('records.1');

    // Validation failed before any work, so nothing was flashed.
    expect(session('oriel::notifications'))->toBeNull();
});

it('rejects records travelling with mode=all (security pin, ADR-0022 D5)', function () {
    $user = User::factory()->create();

    // mode=all resolves the set server side, so a records array must not ride
    // along; it is prohibited rather than silently honoured.
    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-deactivate'), [
            'records' => [(string) $user->id],
            'mode' => 'all',
        ])
        ->assertSessionHasErrors('records');

    expect(session('oriel::notifications'))->toBeNull();
});

it('flashes a warning notification carrying the validated count on a bulk deactivate (ADR-0019 D3)', function () {
    $users = User::factory()->count(2)->create();
    $keys = $users->pluck('id')->map(fn ($id): string => (string) $id)->all();

    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-deactivate'), ['records' => $keys, 'mode' => 'explicit'])
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return count($notifications) === 1
                && $notifications[0]['status'] === 'warning'
                && str_contains($notifications[0]['title'], '2 users deactivated');
        });
});

// ADR-0022 select all matching.

/** 38 members and 12 admins: a page of 50 whose member subset is a real filter. */
function seedFiftyUsers(): void
{
    User::factory()->count(38)->create();
    User::factory()->admin()->count(12)->create();
}

it('resolves the server count for mode=all against the filtered query, not the page total (ADR-0022 D4)', function () {
    seedFiftyUsers();

    // The member filter rides on the bulk URL; the route re-resolves 38, not the
    // 50-row page total, and the notification carries the server-derived count.
    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-deactivate').'?filter[role][values][]=member', ['mode' => 'all'])
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return count($notifications) === 1
                && $notifications[0]['status'] === 'warning'
                && str_contains($notifications[0]['title'], '38 users deactivated');
        });
});

it('ignores a non-whitelisted filter parameter when resolving mode=all (security pin, ADR-0022 D7)', function () {
    seedFiftyUsers();

    // The injected filter[secret] is dropped by the resolution whitelist, so the
    // member filter still resolves 38, unchanged by the bogus parameter.
    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-deactivate').'?filter[role][values][]=member&filter[secret]=hack', ['mode' => 'all'])
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return str_contains($notifications[0]['title'], '38 users deactivated');
        });
});

it('subtracts the exclude list from the resolved mode=all count (ADR-0022 D3)', function () {
    seedFiftyUsers();

    $excluded = User::query()->where('role', 'member')->take(3)
        ->pluck('id')->map(fn ($id): string => (string) $id)->all();

    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-deactivate').'?filter[role][values][]=member', [
            'mode' => 'all',
            'deselected' => $excluded,
        ])
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            // 38 members minus 3 excluded = 35.
            return str_contains($notifications[0]['title'], '35 users deactivated');
        });
});

// ADR-0030: the new filter types inherit mode=all resolution by construction,
// because filteredQuery() is the one applier rendering and resolution share.

it('inherits the request-time closure filter in mode=all resolution (ADR-0030 inheritance pin)', function () {
    User::factory()->count(3)->create(['created_at' => now()->subDays(3)]);
    User::factory()->count(5)->create(['created_at' => now()->subMonths(3)]);

    // The custom Filter's query closure runs inside the bulk route's
    // re-resolution: 3 recent users, not the 8-row page total.
    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-deactivate').'?filter[recent][isActive]=1', ['mode' => 'all'])
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return str_contains($notifications[0]['title'], '3 users deactivated');
        });
});

it('drops unknown multi-value members in mode=all resolution (security pin, ADR-0030 D2)', function () {
    seedFiftyUsers();

    // The undeclared superuser member is dropped while the valid remainder
    // still narrows: 38 members, exactly as filter[role][values][]=member alone.
    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-deactivate').'?filter[role][values][]=member&filter[role][values][]=superuser', ['mode' => 'all'])
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return str_contains($notifications[0]['title'], '38 users deactivated');
        });
});

it('resolves mode=all through the relationship filter as whereHas (ADR-0030 D4)', function () {
    $platform = Team::create(['name' => 'Platform']);
    User::factory()->count(4)->create(['team_id' => $platform->id]);
    User::factory()->count(6)->create();

    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-deactivate').'?filter[team][value]='.$platform->id, ['mode' => 'all'])
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return str_contains($notifications[0]['title'], '4 users deactivated');
        });
});

// ADR-0025 column manager: the opt-in flags ride the column definitions and the
// manager chrome (including the reorder announcements) rides the translations bag.

it('carries the column manager flags on the users table columns (ADR-0025)', function () {
    User::factory()->create();

    $props = usersTableProps();
    $columns = collect($props['columns'])->keyBy('key');

    // The table opts into reordering at the table level; every column is
    // reorderable (carries no fixed flag) except avatar, which is fixed().
    expect($props)->toHaveKey('reorderableColumns', true)
        ->and($columns['name'])->not->toHaveKey('fixed')
        ->and($columns['email'])->not->toHaveKey('fixed')
        ->and($columns['created_at'])->not->toHaveKey('fixed')
        ->and($columns['role'])->toHaveKey('toggleable', true)
        ->and($columns['role'])->not->toHaveKey('fixed')
        ->and($columns['subscribed'])->toHaveKey('toggleable', true)
        ->and($columns['subscribed'])->toHaveKey('toggledHiddenByDefault', true)
        ->and($columns['subscribed'])->not->toHaveKey('fixed')
        ->and($columns['avatar'])->toHaveKey('fixed', true)
        ->and($columns['avatar'])->not->toHaveKey('toggleable');
});

it('emits the column manager chrome, including the reorder announcements, in the translations bag (ADR-0025 D6)', function () {
    User::factory()->create();

    expect(usersTableProps()['translations'])->toHaveKeys([
        'columnManager',
        'columnManagerReset',
        'toggleColumn',
        'reorderColumn',
        'reorderGrabbed',
        'reorderMoved',
        'reorderDropped',
        'reorderCancelled',
    ]);
});

// ADR-0026 bulk form modal: the "Change role" bulk action posts the role field
// merged with the selection envelope (records/mode/deselected) in one body.

// ADR-0050 D1/D2: the prefill GET for that same form. The envelope rides the
// QUERY STRING here, not a body, which is the whole of D1, and D2's contract is
// that a shared value is returned and a disagreement is an OMITTED key.
//
// The owner is excluded from every expectation below because the table declares
// checkIfRecordIsSelectableUsing() against owner@example.com, so it is not
// selectable and selectedKeys() must never resolve it. The factory-made users
// here are ordinary members and admins.

it('prefills a shared role from an explicit selection (ADR-0050 D1/D2)', function () {
    $users = User::factory()->count(3)->create(['role' => 'admin']);
    $ids = $users->take(2)->pluck('id')->map(fn ($id): string => (string) $id)->all();

    test()->getJson(route('oriel-users.bulk-change-role-prefill', [
        'mode' => 'explicit',
        'records' => $ids,
    ]))
        ->assertOk()
        ->assertExactJson(['role' => 'admin']);
});

// The half that distinguishes this feature: a selection of any size described by
// its exceptions. The deselected user is the one that would break the shared
// value, so this asserts the except-list was actually SUBTRACTED rather than
// merely accepted -- with it ignored, the roles would disagree and the response
// would be empty.
it('prefills a shared role in except-mode, with the except-list subtracted (ADR-0050 D1)', function () {
    User::factory()->count(2)->create(['role' => 'admin']);
    $odd = User::factory()->create(['role' => 'member']);

    test()->getJson(route('oriel-users.bulk-change-role-prefill', [
        'mode' => 'all',
        'deselected' => [(string) $odd->id],
    ]))
        ->assertOk()
        ->assertExactJson(['role' => 'admin']);
});

// The positive control for the suppression: the same shape WITHOUT the exception
// disagrees, so the empty body below means "no shared value" rather than "the
// endpoint is broken".
it('omits the key when the selected records disagree, in either mode (ADR-0050 D2)', function () {
    User::factory()->count(2)->create(['role' => 'admin']);
    User::factory()->create(['role' => 'member']);

    test()->getJson(route('oriel-users.bulk-change-role-prefill', ['mode' => 'all']))
        ->assertOk()
        ->assertExactJson([]);

    $mixed = User::query()->whereIn('role', ['admin', 'member'])
        ->where('email', '!=', 'owner@example.com')
        ->orderBy('role')
        ->pluck('id')
        ->map(fn ($id): string => (string) $id)
        ->all();

    test()->getJson(route('oriel-users.bulk-change-role-prefill', [
        'mode' => 'explicit',
        'records' => $mixed,
    ]))
        ->assertOk()
        ->assertExactJson([]);
});

// selectedKeys() re-resolves rather than trusting: a key the reader could not
// have selected contributes nothing, so it cannot drag a shared value off.
it('ignores a claimed key that does not exist, so it cannot break the shared value (ADR-0050 D1)', function () {
    $users = User::factory()->count(2)->create(['role' => 'admin']);
    $ids = $users->pluck('id')->map(fn ($id): string => (string) $id)->all();

    test()->getJson(route('oriel-users.bulk-change-role-prefill', [
        'mode' => 'explicit',
        'records' => [...$ids, '99999'],
    ]))
        ->assertOk()
        ->assertExactJson(['role' => 'admin']);
});

// The table state rides along, so the filter narrows the resolved selection: with
// the filter applied the members drop out and the admins agree, and without it
// they disagree. The pair is the assertion, since either alone could pass on an
// endpoint that ignored one of the two inputs.
it('resolves the selection against the ride-along filter (ADR-0050 D1)', function () {
    User::factory()->count(2)->create(['role' => 'admin']);
    User::factory()->create(['role' => 'member']);

    test()->getJson(route('oriel-users.bulk-change-role-prefill', [
        'mode' => 'all',
        'filter' => ['role' => ['values' => ['admin']]],
    ]))
        ->assertOk()
        ->assertExactJson(['role' => 'admin']);

    test()->getJson(route('oriel-users.bulk-change-role-prefill', ['mode' => 'all']))
        ->assertOk()
        ->assertExactJson([]);
});

// Rule 6: this is an ordinary GET visit with no CSRF token to carry, so unlike
// the ADR-0033 cell edit it is inside no middleware exemption. The bulk POST it
// pairs with is a normal Inertia form submit that carries the token the page
// already has. Neither needs live verification beyond the rule 3 visual pass.

it('changes the role of an explicit selection and toasts the count (ADR-0026 D2)', function () {
    $users = User::factory()->count(3)->create(['role' => 'member']);
    $ids = $users->take(2)->pluck('id')->map(fn ($id): string => (string) $id)->all();

    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-change-role'), [
            'mode' => 'explicit',
            'records' => $ids,
            'role' => 'admin',
        ])
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return $notifications[0]['status'] === 'success'
                && str_contains($notifications[0]['title'], '2 users updated to admin');
        });

    expect(User::whereKey($ids)->where('role', 'admin')->count())->toBe(2)
        ->and(User::query()->where('role', 'member')->count())->toBe(1);
});

it('changes the role of the matching set except the deselected in all mode (ADR-0022, ADR-0026)', function () {
    User::factory()->count(4)->create(['role' => 'member']);
    $keep = [(string) User::query()->orderBy('id')->firstOrFail()->id];

    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-change-role'), [
            'mode' => 'all',
            'deselected' => $keep,
            'role' => 'admin',
        ])
        ->assertRedirect();

    expect(User::query()->where('role', 'admin')->count())->toBe(3)
        ->and(User::whereKey($keep)->where('role', 'member')->count())->toBe(1);
});

it('rejects an invalid role on the change-role bulk action, keeping the modal open (ADR-0026)', function () {
    $user = User::factory()->create(['role' => 'member']);

    // The redirect-back-with-errors path fires the client onError, which keeps
    // the modal open; nothing is changed or flashed.
    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-change-role'), [
            'mode' => 'explicit',
            'records' => [(string) $user->id],
            'role' => 'superadmin',
        ])
        ->assertSessionHasErrors('role');

    expect($user->fresh()->role)->toBe('member')
        ->and(session('oriel::notifications'))->toBeNull();
});

it('rejects records travelling with mode=all on the change-role bulk action (security pin, ADR-0022 D5)', function () {
    $user = User::factory()->create(['role' => 'member']);

    test()->from(route('users.index'))
        ->post(route('oriel-users.bulk-change-role'), [
            'mode' => 'all',
            'records' => [(string) $user->id],
            'role' => 'admin',
        ])
        ->assertSessionHasErrors('records');
});

// ADR-0021 D5: OrielPage provides the 'envelope' prop name so a table's own
// URL-state visits can scope an Inertia partial reload to just that prop. The
// version travels with the initial Inertia visit's response header, so it is
// captured rather than guessed, then replayed on the partial request.

it('scopes a partial Inertia reload to only the envelope prop, dropping title (ADR-0021 D5)', function () {
    User::factory()->create();

    // A real partial reload is an XHR carrying X-Inertia: true, so Inertia
    // answers with the raw JSON body directly rather than the HTML-wrapped
    // 'app' view assertInertia() expects (it asserts a 'page' view variable
    // that only the non-XHR, full-page response carries). The version comes
    // back on that same 409-turned-200 header regardless, so it is captured
    // from an ordinary Inertia visit rather than guessed.
    $initial = $this->get('/oriel-users', ['X-Inertia' => 'true']);
    $version = $initial->headers->get('X-Inertia-Version');

    $partial = $this->get('/oriel-users', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => 'envelope',
    ]);

    $partial->assertOk();

    $page = $partial->json();

    expect($page['component'])->toBe('OrielPage')
        ->and($page['props'])->toHaveKey('envelope')
        ->and($page['props'])->not->toHaveKey('title');
});

it('carries the collapsed about-section on the wire (ADR-0028)', function () {
    $this->get('/oriel-users')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);

                $section = findNode($tree, 'section');

                expect($section)->not->toBeNull()
                    ->and($section['props']['heading'])->toBe('About this table')
                    // collapsed() implies collapsible; both flags ride the wire.
                    ->and($section['props']['collapsible'])->toBeTrue()
                    ->and($section['props']['collapsed'])->toBeTrue();

                return true;
            }),
        );
});

it('serializes the modal Team relationship select against the table model (ADR-0031 D6)', function () {
    $team = Team::create(['name' => 'Platform']);
    Team::create(['name' => 'Design']);
    User::factory()->create(['team_id' => $team->id]);

    $actions = usersTableProps()['recordActions'];
    $teamSelect = $actions[0]['children'][0]['children'][3];

    expect($teamSelect['type'])->toBe('select')
        ->and($teamSelect['props']['name'])->toBe('team_id')
        // The preload resolves through the table's User model at
        // serialization; the template carries the pairs, so the prefilled
        // team_id maps to its label client-side with zero option fetches.
        ->and(collect($teamSelect['props']['options'])->pluck('label')->all())->toBe(['Platform', 'Design'])
        // A plain (non-searchable) relationship select carries no combobox
        // chrome and no optionsUrl: the template stays lean.
        ->and($teamSelect['props'])->not->toHaveKeys(['optionsUrl', 'searchable']);
});

it('marks the team filter searchable on the wire with the filter combobox chrome (ADR-0031 D7)', function () {
    Team::create(['name' => 'Platform']);
    User::factory()->create();

    $table = usersTableProps();
    $team = collect($table['filters'])->firstWhere('name', 'team');

    expect($team['searchable'])->toBeTrue()
        // Since ADR-0061 V5 this filter DOES carry an optionsUrl, and the author
        // never wrote one: the resource injects its own options route, which is
        // what makes the breaking lazy default survivable at all. Before V5 a
        // filter's url was author-supplied only.
        ->and($team['optionsUrl'])->toBe('/oriel-users/options/team')
        ->and($table['translations'])->toMatchArray([
            'filterSearchPrompt' => 'Start typing to search…',
            'filterLoading' => 'Loading…',
            'filterNoResults' => 'No results found',
            'filterNoOptions' => 'No options',
        ]);
});

it('answers the injected filter options route from the filters own declaration (ADR-0061 V5)', function () {
    $platform = Team::create(['name' => 'Platform']);
    Team::create(['name' => 'Design']);
    User::factory()->create();

    // The route the resource injected, serving the filter that never declared a
    // url. Before V5 this 404'd, because searchOptions() consulted the form's
    // fields and the table's action schemas and never the filters.
    test()->getJson('/oriel-users/options/team?search=platf')
        ->assertOk()
        ->assertExactJson([['value' => (string) $platform->id, 'label' => 'Platform']]);

    // An empty term is the unsearched first page the lazy list opens with.
    test()->getJson('/oriel-users/options/team?search=')
        ->assertOk()
        ->assertJsonCount(2);

    // A filter with no async search is not reachable through it, so the route
    // still 404s rather than answering for anything named.
    test()->getJson('/oriel-users/options/role')->assertNotFound();
});

it('rejects a team outside teams on update (ADR-0031 SECURITY PIN)', function () {
    $user = User::factory()->create(['team_id' => null]);

    test()->from('/oriel-users')->put('/oriel-users/'.$user->id, [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'role' => 'admin',
        'team_id' => 9999,
    ])->assertSessionHasErrors(['team_id']);

    expect($user->refresh()->team_id)->toBeNull();
});

it('updates the team through the modal edit round-trip', function () {
    $team = Team::create(['name' => 'Platform']);
    $user = User::factory()->create(['team_id' => null]);

    test()->put('/oriel-users/'.$user->id, [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'role' => 'admin',
        'team_id' => $team->id,
    ])->assertSessionHasNoErrors();

    expect($user->refresh()->team_id)->toBe($team->id);
});

// ADR-0040 S2: per-row selectability, and the half that carries the security.

it('marks the workspace owner unselectable on the wire and leaves every other row silent', function () {
    User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);
    User::factory()->create(['name' => 'Mel Member', 'email' => 'mel@example.com']);

    $rows = collect(usersTableProps()['rows']);

    $owner = $rows->firstWhere('email', 'owner@example.com');
    $member = $rows->firstWhere('email', 'mel@example.com');

    // The suppression and its positive control: the reserved key is present and
    // false on the owner, and absent everywhere else, which is the canonical
    // minimisation the wire promises.
    expect($owner)->toHaveKey('_selectable')
        ->and($owner['_selectable'])->toBeFalse()
        ->and($member)->not->toHaveKey('_selectable');
});

it('keeps the unselectable owner out of a mode=all bulk resolution', function () {
    User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);
    User::factory()->count(3)->create();

    // Four users match, and "select all" nothing-deselected resolves to three:
    // the owner is unreachable through select-all exactly as it is unreachable
    // through a checkbox.
    $this->post(route('oriel-users.bulk-deactivate'), ['mode' => 'all', 'deselected' => []])
        ->assertRedirect();

    expect(session('oriel::notifications')[0]['title'])->toBe('3 users deactivated');
});

it('still resolves a selectable record under select-all', function () {
    // The positive control for the pin above: with no owner in the set, all
    // four are resolved, so the exclusion is the predicate rather than an
    // off-by-one or a broken resolution.
    User::factory()->count(4)->create();

    $this->post(route('oriel-users.bulk-deactivate'), ['mode' => 'all', 'deselected' => []])
        ->assertRedirect();

    expect(session('oriel::notifications')[0]['title'])->toBe('4 users deactivated');
});

it('subtracts the deselected keys from the already-filtered selectable set', function () {
    User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);
    $keep = User::factory()->create();
    User::factory()->count(2)->create();

    $this->post(route('oriel-users.bulk-deactivate'), [
        'mode' => 'all',
        'deselected' => [(string) $keep->id],
    ])->assertRedirect();

    expect(session('oriel::notifications')[0]['title'])->toBe('2 users deactivated');
});

// ADR-0082: the author's own visibility condition, resolved PER REQUEST. The
// two requests below differ only in the query string, which is what makes this
// a test of the condition rather than of a column that was never declared.
it('drops an author-hidden column from the wire, and brings it back when the condition flips', function () {
    seedThreeUsers();

    $without = array_column(usersTableProps()['columns'], 'key');
    $with = array_column(usersTableProps('?internal=1')['columns'], 'key');

    expect($without)->not->toContain('id')
        ->and($with)->toContain('id')
        // POSITIVE CONTROL: every other column is in both, so the condition
        // narrowed the set rather than the second request building a different
        // table.
        ->and(array_values(array_diff($with, $without)))->toBe(['id']);
});

it('keeps an author-hidden column out of the rows as well as out of the columns', function () {
    seedThreeUsers();

    $props = usersTableProps();

    // A row is serialized per declared column, so a column the condition
    // removed must take its CELLS with it: leaving the value on the row would
    // ship the thing the author hid, with nothing drawing it.
    expect(array_keys($props['rows'][0]))->not->toContain('id')
        ->and(array_keys(usersTableProps('?internal=1')['rows'][0]))->toContain('id');
});
