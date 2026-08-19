<?php

use App\Models\User;
use App\Models\WorkspaceSetting;
use App\Pages\OrielWorkspaceSettingsPage;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Inertia\Testing\AssertableInertia;

// ADR-0068: the non-navigating save, its authorization boundary, and the CSRF
// posture rule 6 says neither Pest layer can prove on its own.

/**
 * @return array{owner: User, other: User, setting: WorkspaceSetting}
 */
function workspaceFixture(): array
{
    $owner = User::factory()->create(['name' => 'Olive Owner']);
    $other = User::factory()->create(['name' => 'Someone Else']);

    $setting = WorkspaceSetting::create([
        'owner_id' => $owner->id,
        'name' => 'Design workspace',
        'notifications_enabled' => false,
        'visibility' => 'private',
        'seat_limit' => 10,
    ]);

    return ['owner' => $owner, 'other' => $other, 'setting' => $setting];
}

/** The body the renderer really sends: the whole form state, not one field. */
function workspaceBody(array $overrides = []): array
{
    return [
        'notifications_enabled' => true,
        'visibility' => 'team',
        'seat_limit' => 25,
        'saved_at' => '',
        ...$overrides,
    ];
}

// ---- The wire: the endpoint reaches the page ----

it('renders the save endpoint and both triggers on the form node', function (): void {
    workspaceFixture();

    $this->get('/oriel-workspace-settings')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page): void {
            $json = json_encode($page->toArray()['props']['envelope']);

            expect($json)->toContain('"save":{"url":"\/oriel-workspace-settings\/1\/save","method":"patch"}')
                ->and($json)->toContain('"savesOnChange":true')
                ->and($json)->toContain('"savesForm":true')
                // The decision never travels.
                ->and($json)->not->toContain('authorize');
        });
});

// ---- D3: the authorization boundary ----

it('writes when the acting reader owns the record', function (): void {
    ['owner' => $owner, 'setting' => $setting] = workspaceFixture();

    $this->actingAs($owner)
        ->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody())
        ->assertOk()
        ->assertJsonPath('oriel.notifications.0.title', 'Workspace saved');

    $setting->refresh();

    expect($setting->notifications_enabled)->toBeTrue()
        ->and($setting->visibility)->toBe('team')
        ->and($setting->seat_limit)->toBe(25);
});

it('refuses with a 403 when the acting reader does not own the record, and writes NOTHING', function (): void {
    ['other' => $other, 'setting' => $setting] = workspaceFixture();

    $this->actingAs($other)
        ->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody())
        ->assertStatus(403)
        ->assertJsonPath('oriel.notifications.0.title', 'Not saved');

    // The DB-level half. A 403 that still wrote would pass an assertion about the
    // status alone, which is the whole reason this is asserted on the record.
    $setting->refresh();

    expect($setting->notifications_enabled)->toBeFalse()
        ->and($setting->visibility)->toBe('private')
        ->and($setting->seat_limit)->toBe(10);
});

it('fails closed for a signed-out reader, because null is not true', function (): void {
    ['setting' => $setting] = workspaceFixture();

    $this->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody())
        ->assertStatus(403);

    expect($setting->fresh()->notifications_enabled)->toBeFalse();
});

it('applies the same check to the ordinary submit, not only to the save', function (): void {
    ['other' => $other, 'owner' => $owner, 'setting' => $setting] = workspaceFixture();

    $this->actingAs($other)
        ->post("/oriel-workspace-settings/{$setting->id}", workspaceBody())
        ->assertStatus(403);

    expect($setting->fresh()->visibility)->toBe('private');

    // The positive control beside the refusal: the same submit succeeds for the
    // owner, so the refusal is about the reader rather than about a broken route.
    $this->actingAs($owner)
        ->post("/oriel-workspace-settings/{$setting->id}", workspaceBody())
        ->assertRedirect();

    expect($setting->fresh()->visibility)->toBe('team');
});

// ---- D1: the scope bound ----

it('refuses the whole write for a key naming no field, and writes nothing', function (): void {
    ['owner' => $owner, 'setting' => $setting] = workspaceFixture();

    $this->actingAs($owner)
        ->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody(['owner_id' => 999]))
        ->assertStatus(403);

    $setting->refresh();

    expect($setting->owner_id)->toBe($owner->id)
        // And nothing else landed either: the refusal is whole, not partial.
        ->and($setting->visibility)->toBe('private');
});

it('drops the disabled answer field instead of persisting what the client echoed', function (): void {
    ['owner' => $owner, 'setting' => $setting] = workspaceFixture();

    // `saved_at` is not a column at all, so a write that did not drop it would
    // throw rather than fail an assertion. That is the strongest form this can take.
    $this->actingAs($owner)
        ->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody(['saved_at' => '09:99:99']))
        ->assertOk();

    expect($setting->fresh()->visibility)->toBe('team');
});

it('answers with the server-decided value the page writes back', function (): void {
    ['owner' => $owner, 'setting' => $setting] = workspaceFixture();

    $response = $this->actingAs($owner)
        ->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody())
        ->assertOk();

    expect($response->json('state.saved_at'))->toBe($setting->fresh()->updated_at?->format('H:i:s'));
});

