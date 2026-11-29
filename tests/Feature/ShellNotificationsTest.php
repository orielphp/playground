<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Notifications\DatabaseNotifications;
use Oriel\Oriel\Notifications\Notification;

// The shell's v5 bell and slide over, fed by core's DatabaseNotifications for the signed in reader
// (here the `?as=` demo reader), and its writes acting on that reader's own rows only.

/** @return array<string, mixed>|null The shell's notifications prop on a page visited by `$url`. */
function shellNotifications(string $url): ?array
{
    $prop = null;

    test()->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$prop): void {
        $prop = $page->toArray()['props'][DatabaseNotifications::PROP] ?? null;
    });

    return $prop;
}

it('shares the reader\'s own notifications with the unread count and v5\'s polling, and nothing for a guest', function () {
    $reader = User::factory()->create(['email' => 'reader@example.com']);
    $other = User::factory()->create();
    Notification::make()->title('Order shipped')->success()->sendToDatabase($reader);
    Notification::make()->title('Not yours')->sendToDatabase($other);

    expect(shellNotifications('/shop'))->toBeNull();

    $shared = shellNotifications('/shop?as=reader@example.com');

    expect($shared['unread'])->toBe(1)
        ->and(array_column($shared['notifications'], 'title'))->toBe(['Order shipped'])
        ->and($shared['polling'])->toBe('30s')
        ->and($shared['urls'])->toBe(['markAllAsRead' => '/oriel/notifications/mark-all-as-read', 'clear' => '/oriel/notifications', 'close' => '/oriel/notifications/{id}', 'markAsRead' => '/oriel/notifications/{id}/mark-as-read', 'markAsUnread' => '/oriel/notifications/{id}/mark-as-unread', 'post' => '/oriel/notifications/{id}/actions/{action}']);
});

it('marks all read, clears and closes only the reader\'s own rows, refusing a guest and another reader\'s row', function () {
    $reader = User::factory()->create(['email' => 'reader@example.com']);
    $other = User::factory()->create();
    Notification::make()->title('Mine')->sendToDatabase($reader);
    Notification::make()->title('Theirs')->sendToDatabase($other);
    $theirs = $other->notifications()->sole();

    $this->post('/oriel/notifications/mark-all-as-read')->assertForbidden();
    $this->delete('/oriel/notifications')->assertForbidden();

    $this->get('/shop?as=reader@example.com');
    $this->post('/oriel/notifications/mark-all-as-read')->assertRedirect();
    expect($reader->unreadNotifications()->count())->toBe(0)->and($other->unreadNotifications()->count())->toBe(1);

    $this->delete("/oriel/notifications/{$theirs->id}")->assertNotFound();
    $this->delete('/oriel/notifications')->assertRedirect();

    expect($reader->notifications()->count())->toBe(0)
        ->and($other->notifications()->pluck('id')->all())->toBe([$theirs->id]);
});
