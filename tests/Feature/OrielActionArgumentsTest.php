<?php

use App\Http\Middleware\HandleInertiaRequests;
use Oriel\Oriel\Actions\SealedArguments;

/*
 * ADR-0117: v5's arguments on /oriel-actions. Every "Notify by" button is one action built per
 * channel, posting to one handler that reads the channel back through the action; the note modal's
 * second submit posts its own arguments over the modal's. The seal is sealed to the route, so a
 * changed or borrowed one is refused before the handler reads it.
 */

/** @return array<string, mixed>|null */
function argumentsNode(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = argumentsNode($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<string, mixed> */
function argumentsEnvelope(mixed $test): array
{
    return $test->get('/oriel-actions', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request())])->assertOk()->json('props.envelope');
}

function argumentsSealOf(array $envelope, string $key): string
{
    return argumentsNode($envelope, $key)['props']['arguments'];
}

it('serves every channel from one handler, reading the channel off the button that was pressed', function (string $key, string $title) {
    $seal = argumentsSealOf(argumentsEnvelope($this), $key);

    $this->from('/oriel-actions')
        ->post('/oriel-actions/notify-by', [SealedArguments::REQUEST_KEY => $seal])
        ->assertRedirect('/oriel-actions')
        ->assertSessionHas('oriel::notifications', fn (array $notifications): bool => end($notifications)['title'] === $title);
})->with([
    'email' => ['notify-by-email', 'Sent by email'],
    'text message' => ['notify-by-sms', 'Sent by text message'],
]);

it('refuses a channel the reader changed, and one borrowed from the note modal\'s route', function () {
    $envelope = argumentsEnvelope($this);
    [$body, $mac] = explode('.', argumentsSealOf($envelope, 'notify-by-email'));
    $changed = rtrim(strtr(base64_encode('{"channel":"fax"}'), '+/', '-_'), '=').'.'.$mac;

    $this->from('/oriel-actions')
        ->post('/oriel-actions/notify-by', [SealedArguments::REQUEST_KEY => $changed])
        ->assertRedirect('/oriel-actions')
        ->assertSessionHasErrors(SealedArguments::REQUEST_KEY)
        ->assertSessionMissing('oriel::notifications');

    $this->from('/oriel-actions')
        ->post('/oriel-actions/notify-by', [SealedArguments::REQUEST_KEY => argumentsSealOf($envelope, 'createAnother')])
        ->assertSessionHasErrors(SealedArguments::REQUEST_KEY);
});

it('tells the note\'s two submits apart by the second\'s own arguments', function () {
    $envelope = argumentsEnvelope($this);

    $this->from('/oriel-actions')
        ->post('/oriel-actions/note', ['body' => 'Call the venue', SealedArguments::REQUEST_KEY => argumentsSealOf($envelope, 'createAnother')])
        ->assertSessionHas('oriel::notifications', fn (array $notifications): bool => end($notifications)['title'] === 'Note saved. Add the next one.');

    // The modal's own submit carries no seal: the note declares no arguments of its own.
    expect(argumentsNode($envelope, 'new-note')['props'])->not->toHaveKey('arguments');

    $this->from('/oriel-actions')
        ->post('/oriel-actions/note', ['body' => 'Call the venue'])
        ->assertSessionHas('oriel::notifications', fn (array $notifications): bool => end($notifications)['title'] === 'Note saved.');
});
