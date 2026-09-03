<?php

declare(strict_types=1);

use App\Http\Requests\ReactiveAccountRequest;
use App\Models\Project;
use Illuminate\Routing\Redirector;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Page;

/**
 * ADR-0073 at the boundary that owns it: the RAW RESPONSE.
 *
 * Standing rule 9 asks for the request the client makes when the client is doing
 * the work. Here the server is, and the observable property is the 422 it sends
 * back, so these assertions read the response body's own error keys rather than a
 * rendered page. That is also the only honest way to say "and NOT this key": a
 * DOM cannot show the absence of a message for a field that is not on the page at
 * all, which is exactly the case under test.
 *
 * Every suppression assertion below ships beside its positive control (project
 * doctrine): `lines.1.hours` is absent while `lines.0.hours` and `lines.2.hours`
 * are present in the same response, so "absent" cannot pass on rules that simply
 * never ran.
 */

/** @return array<string, mixed> */
function compositionAccountPayload(array $overrides = []): array
{
    return [
        'type' => 'company',
        'company_name' => 'Ada Computing Ltd',
        ...$overrides,
    ];
}

// ---------------------------------------------------------------------------
// THE PER-ROW SCOPING, which is the case ADR-0073 exists for.
// ---------------------------------------------------------------------------

it('answers exactly the rows whose hours field is on screen, and no others', function (): void {
    $response = $this->postJson('/oriel-reactive/submit', [
        'type' => 'company',
        // Empty, so the branch that IS shown still fails: scoping a rule is not
        // deleting it.
        'company_name' => '',
        'lines' => [
            // Charged by the hour with nothing in the box: `required` fires.
            ['kind' => 'hours', 'hours' => ''],
            // A FIXED price row. Its hours field does not exist, so neither does
            // any rule about it — not `required`, not `numeric`, nothing.
            ['kind' => 'fixed', 'hours' => ''],
            // Charged by the hour with a non-number: the same field's OTHER rule
            // fires, one row after the row that has no rules at all.
            ['kind' => 'hours', 'hours' => 'x'],
        ],
    ]);

    $response->assertStatus(422);

    $keys = array_keys($response->json('errors'));
    sort($keys);

    // EXACTLY these three. The strict list is the assertion: an over-broad
    // wildcard rule would add `lines.1.hours`, and a rule that never compiled
    // would drop the two that are there.
    expect($keys)->toBe(['company_name', 'lines.0.hours', 'lines.2.hours']);
});

it('never reports a failure on the branch the reader could not see', function (): void {
    // The other branch, as the control for the one above: the same form, the same
    // rules, the opposite verdict on both fields.
    $response = $this->postJson('/oriel-reactive/submit', ['type' => 'individual', 'full_name' => '']);

    $response->assertStatus(422);

    $keys = array_keys($response->json('errors'));
    sort($keys);

    expect($keys)->toBe(['full_name']);
});

it('drops a hidden row field from validated() rather than merely passing it', function (): void {
    // The shape half. A rule that is skipped and a key that is dropped are two
    // different things, and only the second keeps `validated()` honest, so this
    // reads the request's own validated data rather than the response.
    $request = ReactiveAccountRequest::create('/oriel-reactive/submit', 'POST', compositionAccountPayload([
        'lines' => [
            ['kind' => 'hours', 'description' => 'Advisory', 'hours' => '4', 'rate' => '150'],
            // A fixed row that submitted an hours value anyway, which is what a
            // stale client or a hostile one does. It must not survive.
            ['kind' => 'fixed', 'description' => 'Audit', 'hours' => '99', 'rate' => '2000'],
        ],
    ]));

    $request->setContainer(app())->setRedirector(app(Redirector::class));
    $request->validateResolved();

    $validated = $request->validated();

    // Sorted, because validated() follows RULE order (the schema's) rather than
    // the payload's, and an associative toBe() is order-sensitive: the property
    // under test is which keys survive, not the order they come back in.
    $rows = array_map(static function (array $row): array {
        ksort($row);

        return $row;
    }, $validated['lines']);

    expect($rows[0])->toBe(['description' => 'Advisory', 'hours' => '4', 'kind' => 'hours', 'rate' => '150'])
        ->and($rows[1])->toBe(['description' => 'Audit', 'kind' => 'fixed', 'rate' => '2000'])
        // The branch that is not on screen goes the same way, and the one that is
        // survives: the pair is what makes this an exclusion rather than a silence.
        ->and($validated)->not->toHaveKey('full_name')
        ->and($validated['company_name'])->toBe('Ada Computing Ltd');
});

