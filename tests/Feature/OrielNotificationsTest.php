<?php

use App\Models\User;
use App\Support\DemoNotifiable;
use App\Tables\NotificationsTable;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification as StoredNotification;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * ADR-0035 N5 as built: the database-notifications reader, composed from a
 * Table, a ternary filter, a bulk action, and a toolbar action. These pins are
 * about the reader's behaviour and, above all, about its SCOPE.
 */

/** The demo account the reader is scoped to, plus a second notifiable beside it. */
function notificationDemoUser(): User
{
    return User::factory()->create(['email' => DemoNotifiable::EMAIL, 'name' => 'Ada Lovelace']);
}

function notificationOtherUser(): User
{
    return User::factory()->create(['email' => 'mallory@example.com', 'name' => 'Mallory']);
}

/** @return array<string, mixed> The Inertia props of the notifications page. */
function notificationPageProps(string $url = '/oriel-notifications'): array
{
    $captured = null;

    test()->get($url)
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props'];
        });

    return $captured;
}

/** The rendered table node of the notifications page. */
function notificationTable(string $url = '/oriel-notifications'): array
{
    $find = function (array $node) use (&$find): ?array {
        if (($node['type'] ?? null) === 'table') {
            return $node;
        }

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            foreach ($children as $child) {
                if (($found = $find($child)) !== null) {
                    return $found;
                }
            }
        }

        return null;
    };

    return $find(notificationPageProps($url)['envelope']['schema']);
}

it('lists only the demo notifiable rows, never another notifiable one', function () {
    // ---- THE SECURITY PIN ----
    // A notifications table holds every recipient's rows in one place. A reader
    // that queries the table instead of the relation shows one person another
    // person's notifications, which is exactly the leak the docs warn about.
    $demo = notificationDemoUser();
    $other = notificationOtherUser();

    Notification::make()->title('Yours')->sendToDatabase($demo);
    Notification::make()->title('Not yours')->sendToDatabase($other);

    $titles = array_column(notificationTable()['props']['rows'], 'data.title');

    expect($titles)->toBe(['Yours']);
});

it('never resolves another notifiable row through a bulk mark-as-read either', function () {
    // The same boundary on the write side: the route re-resolves through the
    // scoped table, so posting a foreign uuid marks nothing.
    $demo = notificationDemoUser();
    $other = notificationOtherUser();

    Notification::make()->title('Yours')->sendToDatabase($demo);
    Notification::make()->title('Not yours')->sendToDatabase($other);

    $foreign = $other->notifications()->sole();

    $this->post('/oriel-notifications/read', ['mode' => 'explicit', 'records' => [$foreign->getKey()]])
        ->assertRedirect();

    expect($foreign->fresh()->read_at)->toBeNull();
});

it('scopes to Oriel format rows, leaving another notification kind in the table alone', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('Yours')->sendToDatabase($demo);

    // Something else in the same table: a queued receipt, a package's own
    // notification. It has no title to show and must not be rendered.
    $demo->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\Notifications\SomethingElse',
        'data' => ['invoice' => 42],
    ]);

    expect(array_column(notificationTable()['props']['rows'], 'data.title'))->toBe(['Yours']);
});

it('reads the payload through dot paths and orders unread first', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('Read one')->info()->sendToDatabase($demo);
    $demo->notifications()->sole()->markAsRead();

    Notification::make()->title('Unread one')->body('Details here.')->success()->sendToDatabase($demo);

    $rows = notificationTable()['props']['rows'];

    // read_at IS NULL sorts lowest ascending in both SQLite and MySQL, so the
    // default sort puts unread first with no special-casing.
    expect(array_column($rows, 'data.title'))->toBe(['Unread one', 'Read one'])
        ->and($rows[0]['data.body'])->toBe('Details here.')
        ->and($rows[0]['data.status'])->toMatchArray(['value' => 'Success'])
        ->and($rows[0]['read_at'])->toMatchArray(['value' => 'Unread'])
        ->and($rows[1]['read_at'])->toMatchArray(['value' => 'Read']);
});

