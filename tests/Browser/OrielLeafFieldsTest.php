<?php

declare(strict_types=1);

// The three leaf fields on the contact form.
//
// Each of these fields displays one string and submits a different one, so reading the DOM proves
// nothing about what the server receives. Every assertion below therefore reads the body the
// client actually sent, through the same XHR probe the depth tests use.
//
// The probe's names carry a file-unique prefix on purpose: a shared `window.__orielBodies` and a
// shared const name collide across the suite, and a collided probe reads another test's request
// while looking perfectly green.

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
    // Callers read straight after the submit click, which can return before its request is sent.
    $raw = eventually(function () use ($page, $key): string {
        $raw = collect($page->script('window.__orielLeafBodies'))
            ->first(fn (mixed $body): bool => is_string($body) && json_validate($body)
                && is_array(json_decode($body, true))
                && array_key_exists($key, json_decode($body, true)));

        expect($raw)->toBeString();

        return $raw;
    });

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
        // The picker is the platform's own select, as ColorPicker's is, which is also why this
        // page can be scanned whole: an open reka listbox puts aria-hidden on everything behind
        // it.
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

    // What the server gets: the decimal string, a different string from the one on screen.
    // Filament v5's own masked input sends the displayed one (its docs say so), which this field
    // refuses.
    expect(leafSubmitted($page, 'retainer'))->toBe('1234.50')
        ->and($displayed)->not->toBe('1234.50');
});
