<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Pages\OrielReactivePage;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Page;

/**
 * Hidden fields, at the layer that owns them.
 *
 * The question "what happens to a field the schema is hiding" has two halves, and both are
 * server-side facts:
 *
 *   1. It is not on the wire, so the browser has no such field to submit.
 *   2. Its rules do not run, because the FormRequest scopes them with
 *      Rule::excludeIf against the same value the condition reads.
 *
 * Neither needs a browser, and asserting them here is more honest than asserting them through one:
 * a browser test can only observe what the client happened to send, where this observes what the
 * server will accept from any client, which is the property that matters because the server never
 * trusts the client's verdict.
 */

/**
 * Names the billing account form, whose action is its name: the page hands posted state to the
 * form it names.
 *
 * @return array<string, mixed>
 */
function reactivePayload(array $state, ?string $updated = null): array
{
    return [Page::REACTIVE_KEY => ['state' => $state, 'updated' => $updated, Page::REACTIVE_FORM_KEY => '/oriel-reactive/submit']];
}

function reactiveFieldNames(array $node): array
{
    $names = [];

    if (isset($node['props']['name']) && is_string($node['props']['name'])) {
        $names[] = $node['props']['name'];
    }

    foreach ($node['children'] ?? [] as $child) {
        $names = [...$names, ...reactiveFieldNames($child)];
    }

    foreach ($node['slots'] ?? [] as $slot) {
        foreach ($slot as $child) {
            $names = [...$names, ...reactiveFieldNames($child)];
        }
    }

    return $names;
}

function reEvaluate(array $state, ?string $updated = null): array
{
    $response = test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->postJson('/oriel-reactive/'.Page::REACTIVE_SEGMENT, reactivePayload($state, $updated))->assertOk();

    return reactiveFieldNames($response->json('props.envelope.schema'));
}

it('rebuilds the schema for the branch the posted state names', function () {
    expect(reEvaluate(['type' => 'company']))
        ->toContain('company_name')
        ->toContain('vat_number')
        ->not->toContain('full_name');
});

it('rebuilds the other branch for the other state', function () {
    expect(reEvaluate(['type' => 'individual']))
        ->toContain('full_name')
        ->not->toContain('company_name')
        ->not->toContain('vat_number');
});

it('serves the re-evaluation from the page itself', function () {
    // Both verbs reach the same Page class, which is what keeps the middleware and
    // the authorization identical by construction rather than by two lists.
    $route = Route::getRoutes()
        ->getByName('oriel-reactive.oriel-reactive');

    expect($route)->not->toBeNull()
        ->and($route->getActionName())->toBe(OrielReactivePage::class.'@__invoke')
        ->and($route->methods())->toContain('POST');
});