it('derives the unread count on the server, and it matches the rows', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('One')->sendToDatabase($demo);
    Notification::make()->title('Two')->sendToDatabase($demo);
    Notification::make()->title('Three')->sendToDatabase($demo);
    $demo->notifications()->where('data->title', 'Three')->sole()->markAsRead();

    $props = notificationPageProps();

    expect($props['unreadCount'])->toBe(2)
        // The app-level badge rides the app's OWN shared prop (DB5), not
        // anything Oriel ships.
        ->and($props['unreadNotifications'])->toBe(2);
});

it('excludes another notifiable rows from the unread count', function () {
    $demo = notificationDemoUser();
    $other = notificationOtherUser();

    Notification::make()->title('Yours')->sendToDatabase($demo);
    Notification::make()->title('Not yours')->sendToDatabase($other);
    Notification::make()->title('Also not yours')->sendToDatabase($other);

    expect(notificationPageProps()['unreadCount'])->toBe(1);
});

it('marks the selected rows read, flashes, and drops the count', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('One')->sendToDatabase($demo);
    Notification::make()->title('Two')->sendToDatabase($demo);
    Notification::make()->title('Three')->sendToDatabase($demo);

    $keys = $demo->notifications()->whereIn('data->title', ['One', 'Two'])->pluck('id')->all();

    $this->post('/oriel-notifications/read', ['mode' => 'explicit', 'records' => $keys])
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', function (array $flashed): bool {
            return $flashed[0]['title'] === '2 notifications marked as read'
                && $flashed[0]['status'] === 'success';
        });

    expect($demo->unreadNotifications()->count())->toBe(1)
        ->and($demo->notifications()->where('data->title', 'Three')->sole()->read_at)->toBeNull()
        ->and(notificationPageProps()['unreadCount'])->toBe(1);
});

it('counts only the rows it actually changed, so a re-mark reports nothing', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('One')->sendToDatabase($demo);
    $key = $demo->notifications()->sole()->getKey();

    $this->post('/oriel-notifications/read', ['mode' => 'explicit', 'records' => [$key]]);

    $this->post('/oriel-notifications/read', ['mode' => 'explicit', 'records' => [$key]])
        // The first POST's flash is still alive during the second (nothing
        // consumed it, since the redirect was never followed), so the new one is
        // appended rather than alone. Ordinary ADR-0007 channel behaviour.
        ->assertSessionHas('oriel::notifications', function (array $flashed): bool {
            return end($flashed)['title'] === '0 notifications marked as read';
        });
});

it('resolves a mode=all bulk mark through the scoped table, honouring the exclude list', function () {
    $demo = notificationDemoUser();
    $other = notificationOtherUser();

    Notification::make()->title('One')->sendToDatabase($demo);
    Notification::make()->title('Two')->sendToDatabase($demo);
    Notification::make()->title('Three')->sendToDatabase($demo);
    Notification::make()->title('Not yours')->sendToDatabase($other);

    $keep = $demo->notifications()->where('data->title', 'Two')->sole()->getKey();

    $this->post('/oriel-notifications/read', ['mode' => 'all', 'deselected' => [$keep]])
        ->assertRedirect();

    expect($demo->unreadNotifications()->pluck('data')->pluck('title')->all())->toBe(['Two'])
        // The other notifiable never entered the resolution.
        ->and($other->unreadNotifications()->count())->toBe(1);
});

it('narrows a mode=all bulk mark by the active filter, riding the query string', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('Alpha')->sendToDatabase($demo);
    Notification::make()->title('Beta')->sendToDatabase($demo);

    // The searchable dot-path column: the term compiles to data->title.
    $this->post('/oriel-notifications/read?search=Alpha', ['mode' => 'all'])->assertRedirect();

    expect($demo->unreadNotifications()->pluck('data')->pluck('title')->all())->toBe(['Beta']);
});

