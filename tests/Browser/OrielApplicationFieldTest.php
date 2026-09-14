<?php

declare(strict_types=1);

// ADR-0009 layer 4 for ADR-0079: the APPLICATION'S OWN field, on a real page,
// inside a core form, beside core fields.
//
// RULE 9 IS WHY THIS FILE EXISTS RATHER THAN A DOM SMOKE TEST. The claim under
// test is a wire-shape claim — that an object-valued leaf posts ONE key holding
// the whole value, and never a set of flat dotted siblings — and the two shapes
// are indistinguishable on screen. The reader sees four inputs either way. So
// every assertion below reads the body the client ACTUALLY SENT, through the
// same XHR probe the ADR-0062 depth tests and ADR-0076's leaf fields use.
//
// The probe's names carry a file-unique prefix on purpose: a shared
// `window.__orielBodies` and a shared const name collide across the suite, and
// a collided probe reads another test's request while looking perfectly green.

const ORIEL_ADDR_RECORD_BODIES_JS = <<<'JS'
    window.__orielAddrBodies = [];

    if (!window.__orielAddrSendProbe) {
        window.__orielAddrSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielAddrBodies.push(body);
            }
            return window.__orielAddrSendProbe.call(this, body);
        };
    }
JS;

/** The whole decoded body the client posted that mentions the given key. */
function addrSubmittedBody(mixed $page, string $key): array
{
    $raw = collect($page->script('window.__orielAddrBodies'))
        ->first(fn (mixed $body): bool => is_string($body) && json_validate($body)
            && is_array(json_decode($body, true))
            && array_key_exists($key, json_decode($body, true)));

    expect($raw)->toBeString();

    return json_decode($raw, true);
}

/** Opens the Preferences panel, where the application-owned field lives. */
function addrOpenPanel(mixed $page): mixed
{
    return $page->click('[data-oriel-tab-trigger="preferences"]')
        ->assertVisible('[data-slot="playground-address"]');
}

const ORIEL_ADDR_STREET = '[data-slot="playground-address-street"]';
const ORIEL_ADDR_CITY = '[data-slot="playground-address-city"]';
const ORIEL_ADDR_POSTCODE = '[data-slot="playground-address-postcode"]';
const ORIEL_ADDR_COUNTRY = '[data-slot="playground-address-country"]';
const ORIEL_ADDR_ERRORS = '[data-slot="playground-address-errors"]';

