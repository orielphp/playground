<?php

use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Schema\Support\Countries;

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
                // Named rather than positional: ADR-0076's country field also
                // emits `type: "select"` and sits above this one.
                $select = findFirstNodeNamed($tree, 'select', 'topic');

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

/*
 * ADR-0076: the value contract each of the three new fields declares, enforced
 * where ADR-0066 established that a value contract is enforced — in the
 * application's FormRequest, composed through ADR-0073.
 *
 * Every pair below is an ACCEPT beside the near-miss it must reject, because a
 * rule that accepts everything passes both halves and proves nothing. The
 * near-misses are chosen to be the exact shapes a broken field would submit: the
 * formatted display string for currency, a country NAME for country, and the
 * reader's spaced number for phone.
 */
describe('the value contract each ADR-0076 field declares', function (): void {
    it('accepts a decimal string in major units and rejects the FORMATTED display string', function (): void {
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['retainer' => '1234.50']))
            ->assertSessionHasNoErrors();

        // THE DEFECT THIS FIELD EXISTS TO REFUSE. Filament v5's documented way
        // to capture money is a mask, and its own docs say Alpine "will send the
        // entire masked value to the server". This is what that looks like
        // arriving, and `decimal:0,2` is what turns it into a 422 rather than a
        // silent 1.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['retainer' => '$1,234.50']))
            ->assertSessionHasErrors('retainer');

        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['retainer' => '1,234.50']))
            ->assertSessionHasErrors('retainer');

        // Major units, not minor: three decimals is not an NZD amount.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['retainer' => '1234.505']))
            ->assertSessionHasErrors('retainer');
    });

    it('accepts an ISO 3166-1 alpha-2 code and rejects a country name', function (): void {
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['country' => 'NZ']))
            ->assertSessionHasNoErrors();

        // The value is the CODE. A field that submitted its label instead would
        // look identical on screen and fail here.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['country' => 'New Zealand']))
            ->assertSessionHasErrors('country');

        // Lowercase is not the contract either; the picker emits uppercase.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['country' => 'nz']))
            ->assertSessionHasErrors('country');

        // A CLDR territory ICU carries and ISO does not.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['country' => 'EU']))
            ->assertSessionHasErrors('country');
    });

    it('accepts canonical E.164 and rejects the reader-spaced form the consumer submits', function (): void {
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['phone' => '+6421234567']))
            ->assertSessionHasNoErrors();

        // the consumer emits '+<dial><national>' with the reader's spaces still in it on
        // one of its two submission paths, so the same number reaches its server
        // in two shapes. Oriel goes past the consumer here deliberately, and this
        // is the assertion that says so.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['phone' => '+64 21 234 567']))
            ->assertSessionHasErrors('phone');

        // No plus is not E.164.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['phone' => '6421234567']))
            ->assertSessionHasErrors('phone');

        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['phone' => '+64-21-234-567']))
            ->assertSessionHasErrors('phone');
    });

    it('derives the country whitelist from the same list the picker was built from', function (): void {
        // Not a restatement of 249 codes: the rule and the options come from one
        // source, so a code that can be PICKED can always be POSTED.
        $picked = Countries::codes();

        foreach (['AF', 'NZ', 'GB', 'ZW'] as $code) {
            expect($picked)->toContain($code);

            $this->from(route('oriel-form'))
                ->post(route('oriel-form.store'), validContact(['country' => $code]))
                ->assertSessionHasNoErrors();
        }
    });
});

/*
 * The input-sugar four (ninth election verdict 3). The demo is a SUBTRACTION:
 * `email()` on the field replaced `inputType('email')`, and the `email` key
 * left ContactFormRequest::ownRules() with it, so the address format is now
 * declared once on the field and composed from there. These assert the rule
 * still lands at the boundary that enforces it, because the composition is the
 * only thing keeping it alive.
 */
describe('the email sugar composed into the request', function (): void {
    it('rejects a malformed address on the composed rule alone', function (): void {
        // The named mutation seam: drop the paired rule from TextInput::email()
        // and this is the assertion that goes red. It is a 422 through the
        // session-error path this page's other tests use.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['email' => 'not-an-address']))
            ->assertSessionHasErrors('email');
    });

    it('still accepts a real address, and still enforces the length the field declares', function (): void {
        // Positive control for the rejection above: without it, "malformed is
        // refused" would pass just as happily on a field that refused
        // everything.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['email' => 'ada@example.com']))
            ->assertSessionHasNoErrors();

        // And the two derived halves compose rather than replace each other:
        // maxLength(120) is still enforced beside the new email rule, which is
        // what the removed ownRules() key used to restate by hand.
        $this->from(route('oriel-form'))
            ->post(route('oriel-form.store'), validContact(['email' => str_repeat('a', 115).'@example.com']))
            ->assertSessionHasErrors('email');
    });
});