it('marks every unread row through the toolbar action, and only the unread ones', function () {
    $demo = notificationDemoUser();
    $other = notificationOtherUser();

    Notification::make()->title('One')->sendToDatabase($demo);
    Notification::make()->title('Two')->sendToDatabase($demo);
    Notification::make()->title('Not yours')->sendToDatabase($other);

    $already = $demo->notifications()->where('data->title', 'One')->sole();
    $already->markAsRead();
    $stamp = $already->fresh()->read_at;

    $this->post('/oriel-notifications/read-all')
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', function (array $flashed): bool {
            return $flashed[0]['title'] === '1 notification marked as read';
        });

    expect($demo->unreadNotifications()->count())->toBe(0)
        // The already-read row keeps its original stamp rather than being
        // restamped, which is what "only the unread ones" has to mean.
        ->and($demo->notifications()->where('data->title', 'One')->sole()->read_at->equalTo($stamp))->toBeTrue()
        ->and($other->unreadNotifications()->count())->toBe(1);
});

it('narrows correctly through the read-state ternary filter', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('Read one')->sendToDatabase($demo);
    Notification::make()->title('Unread one')->sendToDatabase($demo);
    $demo->notifications()->where('data->title', 'Read one')->sole()->markAsRead();

    $all = array_column(notificationTable()['props']['rows'], 'data.title');
    $read = array_column(notificationTable('/oriel-notifications?filter[read][value]=1')['props']['rows'], 'data.title');
    $unread = array_column(notificationTable('/oriel-notifications?filter[read][value]=0')['props']['rows'], 'data.title');

    expect($all)->toBe(['Unread one', 'Read one'])
        ->and($read)->toBe(['Read one'])
        ->and($unread)->toBe(['Unread one']);
});

it('searches the payload title through the dot-path arrow form', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('Nightly backup finished')->sendToDatabase($demo);
    Notification::make()->title('Deployment failed')->sendToDatabase($demo);

    expect(array_column(notificationTable('/oriel-notifications?search=backup')['props']['rows'], 'data.title'))
        ->toBe(['Nightly backup finished']);
});

// ORDERING COMPOSITION (ADR-0038 Q1 and Q2). The inbox says what it wants now:
// unread first, newest within, stated over the relation Laravel hands it rather
// than over a builder stripped bare with reorder() first.

/**
 * Four rows whose RECEIVED order deliberately disagrees with the inbox order:
 * the newest row is read, so a base ->latest() winning would put it first.
 */
function notificationOrderingFixture(): User
{
    $demo = notificationDemoUser();

    foreach (['Oldest read', 'Older unread', 'Newer unread', 'Newest read'] as $index => $title) {
        Notification::make()->title($title)->sendToDatabase($demo);

        $demo->notifications()->where('data->title', $title)->sole()->forceFill([
            'created_at' => '2026-07-2'.($index + 1).' 09:00:00',
            // Both read rows share ONE read_at, so the read group is a genuine
            // tie on the primary sort and only the declared created_at desc
            // tiebreaker can order it. A per-row read_at would let the primary
            // decide and prove nothing about the secondary.
            'read_at' => str_contains($title, 'read') && ! str_contains($title, 'unread')
                ? '2026-07-26 10:00:00'
                : null,
        ])->save();
    }

    return $demo;
}

it('orders unread first and newest within, over the relation own latest()', function () {
    notificationOrderingFixture();

    $titles = array_column(notificationTable()['props']['rows'], 'data.title');

    // Unread group first, newest inside it; then the read group, newest inside
    // it. If the relation's ->latest() still owned the first ORDER BY slot, this
    // would read ['Newest read', 'Newer unread', 'Older unread', 'Oldest read'],
    // which is what the reorder() workaround existed to prevent.
    expect($titles)->toBe(['Newer unread', 'Older unread', 'Newest read', 'Oldest read']);
});

it('keeps the declared secondary order under a clicked sort', function () {
    notificationOrderingFixture();

    // Read state descending: read rows first (their read_at is not null), then
    // the two unread rows, which TIE on read_at and are separated only by the
    // declared created_at desc tiebreaker.
    $titles = array_column(notificationTable('/oriel-notifications?sort=-read_at')['props']['rows'], 'data.title');

    expect($titles)->toBe(['Newest read', 'Oldest read', 'Newer unread', 'Older unread']);

    // And the wire reports the reader's own sort, not the tiebreaker beneath it.
    expect(notificationTable('/oriel-notifications?sort=-read_at')['props']['sort'])
        ->toBe(['column' => 'read_at', 'direction' => 'desc']);
});