it('renders the application-owned field beside core fields, accessibly, in both modes', function () {
    $page = addrOpenPanel(withoutMotion(visit('/oriel-profile')->inLightMode()));

    $page->assertSee('Postal address')
        ->assertSee('An application-owned field type. Oriel ships no address field.')
        ->assertVisible(ORIEL_ADDR_STREET)
        ->assertVisible(ORIEL_ADDR_CITY)
        ->assertVisible(ORIEL_ADDR_POSTCODE)
        ->assertVisible(ORIEL_ADDR_COUNTRY)
        // The positive control for the whole file: the core fields in the same
        // panel still render, so nothing here is a page that only draws one
        // thing.
        ->assertVisible('[data-slot="radio-group"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    addrOpenPanel(withoutMotion(visit('/oriel-profile')->inDarkMode()))
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('seeds its structured default from the server, through the host own resolver', function () {
    $page = addrOpenPanel(withoutMotion(visit('/oriel-profile')));

    // `default(['country' => 'LK'])` reached the field. A resolver that ignored
    // the node would leave this empty, which is the mistake this pins against.
    expect($page->script("document.querySelector('".ORIEL_ADDR_COUNTRY."').value"))
        ->toBe('LK');
});

it('posts ONE canonical key holding the whole object, never flat dotted siblings', function () {
    $page = addrOpenPanel(withoutMotion(visit('/oriel-profile')));

    $page->script(ORIEL_ADDR_RECORD_BODIES_JS);

    $page->fill(ORIEL_ADDR_STREET, '1 Main Street')
        ->fill(ORIEL_ADDR_CITY, 'Colombo')
        ->fill(ORIEL_ADDR_POSTCODE, '00100')
        ->select(ORIEL_ADDR_COUNTRY, 'NZ')
        ->click('[data-oriel-tab-trigger="dates"]')
        ->fill('input[type="date"]', '1990-05-01')
        ->click('button[type="submit"]')
        ->waitForText('Profile saved');

    $body = addrSubmittedBody($page, 'address');

    // THE CANONICAL VALUE, asserted whole rather than key by key: one object
    // under one name, carrying exactly the parts the field declares.
    //
    // `toEqual` rather than `toBe`, deliberately: the value is a JSON object,
    // where key ORDER is not semantic, and the seeded `country` arrives first
    // because the default put it there before the reader typed anything. An
    // identity assertion here would pin the insertion order of a hash as though
    // it were part of the contract. The key SET is still exact — an extra or
    // missing part fails this line.
    expect($body['address'])->toEqual([
        'street' => '1 Main Street',
        'city' => 'Colombo',
        'postcode' => '00100',
        'country' => 'NZ',
    ]);

    // And the shape it is NOT. A flat sibling key would validate under the same
    // rules and render the same DOM, so its absence is the assertion that
    // distinguishes the object-valued leaf from four fields wearing one label.
    expect(array_keys($body))->not->toContain('address.city')
        ->and(array_keys($body))->not->toContain('address.street');
});

it('surfaces the whole-value failure under the field own key', function () {
    // THE ORDER HERE IS LOAD-BEARING, and it is the tabs that make it so: only
    // the ACTIVE panel is in the DOM, so the birthday is reachable only from
    // Dates and the address only from Preferences. The required birthday is
    // filled first, then the panel under test is opened and never left, so the
    // submit happens on the panel whose error this test reads. A tab click after
    // a submit would race the response, and starting on Preferences would leave
    // the birthday unfilled and fail the form on a field this test is not about.
    $page = withoutMotion(visit('/oriel-profile'))
        ->fill('input[type="date"]', '1990-05-01');

    addrOpenPanel($page);

    $page->script(ORIEL_ADDR_RECORD_BODIES_JS);

    // One part only, which the whole-value rule refuses. Every other part is
    // CLEARED first and that is not incidental: the page seeds a COMPLETE
    // address, so leaving them be would submit four filled parts and the rule
    // would pass. An earlier version of this test cleared nothing and asserted a
    // refusal the seed had already prevented.
    $page->fill(ORIEL_ADDR_STREET, '')
        ->fill(ORIEL_ADDR_POSTCODE, '')
        ->select(ORIEL_ADDR_COUNTRY, '')
        ->fill(ORIEL_ADDR_CITY, 'Colombo')
        ->click('button[type="submit"]')
        ->waitForText('An address needs more than one part filled in to be deliverable.')
        ->assertVisible(ORIEL_ADDR_ERRORS)
        // The message is only half of it (the ADR-0043 split): the CONTROLS have
        // to say they are invalid too, or a reader using a screen reader hears
        // the text and nothing about the state of the thing it describes. Every
        // core field does this, and an application field that skipped it looked
        // identical on screen.
        ->assertScript(
            "document.querySelectorAll('[data-slot^=\"playground-address-\"][aria-invalid=\"true\"]').length",
            4,
        )
        // THE ERROR STATE IS ITS OWN AXE TARGET, in the mode where a destructive
        // token is most likely to fail contrast. Nothing scanned it until now:
        // the render test scans the clean field, and a clean field has no
        // destructive text on it at all.
        ->assertNoAccessibilityIssues();

    // Rule 9's other half: the KEY the server answered under, read off the
    // request rather than inferred from where the message landed.
    $body = addrSubmittedBody($page, 'address');
    expect($body['address'])->toEqual([
        'street' => '',
        'city' => 'Colombo',
        'postcode' => '',
        'country' => '',
    ]);
});

it('surfaces a per-part failure that arrives under a dotted CHILD key', function () {
    // Same ordering as the test above, and for the same reason.
    $page = withoutMotion(visit('/oriel-profile'))
        ->fill('input[type="date"]', '1990-05-01');

    addrOpenPanel($page);

    $page->fill(ORIEL_ADDR_CITY, 'Colombo')
        ->fill(ORIEL_ADDR_STREET, '1 Main Street')
        ->fill(ORIEL_ADDR_POSTCODE, '999999999999')
        ->click('button[type="submit"]')
        // The message is keyed `address.postcode` server-side and displays on
        // the one field, which is the ADR-0027 D2 aggregation reaching a field
        // Oriel does not ship. Asserted as the WHOLE message rather than the
        // word "postcode", which would also match the field's own label and so
        // would pass on a page showing no error at all (rule 11).
        ->waitForText('The address.postcode field must not be greater than 10 characters.')
        ->assertVisible(ORIEL_ADDR_ERRORS);
});

it('clears the field and submits cleanly, which is the positive control for both refusals', function () {
    $page = addrOpenPanel(withoutMotion(visit('/oriel-profile')));

    $page->fill(ORIEL_ADDR_STREET, '1 Main Street')
        ->fill(ORIEL_ADDR_CITY, 'Colombo')
        ->fill(ORIEL_ADDR_POSTCODE, '00100')
        ->click('[data-oriel-tab-trigger="dates"]')
        ->fill('input[type="date"]', '1990-05-01')
        ->click('button[type="submit"]')
        ->waitForText('Profile saved')
        ->assertMissing(ORIEL_ADDR_ERRORS)
        ->assertNoJavaScriptErrors();
});
