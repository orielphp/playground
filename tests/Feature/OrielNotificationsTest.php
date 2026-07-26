<?php

use App\Models\User;
use App\Support\DemoNotifiable;
use Illuminate\Notifications\DatabaseNotification as StoredNotification;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Notifications\Notification;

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
    $read = array_column(notificationTable('/oriel-notifications?filter[read]=1')['props']['rows'], 'data.title');
    $unread = array_column(notificationTable('/oriel-notifications?filter[read]=0')['props']['rows'], 'data.title');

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

it('renders the page with no users at all rather than failing on a missing notifiable', function () {
    // Every response shares the unread count, so an empty database must not be
    // a 500 on the welcome page either.
    expect(User::query()->count())->toBe(0);

    $this->get('/oriel-notifications')->assertOk();

    expect(notificationPageProps()['unreadCount'])->toBe(0);
});

it('leaves the row inert: no record url, so clicking a row goes nowhere', function () {
    $demo = notificationDemoUser();

    Notification::make()->title('One')->sendToDatabase($demo);

    // DB4: an Oriel payload carries no url (the actions that could are refused
    // on a database notification), so a row has nowhere to go and marking read
    // stays explicit.
    expect(notificationTable()['props']['rows'][0])->not->toHaveKey('_url');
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
