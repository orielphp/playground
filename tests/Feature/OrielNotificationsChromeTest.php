<?php

use App\Models\User;
use App\Support\DemoNotifiable;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Notifications\Notification;

// The server half of the notifications reader's table chrome, which the browser suite asserted
// through the page. The client half (the request each control makes) is the renderer's
// tests/retired-oriel-notifications.test.ts, fed the same props.

/** The notifications table node as the page sends it. */
function notificationsChromeTable(): array
{
    $props = null;

    test()->get('/oriel-notifications')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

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

    return $find($props['envelope']['schema'])['props'];
}

beforeEach(function () {
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL, 'name' => 'Ada Lovelace']);

    Notification::make()->title('Nightly backup finished')->sendToDatabase($demo);
});

it('sends search on blur with the table own placeholder', function () {
    $table = notificationsChromeTable();

    expect($table['search'])->toMatchArray(['enabled' => true, 'onBlur' => true, 'debounce' => 900])
        ->and($table['translations']['search'])->toBe('Find a notification');
});

it('declines the cross-page select-all and clears the selection after marking read', function () {
    $table = notificationsChromeTable();

    $bulk = collect($table['toolbarActions'])->firstWhere('props.label', 'Mark as read');

    expect($table['selectCurrentPageOnly'])->toBeTrue()
        ->and($bulk['props']['deselectRecordsAfterCompletion'])->toBeTrue();
});

it('sends the read-state ternary with its three labels', function () {
    $filter = collect(notificationsChromeTable()['filters'])->firstWhere('name', 'read');

    expect($filter)->toMatchArray([
        'type' => 'ternary',
        'label' => 'Read state',
        'trueLabel' => 'Already read',
        'falseLabel' => 'Still unread',
    ]);
});
