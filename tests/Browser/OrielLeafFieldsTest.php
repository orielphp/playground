<?php

declare(strict_types=1);

// ADR-0009 layer 4, for ADR-0076's three fields on the contact form.
//
// RULE 9 IS THE SPINE OF THIS FILE. Each of these fields displays one string and
// submits a DIFFERENT one, so reading the DOM proves nothing about what the
// server receives — which is the distinction that left eighteen browser tests
// green on a broken feature in ADR-0039. Every assertion below therefore reads
// the body the client ACTUALLY SENT, through the same XHR probe ADR-0062's depth
// tests use.
//
// The probe's names carry a file-unique prefix on purpose: a shared
// `window.__orielBodies` and a shared const name collide across the suite, and a
// collided probe reads another test's request while looking perfectly green.

const LEAF_RECORD_BODIES_JS = <<<'JS'
    window.__orielLeafBodies = [];

    if (!window.__orielLeafSendProbe) {
        window.__orielLeafSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielLeafBodies.push(body);
            }
            return window.__orielLeafSendProbe.call(this, body);
        };
    }
JS;

/** The value the client actually posted for a key, from the recorded body. */
function leafSubmitted(mixed $page, string $key): mixed
{
    $raw = collect($page->script('window.__orielLeafBodies'))
        ->first(fn (mixed $body): bool => is_string($body) && json_validate($body)
            && is_array(json_decode($body, true))
            && array_key_exists($key, json_decode($body, true)));

    expect($raw)->toBeString();

    return json_decode($raw, true)[$key];
}

/** The contact form's required fields, so a submit reaches the server at all. */
function leafFillRequired(mixed $page): mixed
{
    return $page->fill('[placeholder="Ada Lovelace"]', 'Ada Lovelace')
        ->fill('[placeholder="ada@example.com"]', 'ada@example.com')
        ->fill('[placeholder="How can we help?"]', 'Hello there.');
}

// The currency field is the decimal input that is NOT the hand-rolled `budget`
// number input beside it; that pair is the demo's whole point, so both exist.
const LEAF_CURRENCY_INPUT = 'input[inputmode="decimal"]:not([type="number"])';
const LEAF_PHONE_COUNTRY = 'select[data-slot="native-select"]';
const LEAF_COUNTRY_COMBOBOX = 'input[placeholder="Where are you based?"]';
const LEAF_PHONE_NATIONAL = '[data-slot="phone-national"]';

it('renders all three fields with their own controls, accessibly, in both modes', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->assertSee('Monthly retainer')
        ->assertSee('Country')
        ->assertSee('Phone')
        // The picker is the platform's own select (the ADR-0049 ColorPicker
        // precedent), which is also why this page can be scanned whole: an open
        // reka listbox puts aria-hidden on everything behind it.
        ->assertVisible(LEAF_PHONE_COUNTRY)
        ->assertVisible(LEAF_PHONE_NATIONAL)
        ->assertVisible(LEAF_CURRENCY_INPUT)
        ->assertVisible(LEAF_COUNTRY_COMBOBOX)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-form')->inDarkMode())
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('shows a formatted amount while posting the canonical decimal string', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->script(LEAF_RECORD_BODIES_JS);

    leafFillRequired($page)
        ->fill(LEAF_CURRENCY_INPUT, '1234.5')
        ->click('[placeholder="Ada Lovelace"]');

    // WHAT THE READER SEES: grouped, with a symbol.
    // script() returns the evaluated value itself; indexing it would read the
    // first CHARACTER of a string result.
    $displayed = (string) $page->script("document.querySelector('".LEAF_CURRENCY_INPUT."').value");

    expect($displayed)->toContain('1,234')
        ->and($displayed)->toContain('$');

    $page->click('form >> text="Send message"')
        ->assertNoJavaScriptErrors();

    // WHAT THE SERVER GETS: the decimal string, and a DIFFERENT string from the
    // one on screen. Filament v5's own masked input sends the displayed one —
    // its docs say so — and that is the defect this field exists to refuse.
    expect(leafSubmitted($page, 'retainer'))->toBe('1234.50')
        ->and($displayed)->not->toBe('1234.50');
});

it('posts an uppercase ISO code for country, never the label the reader picked', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->script(LEAF_RECORD_BODIES_JS);

    leafFillRequired($page);

    // The country picker is the first combobox on the page; typing filters the
    // static option list client-side (no options route is involved).
    // searchable() puts the country field in COMBOBOX mode, so it is an input
    // rather than the `select-trigger` button the topic select renders — which
    // is also why adding a second select to this page broke no existing test.
    // The options are static, so this filtering is client-side with no request.
    $page->click(LEAF_COUNTRY_COMBOBOX)
        ->type(LEAF_COUNTRY_COMBOBOX, 'New Zea')
        ->click('[role="option"] >> text="New Zealand"')
        ->click('form >> text="Send message"')
        ->assertNoJavaScriptErrors();

    expect(leafSubmitted($page, 'country'))->toBe('NZ');
});

it('composes one canonical E.164 string from the picker and the national digits', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->script(LEAF_RECORD_BODIES_JS);

    leafFillRequired($page)
        ->select(LEAF_PHONE_COUNTRY, 'NZ')
        ->fill(LEAF_PHONE_NATIONAL, '211234567')
        ->click('form >> text="Send message"')
        ->assertNoJavaScriptErrors();

    expect(leafSubmitted($page, 'phone'))->toBe('+64211234567');
});

it('re-dials the same national number when the country changes', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->script(LEAF_RECORD_BODIES_JS);

    leafFillRequired($page)
        ->select(LEAF_PHONE_COUNTRY, 'NZ')
        ->fill(LEAF_PHONE_NATIONAL, '211234567')
        ->select(LEAF_PHONE_COUNTRY, 'AU')
        ->click('form >> text="Send message"')
        ->assertNoJavaScriptErrors();

    // The digits survive; only the dial code moves. Clearing the number would be
    // the obvious wrong behaviour for a reader who just picked the wrong flag.
    expect(leafSubmitted($page, 'phone'))->toBe('+61211234567');
});

it('strips punctuation a reader types, so the value is E.164 at every moment', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->script(LEAF_RECORD_BODIES_JS);

    leafFillRequired($page)
        ->select(LEAF_PHONE_COUNTRY, 'NZ')
        ->fill(LEAF_PHONE_NATIONAL, '21 123-4567')
        ->click('form >> text="Send message"')
        ->assertNoJavaScriptErrors();

    // The consumer keeps the reader's spaces on one of its two submission paths,
    // so one number reaches its server in two shapes. This asserts Oriel does not.
    expect(leafSubmitted($page, 'phone'))->toBe('+64211234567');
});
