<?php

use Inertia\Testing\AssertableInertia;

// envelopeTreeHasType() and findFirstNodeOfType() are shared helpers in Pest.php.

it('renders the contact form envelope', function () {
    $this->get(route('oriel-form'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielPage')
            ->where('envelope.protocol', 1)
            ->where('envelope.schema.type', 'stack')
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);

                return envelopeTreeHasType($tree, 'form')
                    && envelopeTreeHasType($tree, 'text-input')
                    && envelopeTreeHasType($tree, 'select')
                    && envelopeTreeHasType($tree, 'textarea')
                    && envelopeTreeHasType($tree, 'toggle');
            }),
        );
});

it('reads the topic select options from config through a closure, at serialization (ADR-0017 D2)', function () {
    config(['playground.contact_topics' => ['billing' => 'Billing', 'careers' => 'Careers']]);

    $this->get(route('oriel-form'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $tree = json_decode(json_encode($schema), associative: true);
                $select = findFirstNodeOfType($tree, 'select');

                expect($select['props']['options'])->toBe([
                    ['value' => 'billing', 'label' => 'Billing'],
                    ['value' => 'careers', 'label' => 'Careers'],
                ]);

                return true;
            }),
        );
});

it('returns validation errors for an invalid submission', function () {
    $this->from(route('oriel-form'))
        ->post(route('oriel-form.store'), [])
        ->assertRedirect(route('oriel-form'))
        ->assertSessionHasErrors(['name', 'email', 'topic', 'message']);
});

/*
 * ADR-0066, the storage-format contract at the boundary that owns it. Oriel sees
 * no submit at all, so a declared format is a contract the FormRequest enforces
 * with `date_format` (ADR-0005's validation authority, unchanged) — and these
 * three fields declare three DIFFERENT contracts on one page, which is the point.
 *
 * A tolerant `date` rule used to sit on call_at. That is why nothing ever caught
 * the T-versus-space disagreement: a tolerant rule accepts either separator, so
 * the wrong one never failed. Each pair below is an accept beside the near-miss it
 * has to reject, because a rule that accepts everything passes both halves.
 */
describe('the storage format each picker declares', function (): void {
    /** @return array<string, mixed> */
    function validContact(array $overrides = []): array
    {
        return [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'topic' => 'sales',
            'message' => 'Hello there.',
            ...$overrides,
        ];
    }

    it('accepts what a seconds(false) date-time picker stores, and rejects the seconds form', function (): void {
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['call_at' => '2026-08-14 09:30']))
            ->assertSessionHasNoErrors();

        // The pre-ADR-0066 string. It is not merely untidy: it is the value this
        // field used to store, so the migration is real and this is its proof.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['call_at' => '2026-08-14 09:30:00']))
            ->assertSessionHasErrors('call_at');

        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['call_at' => '2026-08-14T09:30']))
            ->assertSessionHasErrors('call_at');
    });

    it('accepts the T separator only where format() declared it', function (): void {
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['follow_up_at' => '2026-08-14T09:30:00']))
            ->assertSessionHasNoErrors();

        // The same instant in the OTHER field's format, which this field refuses.
        // Two contracts on one page, each enforced separately.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['follow_up_at' => '2026-08-14 09:30:00']))
            ->assertSessionHasErrors('follow_up_at');
    });

    it('accepts what a seconds(false) time picker stores, and rejects the seconds form', function (): void {
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['reminder_at' => '09:30']))
            ->assertSessionHasNoErrors();

        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['reminder_at' => '09:30:00']))
            ->assertSessionHasErrors('reminder_at');
    });

    it('rejects a calendar-invalid value that a tolerant parse would absorb', function (): void {
        // date_format re-formats and string-compares, so it refuses the overflow
        // Carbon::createFromFormat accepts with only a warning, and refuses an
        // unpadded component too. This is why the docs name date_format rather
        // than `date`.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['call_at' => '2026-02-30 09:30']))
            ->assertSessionHasErrors('call_at');

        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['call_at' => '2026-8-4 09:30']))
            ->assertSessionHasErrors('call_at');
    });

    it('still lets every picker be omitted, which is what nullable is for', function (): void {
        // The positive control for the refusals above: they are the FORMAT being
        // enforced, not the fields having become required.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact())
            ->assertSessionHasNoErrors();

        // And explicitly null, which date_format alone would fail where an empty
        // string passes vacuously.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['call_at' => null, 'follow_up_at' => null, 'reminder_at' => null]))
            ->assertSessionHasNoErrors();
    });
});

it('flashes an Oriel notification on a valid submission', function () {
    $this->from(route('oriel-form'))
        ->post(route('oriel-form.store'), [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'topic' => 'sales',
            'message' => 'Hello there.',
            'subscribe' => true,
        ])
        ->assertRedirect(route('oriel-form'))
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return count($notifications) === 1
                && $notifications[0]['title'] === 'Message sent'
                && $notifications[0]['status'] === 'success';
        });
});

it('auto-shares the flashed notification to Inertia on the next request', function () {
    $this->from(route('oriel-form'))->post(route('oriel-form.store'), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'topic' => 'support',
        'message' => 'Hello there.',
    ]);

    $this->get(route('oriel-form'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('oriel.notifications', 1)
            ->where('oriel.notifications.0.title', 'Message sent')
            ->where('oriel.notifications.0.status', 'success'));
});

it('validates a single live field precognitively', function () {
    $this->postJson(route('oriel-form.store'), ['email' => 'not-an-email'], [
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'email',
    ])
        ->assertStatus(422)
        ->assertInvalid('email');

    $this->postJson(route('oriel-form.store'), ['email' => 'ada@example.com'], [
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'email',
    ])
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');
});
