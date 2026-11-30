<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use Oriel\Oriel\Page;

// A wizard step deferred inside a page form, at the request, on the real demo page. What the
// renderer does while the step is withheld (holds Next) is the browser suite's; this pins what
// each response carries and what the server does with a request that never saw the step.

/**
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function wizardDeferralHeaders(array $headers = []): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        ...$headers,
    ];
}

/** @return array<string, mixed> */
function wizardDeferralSteps(mixed $response): array
{
    $steps = [];
    $walk = function (array $node) use (&$walk, &$steps): void {
        if (($node['type'] ?? null) === 'step') {
            $steps[$node['key']] = $node;
        }

        foreach ($node['children'] ?? [] as $child) {
            $walk($child);
        }
    };
    $walk($response->assertOk()->json('props.envelope.schema'));

    return $steps;
}

it('withholds the Billing step on the first response, keeping its place in the strip', function (): void {
    $steps = wizardDeferralSteps($this->withHeaders(wizardDeferralHeaders())->getJson('/oriel-wizard-deferral'));

    expect(array_keys($steps))->toBe(['account', 'billing', 'confirm'])
        ->and($steps['billing']['props'])->toMatchArray(['label' => 'Billing', 'description' => 'Loaded when you reach it.', 'withheld' => 'visible'])
        ->and($steps['billing'])->not->toHaveKey('children')
        ->and($steps['account']['children'])->not->toBeEmpty()
        ->and($steps['confirm']['children'])->not->toBeEmpty();
});

it('sends the Billing fields on the partial that names the step', function (): void {
    $headers = wizardDeferralHeaders([
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
        Page::LOADED_HEADER => 'billing',
    ]);

    $steps = wizardDeferralSteps($this->withHeaders($headers)->getJson('/oriel-wizard-deferral'));

    expect($steps['billing']['props'])->not->toHaveKey('withheld')
        ->and(array_column(array_column($steps['billing']['children'], 'props'), 'name'))->toBe(['card', 'vat']);
});

it('still fails a submit that never saw the step, on the step\'s own field', function (): void {
    $this->from('/oriel-wizard-deferral')
        ->post('/oriel-wizard-deferral', ['email' => 'ada@example.test'])
        ->assertRedirect('/oriel-wizard-deferral')
        ->assertSessionHasErrors(['card']);

    $this->post('/oriel-wizard-deferral', ['email' => 'ada@example.test', 'card' => '4242424242424242'])
        ->assertRedirect('/oriel-wizard-deferral')
        ->assertSessionHasNoErrors();
});

it('gates Next on the step with a validate-only request scoped to its fields', function (): void {
    $scoped = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'card,card.*'];

    $this->withHeaders($scoped)->postJson('/oriel-wizard-deferral', ['email' => 'ada@example.test', 'card' => '12'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['card'])
        ->assertJsonMissingValidationErrors(['email']);

    $this->withHeaders($scoped)->postJson('/oriel-wizard-deferral', ['card' => '4242424242424242'])->assertNoContent();
});

it('places the order once every step is filled, and says so', function (): void {
    $this->from('/oriel-wizard-deferral')
        ->post('/oriel-wizard-deferral', ['email' => 'ada@example.com', 'card' => '4242424242424242'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/oriel-wizard-deferral')
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => count($n) === 1 && $n[0]['title'] === 'Order placed' && $n[0]['status'] === 'success');
});