it('still accepts and reports the whole valid submit through the real route', function (): void {
    // The positive control for every refusal above, on the path a reader takes.
    $this->post('/oriel-reactive/submit', compositionAccountPayload([
        'lines' => [
            ['kind' => 'hours', 'hours' => '4'],
            ['kind' => 'fixed'],
        ],
    ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('oriel-reactive'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return $notifications[0]['title'] === 'Account saved'
                && str_contains((string) $notifications[0]['body'], 'for a company account');
        });
});

it('answers a FAILED submit at the page itself, not wherever the client last visited', function (): void {
    // The 405 this session walked into, reproduced at the property that was
    // observed: an invalid submit whose Referer is the page's POST-only reactive
    // endpoint (which every live() choice makes the browser's location) used to
    // redirect THERE, and the browser's GET of it is a MethodNotAllowed rendered
    // as Inertia's error modal instead of the messages. The success path had this
    // pinned since ADR-0048; the failure path had nothing.
    $referer = url('/oriel-reactive/'.Page::REACTIVE_SEGMENT);

    $response = $this->withHeaders(['referer' => $referer])
        ->post('/oriel-reactive/submit', ['type' => 'company', 'company_name' => '']);

    $response->assertRedirect(route('oriel-reactive'))
        ->assertSessionHasErrors('company_name');

    // And the half the reader actually watched: following that redirect works.
    $this->get((string) $response->headers->get('Location'))->assertOk();
});

/** The page's envelope schema, out of the initial (HTML) Inertia response. */
function compositionSchema(TestResponse $response): array
{
    /** @var array<string, mixed> $schema */
    $schema = AssertableInertia::fromTestResponse($response)->toArray()['props']['envelope']['schema'];

    return $schema;
}

/** Every field name in an envelope subtree, in tree order. */
function compositionFieldNames(array $node): array
{
    $names = [];

    if (is_string($node['props']['name'] ?? null)) {
        $names[] = $node['props']['name'];
    }

    foreach ([...($node['children'] ?? []), ...array_merge(...array_values($node['slots'] ?? []) ?: [[]])] as $child) {
        $names = [...$names, ...compositionFieldNames($child)];
    }

    return $names;
}

it('comes back in the SHAPE the reader submitted so every message has a field', function (): void {
    // The other half of the "a form may never hide a validation failure" contract,
    // and the property that was actually broken: the page a failed submit lands on
    // is a FRESH render, so with no state it resolves every condition against
    // nothing — the company branch collapses and an hours row loses the box the
    // 422 is about. Seeding from the refused body is what puts them back.
    $this->post('/oriel-reactive/submit', [
        'type' => 'company',
        'company_name' => '',
        'lines' => [['kind' => 'hours', 'hours' => ''], ['kind' => 'fixed']],
    ])->assertSessionHasErrors(['company_name', 'lines.0.hours']);

    $names = compositionFieldNames(compositionSchema($this->get(route('oriel-reactive'))->assertOk()));

    // The two fields the messages are keyed to are on the page...
    expect($names)->toContain('company_name')
        ->and($names)->toContain('lines.0.hours')
        // ...and the ones the state does not call for still are not, which is the
        // positive control that this is a re-resolved shape and not "render
        // everything after a failure".
        ->and($names)->not->toContain('full_name')
        ->and($names)->not->toContain('lines.1.hours');
});

it('renders the ordinary shape when no submit was refused', function (): void {
    // The control for the seed above: an untouched visit is unchanged, so the
    // shape assertion means "resolved from the refused body" rather than
    // "resolved from anything at all".
    $names = compositionFieldNames(compositionSchema($this->get(route('oriel-reactive'))->assertOk()));

    expect($names)->not->toContain('company_name')
        ->and($names)->not->toContain('full_name')
        ->and($names)->toContain('type');
});

// ---------------------------------------------------------------------------
// PRECOGNITION. The same composed rules, one key at a time — which is where a
// per-row scoped rule either works or silently does not, because the pattern
// names a CONCRETE row.
// ---------------------------------------------------------------------------

it('validates one row of the repeater precognitively, per row', function (): void {
    $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'lines.0.hours'];

    // Row 0 is charged by the hour and empty: the one rule in scope fails.
    $this->postJson('/oriel-reactive/submit', [
        'type' => 'company',
        'lines' => [['kind' => 'hours', 'hours' => '']],
    ], $headers)
        ->assertStatus(422)
        ->assertInvalid('lines.0.hours');

    // The SAME pattern against a fixed-price row: there is no rule at that key to
    // fail, so the round trip comes back clean. Note that `company_name` is empty
    // in both bodies and never fails either, because it is out of scope — which is
    // what makes this a scoping assertion and not a lucky pass.
    $this->postJson('/oriel-reactive/submit', [
        'type' => 'company',
        'lines' => [['kind' => 'fixed', 'hours' => '']],
    ], $headers)
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');
});

// ---------------------------------------------------------------------------
// THE BUILDER, whose rules depend on each block's own type. The discriminator
// itself is derived (Builder::itemRules()), which is the one rule the previous
// FormRequest wrote out by hand.
// ---------------------------------------------------------------------------

it('refuses an undeclared block type at the block that carries it', function (): void {
    $response = $this->postJson('/oriel-projects', [
        'name' => 'Apollo',
        'status' => 'planned',
        'content' => [
            ['type' => 'heading', 'data' => ['text' => 'Overview', 'level' => '2']],
            ['type' => 'rogue', 'data' => ['anything' => 'goes']],
        ],
    ]);

    $response->assertStatus(422);

    expect(array_keys($response->json('errors')))->toBe(['content.1.type']);

    // Nothing was written, which is the half a 422 alone does not say.
    expect(Project::query()->count())->toBe(0);
});

it('refuses an empty heading at the key inside that block', function (): void {
    $response = $this->postJson('/oriel-projects', [
        'name' => 'Apollo',
        'status' => 'planned',
        'content' => [
            ['type' => 'paragraph', 'data' => ['body' => 'Fine.']],
            ['type' => 'heading', 'data' => ['text' => '', 'level' => '2']],
        ],
    ]);

    $response->assertStatus(422);

    // Keyed to the block's own index and the field's own path inside `data`, and
    // the paragraph beside it is the positive control: a rule set compiled per
    // block does not blame a block whose own shape is satisfied.
    expect(array_keys($response->json('errors')))->toBe(['content.1.data.text']);
});

it('accepts both block shapes when each satisfies its own type', function (): void {
    $this->post('/oriel-projects', [
        'name' => 'Apollo',
        'status' => 'planned',
        'content' => [
            ['type' => 'heading', 'data' => ['text' => 'Overview', 'level' => '2']],
            ['type' => 'paragraph', 'data' => ['body' => 'Fine.']],
        ],
    ])->assertSessionHasNoErrors();

    expect(Project::query()->count())->toBe(1);
});

// ---------------------------------------------------------------------------
// THE MERGE DIRECTION. A request key REPLACES the derived one, and the proof is a
// rule the schema does not contain anywhere.
// ---------------------------------------------------------------------------

it('lets the FormRequest overrule the field it composes', function (): void {
    // `name` declares required() and nothing else, so the derived rules would
    // accept "A". The request's own key replaces that entry whole, min:2 included.
    $response = $this->postJson('/oriel-projects', ['name' => 'A', 'status' => 'planned']);

    $response->assertStatus(422)->assertInvalid('name');

    expect($response->json('errors.name.0'))->toBe('The name field must be at least 2 characters.');

    // The positive control: two characters is what the request asks for, and the
    // derived `required` it replaced is still in force on an empty one.
    $this->post('/oriel-projects', ['name' => 'Ab', 'status' => 'planned'])->assertSessionHasNoErrors();

    $this->postJson('/oriel-projects', ['name' => '', 'status' => 'planned'])
        ->assertStatus(422)
        ->assertInvalid('name');
});
