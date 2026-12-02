<?php

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Inertia\Testing\AssertableInertia;

// FusedGroup at the server: the members stay ordinary fields keyed by their own names, so the
// FormRequest rules, Precognition and the error bag work on `city` and `zip` as they would outside
// a group, and the group adds nothing to the transport.

function fgEnforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

function fgWithToken(): void
{
    test()->startSession();

    $encrypter = app('encrypter');

    test()->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));
}

it('sends each group as a fused-group node over ordinary field nodes', function () {
    $this->get(route('oriel-fused-group'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielPage')
            ->where('envelope.schema', function ($schema) {
                $page = json_decode(json_encode($schema), associative: true);
                $groups = $page['children'][0]['children'];

                expect(array_column($groups, 'type'))->toBe(['fused-group', 'fused-group', 'fused-group'])
                    ->and(array_column($groups[0]['children'], 'type'))->toBe(['text-input', 'select'])
                    ->and($groups[0]['props']['required'])->toBeTrue()
                    ->and($groups[0]['slots']['below-content'][0]['props']['content'])->toBe('Where the trip starts.')
                    ->and($groups[1])->not->toHaveKey('slots.below-content')
                    ->and($groups[1]['props']['columns'])->toBe(['md' => 3])
                    ->and($groups[1]['children'][0]['props']['columnSpan'])->toBe(2)
                    ->and($groups[2]['props']['inlineLabel'])->toBeTrue()
                    ->and($groups[2]['children'][0]['props'])->not->toHaveKey('inlineLabel');

                return true;
            }),
        );
});

it('answers a failing member with its own key, so the error lands on that member', function () {
    $this->from(route('oriel-fused-group'))
        ->post(route('oriel-fused-group.store'), ['city' => 'Kandy', 'zip' => '12'])
        ->assertRedirect(route('oriel-fused-group'))
        ->assertSessionHasErrors(['zip'])
        ->assertSessionDoesntHaveErrors(['city', 'country', 'area']);
});

it('stores nothing and redirects back on a valid submission, the positive control', function () {
    $this->from(route('oriel-fused-group'))
        ->post(route('oriel-fused-group.store'), ['city' => 'Kandy', 'zip' => '12345', 'country' => 'lk'])
        ->assertRedirect(route('oriel-fused-group'))
        ->assertSessionHasNoErrors();
});

it('validates one failing member through Precognition and answers only that member', function () {
    $response = $this->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => 'zip'])
        ->postJson(route('oriel-fused-group.store'), ['zip' => '12']);

    $response->assertStatus(422);

    expect(array_keys($response->json('errors')))->toBe(['zip']);

    // The same request for a member that passes: validate-only answers 204, with the failing
    // member present in the body but not asked for.
    $this->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => 'area'])
        ->postJson(route('oriel-fused-group.store'), ['zip' => '12', 'area' => 'Fort'])
        ->assertStatus(204);
});

it('refuses the form post without a CSRF token once the middleware is really running, and takes it with one', function () {
    fgEnforceCsrf();

    $this->post(route('oriel-fused-group.store'), ['city' => 'Kandy'])->assertStatus(419);

    fgEnforceCsrf();
    fgWithToken();

    $this->post(route('oriel-fused-group.store'), ['city' => 'Kandy'])->assertRedirect();
});

it('refuses a country the page does not offer and a stay that ends before it starts, from the fields and the one cross field rule', function () {
    $this->postJson(route('oriel-fused-group.store'), ['city' => 'Kandy', 'country' => 'xx', 'from' => '2026-12-10', 'to' => '2026-12-01'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['country', 'to']);

    $this->postJson(route('oriel-fused-group.store'), ['city' => str_repeat('k', 81), 'area' => str_repeat('a', 81)])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['city', 'area']);

    $this->postJson(route('oriel-fused-group.store'), ['city' => 'Kandy', 'country' => 'in', 'from' => '2026-12-01', 'to' => '2026-12-10'])->assertRedirect();
});