it('orders the read rows by when they ARRIVED, which a tiebreaker could not reach', function () {
    // THE PIN THAT CHANGED SIDES (ADR-0045). Under ADR-0038's composite order
    // this asserted the limitation: a tiebreaker breaks a TIE, so created_at
    // reached the unread rows (all null on read_at) and never the read ones (all
    // distinct), which listed the read group by when it was READ. The fixture is
    // deliberately unchanged, because it is the fixture that exposed the gap:
    // two read rows with DISTINCT read_at, whose read order and arrival order
    // disagree. nullsFirst() ranks on null-ness alone, so created_at desc now
    // reaches every row and the expectation inverts.
    $demo = notificationDemoUser();

    foreach (['Read last' => ['2026-07-24 09:00:00', '2026-07-26 12:00:00'], 'Read first' => ['2026-07-21 09:00:00', '2026-07-26 08:00:00']] as $title => [$createdAt, $readAt]) {
        Notification::make()->title($title)->sendToDatabase($demo);
        $demo->notifications()->where('data->title', $title)->sole()
            ->forceFill(['created_at' => $createdAt, 'read_at' => $readAt])->save();
    }

    // By arrival, newest first. "Read last" was received LATER (2026-07-24) and
    // read later; "Read first" arrived earlier and was read earlier. Under the
    // old order this read ['Read first', 'Read last'].
    expect(array_column(notificationTable()['props']['rows'], 'data.title'))
        ->toBe(['Read last', 'Read first']);
});