it('runs a server side hook and reports what it wrote', function () {
    $response = test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->postJson(
        '/oriel-reactive/'.Page::REACTIVE_SEGMENT,
        reactivePayload(['country' => 'fr', 'currency' => ''], 'country'),
    )->assertOk();

    $schema = $response->json('props.envelope.schema');

    $walk = function (array $node) use (&$walk): ?array {
        if (($node['type'] ?? null) === 'form') {
            return $node;
        }

        foreach ([...($node['children'] ?? []), ...array_merge(...array_values($node['slots'] ?? []) ?: [[]])] as $child) {
            $found = $walk($child);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    };

    // The written path is announced, because the client must overwrite exactly this
    // and nothing else: re-asserting every default would discard a keystroke that
    // raced the request.
    expect($walk($schema)['props']['reactiveWrites'])->toBe(['currency']);
});

it('announces no writes when no hook ran', function () {
    // The positive control for the assertion above.
    $response = test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->postJson('/oriel-reactive/'.Page::REACTIVE_SEGMENT, reactivePayload(['type' => 'company'], 'type'))->assertOk();

    expect(json_encode($response->json('props.envelope.schema')))->not->toContain('reactiveWrites');
});

// The validation posture. The server accepts a payload that omits the hidden branch, and refuses
// one that omits the visible branch.

it('accepts a submit with no company fields on the individual branch', function () {
    test()->post('/oriel-reactive/submit', [
        'type' => 'individual',
        'full_name' => 'Ada Lovelace',
    ])->assertSessionHasNoErrors()->assertRedirect();
});

it('accepts a submit with no individual field on the company branch', function () {
    test()->post('/oriel-reactive/submit', [
        'type' => 'company',
        'company_name' => 'Ada Computing Ltd',
    ])->assertSessionHasNoErrors()->assertRedirect();
});

it('still requires the field the chosen branch shows', function () {
    // Rule::excludeIf scopes the rule, it does not delete it: the branch that IS
    // shown is still required, which is the half a scoping mistake would silently
    // remove.
    test()->post('/oriel-reactive/submit', ['type' => 'company'])
        ->assertSessionHasErrors('company_name');

    test()->post('/oriel-reactive/submit', ['type' => 'individual'])
        ->assertSessionHasErrors('full_name');
});

it('never reports an error on a field the reader could not see', function () {
    // THE CONTRACT, asserted directly: a form may never hide a validation failure.
    // Submitting the individual branch must not produce a verdict about a company
    // field, because there would be nothing on screen to draw it on.
    test()->post('/oriel-reactive/submit', ['type' => 'individual', 'full_name' => 'Ada'])
        ->assertSessionDoesntHaveErrors(['company_name', 'vat_number']);
});

// After a submit the page redirects to itself, not wherever the client last visited. A live()
// choice on this page (choosing the account type) sends the browser on an Inertia visit to the
// reactive re-evaluation endpoint, a POST-only route (Page::route()'s "{uri}/_oriel/reactive"). If
// that visit became the browser's location it would be the Referer on every request that follows,
// including the real submit below. Illuminate\Routing\UrlGenerator::previous(), what back() calls,
// prefers that Referer over the session's stored previous URL, so a controller ending in back()
// would redirect to the POST-only endpoint, and the browser's GET of it is a
// MethodNotAllowedHttpException.
//
// This is reproduced directly rather than through a browser session because a Precognition
// validate-only request answers 204, which Pest's in-process HTTP server surfaces as an uncaught
// exception instead, making a browser test that both reacts and submits unreliable for reasons
// unrelated to this property (see the note in tests/Browser/OrielReactiveTest.php).
it('redirects to the page itself after a submit, not wherever the client last visited', function () {
    $referer = url('/oriel-reactive/'.Page::REACTIVE_SEGMENT);

    $response = test()->withHeaders(['referer' => $referer])
        ->post('/oriel-reactive/submit', [
            'type' => 'individual',
            'full_name' => 'Ada Lovelace',
        ]);

    // The property under test: NOT a redirect back to the POST-only endpoint
    // the Referer names, but to the page's own GET route.
    $response->assertRedirect(route('oriel-reactive'));

    // And the property the reader watches: following that redirect succeeds instead of throwing
    // MethodNotAllowedHttpException.
    test()->get($response->headers->get('Location'))->assertOk();
});

/** The re-evaluated schema's field named $name, as one reactive round trip answers it. */
function reactiveField(array $state, ?string $updated, string $name): ?array
{
    $schema = test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->postJson('/oriel-reactive/'.Page::REACTIVE_SEGMENT, reactivePayload($state, $updated))->assertOk()->json('props.envelope.schema');

    return findFirstNodeNamed($schema, 'select', $name) ?? findFirstNodeNamed($schema, 'text-input', $name);
}

it('re-evaluates disabled() in the same round trip: the company branch disables the billing period, the individual branch leaves it editable', function () {
    expect(reactiveField(['type' => 'company'], 'type', 'billing_period')['props']['disabled'] ?? false)->toBeTrue()
        ->and(reactiveField(['type' => 'individual'], 'type', 'billing_period')['props']['disabled'] ?? false)->toBeFalse();
});

it('fills the currency the server side hook chose from its map, not one the client could guess', function () {
    expect(reactiveField(['country' => 'fr', 'currency' => ''], 'country', 'currency')['props']['default'] ?? null)->toBe('EUR');
});

/**
 * Each item of the named repeater in one reactive answer for the named form, as the field names it carries.
 *
 * @return list<list<string>>
 */
function reactiveRowShapes(string $form, array $state, ?string $updated, string $repeater): array
{
    $schema = test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->postJson('/oriel-reactive/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => $state, 'updated' => $updated, Page::REACTIVE_FORM_KEY => $form]])
        ->assertOk()
        ->json('props.envelope.schema');

    return array_map(reactiveFieldNames(...), findFirstNodeNamed($schema, 'repeater', $repeater)['children']);
}

it('reveals a row conditional field in the one row whose kind asks for it, and not in its sibling', function () {
    $line = ['description' => '', 'kind' => null, 'hours' => '', 'rate' => ''];
    $rows = reactiveRowShapes('/oriel-reactive/submit', ['lines' => [$line, [...$line, 'kind' => 'hours']]], 'lines.1.kind', 'lines');

    expect($rows)->toHaveCount(2)
        ->and($rows[1])->toContain('lines.1.hours')
        ->and($rows[0])->not->toContain('lines.0.hours');
});

it('serves a prefilled row in its shape on the first render: the hourly line with its hours, the fixed one without', function () {
    $rows = array_map(reactiveFieldNames(...), findFirstNodeNamed(shopProps('/oriel-reactive')['envelope']['schema'], 'repeater', 'saved_lines')['children']);

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toContain('saved_lines.0.worked_hours')
        ->and($rows[1])->not->toContain('saved_lines.1.worked_hours');
});

it('still re-evaluates a prefilled row when the reader changes its kind', function () {
    $rows = reactiveRowShapes('/oriel-reactive/order', ['reference' => 'ORD-1024', 'saved_lines' => [
        ['description' => 'Advisory retainer', 'kind' => 'hours', 'worked_hours' => ''],
        ['description' => 'Fixed audit', 'kind' => 'hours'],
    ]], 'saved_lines.1.kind', 'saved_lines');

    expect($rows[1])->toContain('saved_lines.1.worked_hours')
        ->and($rows[0])->toContain('saved_lines.0.worked_hours');
});

it('re-scopes the record selector from the kind selector over one round trip, from disabled to that kind\'s records', function () {
    User::factory()->create(['name' => 'Ada Lovelace']);
    Team::factory()->create(['name' => 'Platform']);
    Task::factory()->create(['project_id' => Project::factory()->create()->id]);

    $before = findFirstNodeNamed(shopProps('/oriel-reactive')['envelope']['schema'], 'select', 'assignable_id');

    $after = findFirstNodeNamed(test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->postJson('/oriel-reactive/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [
        'state' => ['assignable_type' => User::class, 'assignable_id' => null],
        'updated' => 'assignable_type',
        Page::REACTIVE_FORM_KEY => '/oriel-reactive/assign',
    ]])->assertOk()->json('props.envelope.schema'), 'select', 'assignable_id');

    expect($before['props']['disabled'] ?? false)->toBeTrue()
        ->and($before['props']['options'])->toBe([])
        ->and($after['props'])->not->toHaveKey('disabled')
        ->and(array_column($after['props']['options'], 'label'))->toBe(['Ada Lovelace']);
});

it('assigns the task to a person, to nobody, and refuses a body with no type or a key that is no record', function () {
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $task = Task::factory()->create(['project_id' => Project::factory()->create()->id]);
    $assigned = fn (): array => $task->fresh()->only(['assignable_type', 'assignable_id']);

    $this->post('/oriel-reactive/assign', ['assignable_type' => User::class, 'assignable_id' => $ada->id])->assertRedirect();
    expect($assigned())->toBe(['assignable_type' => User::class, 'assignable_id' => $ada->id]);

    // A body that leaves the type out is a body that assigns nobody, not a 500.
    $this->post('/oriel-reactive/assign', [])->assertRedirect()->assertSessionHasNoErrors();
    expect($assigned())->toBe(['assignable_type' => null, 'assignable_id' => null]);

    // A key that belongs to no record of the type is refused, and nothing is stored.
    $this->post('/oriel-reactive/assign', ['assignable_type' => User::class, 'assignable_id' => 999999])->assertSessionHasErrors('assignable_id');
    expect($assigned())->toBe(['assignable_type' => null, 'assignable_id' => null]);
});