// ---- ADR-0005: one validation authority for both transports ----

it('validates the save through the same FormRequest the submit uses', function (): void {
    ['owner' => $owner, 'setting' => $setting] = workspaceFixture();

    $this->actingAs($owner)
        ->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody(['visibility' => 'nonsense']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('visibility');

    $this->actingAs($owner)
        ->post("/oriel-workspace-settings/{$setting->id}", workspaceBody(['visibility' => 'nonsense']))
        ->assertStatus(302)
        ->assertSessionHasErrors('visibility');

    expect($setting->fresh()->visibility)->toBe('private');
});

it('accepts a body that omits a field the client legitimately did not render', function (): void {
    ['owner' => $owner, 'setting' => $setting] = workspaceFixture();

    $this->actingAs($owner)
        ->patchJson("/oriel-workspace-settings/{$setting->id}/save", ['notifications_enabled' => true])
        ->assertOk();

    $setting->refresh();

    expect($setting->notifications_enabled)->toBeTrue()
        ->and($setting->visibility)->toBe('private');
});

// ---- The construction guards, reached through the real page ----

it('builds the demo form without tripping any construction guard', function (): void {
    ['setting' => $setting] = workspaceFixture();

    $form = OrielWorkspaceSettingsPage::form($setting);

    expect($form->savableFieldNames())->toBe(['notifications_enabled', 'visibility', 'seat_limit'])
        ->and($form->declaredFieldNames())->toBe(['notifications_enabled', 'visibility', 'seat_limit', 'saved_at'])
        ->and($form->isSavableWithoutNavigating())->toBeTrue();
});

// ---- The demo viewer's own gate ----

it('resolves the acting reader from the session, armed from a GET', function (): void {
    ['owner' => $owner, 'setting' => $setting] = workspaceFixture();

    $this->get("/oriel-workspace-settings?as={$owner->email}")->assertOk();

    // The session now carries it, so the WRITE that follows is authorized without
    // the query string riding onto the PATCH (which it cannot: the endpoint's url
    // is built by the route).
    $this->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody())->assertOk();

    expect($setting->fresh()->visibility)->toBe('team');
});

it('refuses to impersonate outside the local and testing environments', function (): void {
    ['owner' => $owner] = workspaceFixture();

    // The allowlist, not a denylist: a staging or review box is not named
    // `production` and would otherwise have carried an authentication bypass.
    //
    // The property asserted is the IMPERSONATION, read off what the page says the
    // reader is, rather than off the status of a following write. Under an
    // unlisted environment Laravel's CSRF middleware also stops pretending, so a
    // tokenless write there answers 419 before authorization is ever consulted,
    // and a test reading that status would pass for a reason unrelated to this
    // gate (rule 11: assert the property that was observed).
    app()->detectEnvironment(fn (): string => 'staging');

    $this->get("/oriel-workspace-settings?as={$owner->email}")
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page): void {
            expect(json_encode($page->toArray()['props']['envelope']))
                ->toContain('nobody (signed out)');
        });
});

it('does impersonate under the testing environment, which is this gate\'s positive control', function (): void {
    ['owner' => $owner] = workspaceFixture();

    $this->get("/oriel-workspace-settings?as={$owner->email}")
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($owner): void {
            expect(json_encode($page->toArray()['props']['envelope']))
                ->toContain(sprintf('acting as %s, who owns this workspace', $owner->name));
        });
});

/**
 * ---- Rule 6: the CSRF posture ----
 *
 * Laravel disables CSRF verification for the whole testing environment
 * (PreventRequestForgery::runningUnitTests()), and Pest's browser server runs the
 * kernel in-process, so BOTH suites sit inside that exemption. The ADR-0033 cell
 * edit shipped green while 419ing on every real click for exactly this reason.
 *
 * These two re-enable the middleware for one request. They prove the ENDPOINT's
 * requirement; the renderer's compliance is proven in its own suite, and only the
 * live verification recorded with this feature covers both at once.
 */
function workspaceEnforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

it('refuses a save carrying no CSRF token, once the middleware is really running', function (): void {
    workspaceEnforceCsrf();

    ['owner' => $owner, 'setting' => $setting] = workspaceFixture();

    $this->actingAs($owner)
        ->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody())
        ->assertStatus(419);

    expect($setting->fresh()->visibility)->toBe('private');
});

it('accepts the same save when it carries the header the renderer sends', function (): void {
    workspaceEnforceCsrf();

    ['owner' => $owner, 'setting' => $setting] = workspaceFixture();

    // X-XSRF-TOKEN is what Inertia's HTTP client sets from the cookie, and the
    // cookie holds the ENCRYPTED, prefixed session token, so that is what this
    // reconstructs rather than taking the plain X-CSRF-TOKEN shortcut. The header
    // the renderer really sends is the one worth proving.
    $this->startSession();

    $encrypter = app('encrypter');
    $cookieValue = CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token();

    $this->actingAs($owner)
        ->withHeader('X-XSRF-TOKEN', $encrypter->encrypt($cookieValue, false))
        ->patchJson("/oriel-workspace-settings/{$setting->id}/save", workspaceBody())
        ->assertOk();

    expect($setting->fresh()->visibility)->toBe('team');
});
