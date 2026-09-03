<?php

declare(strict_types=1);

/**
 * ADR-0074 at the boundary that owns it: the RAW RESPONSE.
 *
 * The notice itself is renderer-drawn state, and standing rule 9's reason
 * applies in the other direction here from usual. A message drawn NOWHERE looks,
 * in the DOM, exactly like a 422 onto the visible fields alone, which is how
 * ADR-0073 D8's browser layer stayed green under a mutant that produced this
 * state. So the keys are asserted at the response, where they are observable,
 * and the notice is asserted in the browser suite, where it is.
 */

// ---------------------------------------------------------------------------
// Part 0c: the defect that made this session's repro a live one.
// ---------------------------------------------------------------------------

it('answers the saved order form against its OWN schema, not the account form', function (): void {
    $response = $this->postJson('/oriel-reactive/order', [
        'reference' => 'ORD-1024',
        'saved_lines' => [
            ['description' => 'Advisory retainer', 'kind' => 'hours', 'worked_hours' => '8'],
            ['description' => 'Fixed audit', 'kind' => 'fixed'],
        ],
    ]);

    // THE REGRESSION. This same body posted to `oriel-reactive.store` was
    // refused 422 with `type` — the account form's required select, which this
    // form has no field for, so nothing on the page could draw the message.
    $response->assertStatus(302);
    expect($response->headers->get('location'))->toContain('/oriel-reactive');
});

it('still refuses the saved order form on a rule its own schema declares', function (): void {
    // The positive control for the pass above: the route is not simply accepting
    // everything now. `kind` is a Select with a static option list, so the
    // composed rules derive an `in` over it (ADR-0073 D7).
    $response = $this->postJson('/oriel-reactive/order', [
        'reference' => 'ORD-1024',
        'saved_lines' => [['description' => 'Advisory retainer', 'kind' => 'not-a-kind']],
    ]);

    $response->assertStatus(422);
    expect(array_keys($response->json('errors')))->toContain('saved_lines.0.kind');
    // ...and NOT the account form's key, which is what used to come back.
    expect(array_keys($response->json('errors')))->not->toContain('type');
});

// ---------------------------------------------------------------------------
// The notice's own demo: a request that outlives one of its fields.
// ---------------------------------------------------------------------------

it('returns a key with no field on the page when the request overrides a derived exclude', function (): void {
    $response = $this->postJson('/oriel-reactive/orphan', ['filer' => 'individual']);

    $response->assertStatus(422);

    // The unplaceable key. On this branch the schema hides `tax_reference`, so
    // there is no field on the page for this message: the notice is the only
    // thing that draws it.
    expect(array_keys($response->json('errors')))->toContain('tax_reference');
});

it('draws the same rule beside its own field on the branch that shows it', function (): void {
    // THE POSITIVE CONTROL for the test above, and the reason the demo ships both
    // branches: the identical rule on the company branch is an ordinary field
    // error with a field to land on, so the notice must NOT be what handles it.
    $response = $this->postJson('/oriel-reactive/orphan', ['filer' => 'company', 'tax_reference' => '']);

    $response->assertStatus(422);
    expect(array_keys($response->json('errors')))->toContain('tax_reference');
});

it('accepts the company branch when the field it requires is filled', function (): void {
    $response = $this->postJson('/oriel-reactive/orphan', ['filer' => 'company', 'tax_reference' => '1234567890']);

    $response->assertStatus(302);
});