it('reaches the read group with the secondary, which is the whole of what nullsFirst bought', function () {
    // The positive control for the pin above, and the sharpest statement of the
    // difference: one fixture, both orders, asserted against each other. A table
    // declaring the OLD composite pair still lists the read group by read time,
    // because that behaviour was never a bug in the pair; it was the pair's
    // ceiling. The inbox's own declaration clears it.
    $demo = notificationDemoUser();

    foreach (['Arrived later, read later' => ['2026-07-24 09:00:00', '2026-07-26 12:00:00'], 'Arrived earlier, read earlier' => ['2026-07-21 09:00:00', '2026-07-26 08:00:00']] as $title => [$createdAt, $readAt]) {
        Notification::make()->title($title)->sendToDatabase($demo);
        $demo->notifications()->where('data->title', $title)->sole()
            ->forceFill(['created_at' => $createdAt, 'read_at' => $readAt])->save();
    }

    $titles = static fn (Table $table): array => array_column(
        $table->toNode()['props']['rows'],
        'data.title',
    );

    $plainPair = Table::make('notifications')
        ->query(NotificationsTable::query())
        ->columns([TextColumn::make('data.title'), TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
        ->defaultSort(['read_at' => 'asc', 'created_at' => 'desc']);

    $expression = Table::make('notifications')
        ->query(NotificationsTable::query())
        ->columns([TextColumn::make('data.title'), TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
        ->defaultSort([SortExpression::nullness('read_at'), 'created_at' => 'desc']);

    expect($titles($plainPair))->toBe(['Arrived earlier, read earlier', 'Arrived later, read later'])
        ->and($titles($expression))->toBe(['Arrived later, read later', 'Arrived earlier, read earlier']);
});

it('applies no ordering to the mode=all resolution, and the same keys either way', function () {
    // ADR-0045 O3 on the real scoped table. Ordering is absent from the
    // resolution path rather than omitted from it by convention, so an
    // expression default cannot change which rows a bulk action reaches.
    notificationOrderingFixture();

    $resolved = NotificationsTable::make();

    // The BASE query's own ->latest() is still there, and correctly so: ADR-0038
    // O1 says the table takes ownership only when it resolves an order, and
    // resolution never resolves one. What must be absent is the TABLE's order,
    // which is the thing that could have drifted between the two paths.
    $resolvedSql = $resolved->filteredQuery(new Request)?->toSql() ?? '';

    expect($resolvedSql)->toContain('order by "created_at" desc')
        ->and($resolvedSql)->not->toContain('case when');

    // The positive control: the rendered page DOES order by the expression.
    expect(array_column(notificationTable()['props']['rows'], 'data.title'))
        ->toBe(['Newer unread', 'Older unread', 'Newest read', 'Oldest read']);

    // And the resolved key set matches an identical table with no order at all.
    $unordered = Table::make('notifications')
        ->query(NotificationsTable::query())
        ->columns([TextColumn::make('data.title')])
        ->selectable();

    expect($resolved->matchingKeys(new Request))
        ->toEqualCanonicalizing($unordered->matchingKeys(new Request))
        ->toHaveCount(4);
});

it('keeps the ordering through an active filter', function () {
    notificationOrderingFixture();

    $unread = array_column(notificationTable('/oriel-notifications?filter[read][value]=0')['props']['rows'], 'data.title');

    expect($unread)->toBe(['Newer unread', 'Older unread']);
});

it('cannot reach another notifiable row through the search either', function () {
    // ---- THE SCOPING PIN FOR SEARCH (ADR-0038 Q4) ----
    // The search appends an OR set across every searchable column. Ungrouped,
    // it would OR past the relation's morph constraint, and one reader's search
    // would surface another reader's notifications: the same leak as querying
    // the table instead of the relation, arriving through a different door.
    $demo = notificationDemoUser();
    $other = notificationOtherUser();

    Notification::make()->title('Backup finished for you')->sendToDatabase($demo);
    Notification::make()->title('Backup finished for Mallory')->sendToDatabase($other);

    $titles = array_column(notificationTable('/oriel-notifications?search=Backup')['props']['rows'], 'data.title');

    expect($titles)->toBe(['Backup finished for you']);

    // Positive control 1: the term genuinely matches inside the scope, so the
    // single row above is a match and not a search that matched nothing.
    expect(array_column(notificationTable('/oriel-notifications?search=for you')['props']['rows'], 'data.title'))
        ->toBe(['Backup finished for you']);

    // Positive control 2: the excluded row exists and is reachable by its own
    // notifiable, so its absence above is the scope holding rather than the
    // fixture missing.
    expect($other->notifications()->where('data->title', 'like', '%Backup%')->count())->toBe(1);

    // And a term matching ONLY the other notifiable's row returns nothing here.
    // An empty row list is OMITTED from the wire by canonical minimisation
    // (ADR-0002), so absence of the key IS the empty page.
    expect(notificationTable('/oriel-notifications?search=Mallory')['props']['rows'] ?? [])->toBe([]);
});

it('cannot reach another notifiable row through a mode=all search either', function () {
    // The ADR-0022 twin of the pin above: the bulk route re-resolves the
    // selection through filteredQuery(), which runs the same search applier.
    $demo = notificationDemoUser();
    $other = notificationOtherUser();

    Notification::make()->title('Backup finished for you')->sendToDatabase($demo);
    Notification::make()->title('Backup finished for Mallory')->sendToDatabase($other);

    $this->post('/oriel-notifications/read?search=Backup', ['mode' => 'all', 'deselected' => []])
        ->assertRedirect();

    expect($demo->notifications()->sole()->fresh()->read_at)->not->toBeNull()
        ->and($other->notifications()->sole()->fresh()->read_at)->toBeNull();
});

it('renders the page with no users at all rather than failing on a missing notifiable', function () {
    // Every response shares the unread count, so an empty database must not be
    // a 500 on the welcome page either.
    expect(User::query()->count())->toBe(0);

    $this->get('/oriel-notifications')->assertOk();

    expect(notificationPageProps()['unreadCount'])->toBe(0);
});

// SUPERSEDED 2026-07-26 by ADR-0034 L1. This pin previously asserted the row
// had NO _url at all, on the DB4 reasoning that an Oriel payload carries no url
// so a row has nowhere to go. Columns-layout mode gave the row an anchor, which
// needed a destination, so the demo grew a read-only detail page and the row now
// links to it. The half of DB4 that mattered is unchanged and is asserted below:
// opening a notification does not mark it read.
it('links the row to its own detail page, and opening one does not mark it read', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('One')->sendToDatabase($demo);

    $id = StoredNotification::query()->sole()->id;

    expect(notificationTable()['props']['rows'][0]['_url'])->toBe('/oriel-notifications/'.$id);

    $this->get('/oriel-notifications/'.$id)->assertOk();

    expect(StoredNotification::query()->sole()->read_at)->toBeNull();
});

it('never resolves another notifiable row through the detail page either', function () {
    // THE SECURITY PIN, extended to the new read path. The detail page resolves
    // through NotificationsTable::query(), so a guessed id belonging to someone
    // else 404s instead of rendering. A page reaching for
    // DatabaseNotification::findOrFail() would pass every other test in this
    // file and leak.
    notificationDemoUser();

    $other = User::factory()->create(['email' => 'someone-else@example.test']);
    Notification::make()->title('Not for the demo account')->sendToDatabase($other);

    $foreign = StoredNotification::query()->sole()->id;

    $this->get('/oriel-notifications/'.$foreign)->assertNotFound();
});

it('emits the columns-layout envelope: a container tree, not a flat column list', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('One')->body('Detail.')->success()->sendToDatabase($demo);

    $props = notificationTable()['props'];

    expect($props['columnsLayout'])->toBeTrue();

    // Two top-level nodes, both containers: the Split and the collapsed Panel.
    expect($props['columns'])->toHaveCount(2);

    [$split, $panel] = $props['columns'];

    expect($split['type'])->toBe('split')
        ->and($split['from'])->toBe('sm')
        ->and($panel['type'])->toBe('panel')
        ->and($panel['collapsible'])->toBeTrue()
        ->and($panel['collapsed'])->toBeTrue();

    // The Split holds two Stacks, and the trailing one opts out of growing.
    expect($split['children'])->toHaveCount(2)
        ->and($split['children'][0]['type'])->toBe('stack')
        ->and($split['children'][0]['space'])->toBe(1)
        ->and($split['children'][1]['align'])->toBe('end')
        ->and($split['children'][1]['grow'])->toBeFalse();

    // The row shape is still flat and keyed by column, containers or not: the
    // tree describes layout, never the data (L2).
    expect(array_keys($props['rows'][0]))
        ->toBe(['_key', 'data.title', 'data.body', 'read_at', 'created_at', 'data.status', 'id', '_url']);
});

it('offers the sort control instead of a header, because the header is gone', function () {
    notificationDemoUser();

    $props = notificationTable()['props'];

    // The sortable columns are nested two containers deep and still reach the
    // whitelist, and the chrome the control needs rides along with them.
    expect($props['translations'])->toHaveKey('sortBy')
        ->and($props['translations'])->toHaveKey('sortDirection')
        // The disclosure's own string, riding the one collapsible container.
        ->and($props['translations'])->toHaveKey('toggleRowDetails');
});

it('stores exactly the payload the reader reads', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('Nightly backup finished')->body('All good.')->success()->sendToDatabase($demo);

    $row = StoredNotification::query()->sole();

    expect($row->data)->toBe([
        'title' => 'Nightly backup finished',
        'body' => 'All good.',
        'status' => 'success',
        'duration' => 'persistent',
        'format' => 'oriel',
    ]);
});

it('returns to the expression default once the reader clears the sort', function () {
    // The round trip rule 11 asks for, on the founding consumer: the expression
    // order is what the table resolves whenever the request carries no sort,
    // not something that only holds on a first render.
    notificationOrderingFixture();

    $titles = static fn (string $url): array => array_column(notificationTable($url)['props']['rows'], 'data.title');

    $default = ['Newer unread', 'Older unread', 'Newest read', 'Oldest read'];

    expect($titles('/oriel-notifications'))->toBe($default)
        ->and($titles('/oriel-notifications?sort=-read_at'))->not->toBe($default)
        ->and($titles('/oriel-notifications?sort='))->toBe($default);
});
