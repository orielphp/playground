<?php

declare(strict_types=1);

use App\Models\User;
use Oriel\Oriel\Notifications\Notification;

/**
 * Live notifications, driven against a fake Echo. There is no websocket server here: the fake is
 * installed on `window` after the first paint, and the shell picks it up when the server shares a
 * channel on the next visit (the broadcaster is configured then). What this proves is the shell's
 * wiring, not Laravel Echo, a broadcaster or `routes/channels.php`.
 */
const BROADCAST_FAKE_ECHO = <<<'JS'
    (() => {
        window.__echo = { subscribed: [], stopped: [], handlers: {} };
        window.Echo = {
            private(name) {
                window.__echo.subscribed.push(name);

                return {
                    listen(event, callback) {
                        (window.__echo.handlers[event] ??= []).push(callback);

                        return this;
                    },
                    stopListening(event, callback) {
                        window.__echo.stopped.push(event);
                        window.__echo.handlers[event] = (window.__echo.handlers[event] ?? []).filter((handler) => handler !== callback);

                        return this;
                    },
                };
            },
        };
        window.__echoFire = (event, payload) => (window.__echo.handlers[event] ?? []).forEach((callback) => callback(payload));
        return true;
    })()
    JS;

it('subscribes to the shared channel, draws a broadcast toast and reloads the bell on the database event', function () {
    $reader = User::factory()->create(['email' => 'reader@example.com']);
    config()->set('broadcasting.default', 'null');
    $page = withoutMotion(visit('/oriel-check?as=reader@example.com'));
    $bell = '[data-slot="shell-notifications-trigger"]';

    $page->assertAttribute($bell, 'aria-label', 'Notifications');
    $page->script(BROADCAST_FAKE_ECHO);

    // The channel arrives with the next visit, once a broadcaster is configured.
    config()->set('broadcasting.default', 'pusher');
    $page->click('a[data-slot="shell-item"][href="/oriel-notifications"]');
    $page->assertPathIs('/oriel-notifications');

    $channel = 'App.Models.User.'.$reader->getKey();
    eventually(fn () => expect($page->script('window.__echo.subscribed'))->toBe([$channel]));
    expect($page->script('Object.keys(window.__echo.handlers)'))->toBe(['.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated', '.database-notifications.sent']);

    $page->script(<<<'JS'
        window.__echoFire('.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated', { id: 'live-1', title: 'Live order', body: 'OR-1', status: 'success', format: 'oriel' })
        JS);
    $page->assertSee('Live order');

    // The broadcast stored nothing: the bell is still empty until the database event.
    $page->assertAttribute($bell, 'aria-label', 'Notifications');
    Notification::make()->title('Stored while you watched')->sendToDatabase($reader);
    $page->script("window.__echoFire('.database-notifications.sent', {})");

    eventually(fn () => expect($page->script('document.querySelector(\''.$bell.'\').getAttribute("aria-label")'))->toBe('Notifications, 1'));
});
