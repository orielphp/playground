<?php

declare(strict_types=1);

// A wizard step that defers its fields (ADR-0120). Which requests the client makes is the point, so
// the load-bearing assertions read them (rule 9): the step's follow-up is sent when the reader
// arrives at it, Next on the step before its fields are here sends nothing, and the gate on the
// step names the step's own fields. The DOM is read for what the reader sees between: the
// placeholder in the panel and the held control.

const WD_PAGE = '/oriel-wizard-deferral';

/**
 * Records every XHR (method, URL, the loaded set, the precognition scope) and can hold the step's
 * follow-up, the request carrying `billing` in the loaded set, until it is released. The client is
 * held at the network, so Next is observed while the fields are genuinely not here.
 */
const WD_PROBE_JS = <<<'JS'
    (function () {
        if (window.__wdProbe) { return; }
        window.__wdProbe = true;
        window.__wd = [];
        window.__wdHold = false;
        window.__wdHeld = [];
        var open = XMLHttpRequest.prototype.open;
        var setHeader = XMLHttpRequest.prototype.setRequestHeader;
        var send = XMLHttpRequest.prototype.send;
        window.__wdRelease = function () {
            window.__wdHold = false;
            var held = window.__wdHeld;
            window.__wdHeld = [];
            held.forEach(function (entry) { if (entry.fetch) { entry.run(); return; } entry.xhr.__wd.sent = true; send.call(entry.xhr, entry.body); });
        };
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__wd = { method: String(method).toUpperCase(), url: String(url), loaded: null, only: null, sent: false, held: false };
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
            var key = String(name).toLowerCase();
            if (this.__wd && key === 'x-oriel-loaded') { this.__wd.loaded = value; }
            if (this.__wd && key === 'precognition-validate-only') { this.__wd.only = value; }
            return setHeader.call(this, name, value);
        };
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            var headers = new Headers((init && init.headers) || (input && input.headers) || {});
            var call = {
                method: String((init && init.method) || (input && input.method) || 'GET').toUpperCase(),
                url: String(input && input.url ? input.url : input),
                loaded: headers.get('x-oriel-loaded'),
                only: headers.get('precognition-validate-only'),
                sent: true,
                held: false,
            };
            window.__wd.push(call);
            if (window.__wdHold && call.loaded !== null && call.loaded.indexOf('billing') !== -1) {
                call.held = true;
                call.sent = false;
                return new Promise(function (resolve, reject) {
                    window.__wdHeld.push({ fetch: true, run: function () { call.sent = true; nativeFetch(input, init).then(resolve, reject); } });
                });
            }
            return nativeFetch(input, init);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__wd) { window.__wd.push(this.__wd); }
            if (window.__wdHold && this.__wd && this.__wd.loaded !== null && this.__wd.loaded.indexOf('billing') !== -1) {
                this.__wd.held = true;
                window.__wdHeld.push({ xhr: this, body: body });
                return;
            }
            if (this.__wd) { this.__wd.sent = true; }
            return send.call(this, body);
        };
    })();
JS;

function wizardDeferralPage(string $mode = 'light', bool $hold = false): mixed
{
    $page = withoutMotion(visit(WD_PAGE)->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
    $page->script(WD_PROBE_JS);
    $page->script($hold ? 'window.__wdHold = true' : 'window.__wdHold = false');

    return $page;
}

/** @return list<array<string, mixed>> */
function wizardDeferralCalls(mixed $page): array
{
    return array_values((array) ($page->script('window.__wd') ?? []));
}

const WD_NEXT = 'form [data-slot="wizard-next"]';

it('keeps the Billing step in the strip and draws its placeholder until the reader arrives', function (string $mode) {
    $page = wizardDeferralPage($mode, hold: true);

    $page->assertVisible('[data-oriel-wizard-step="billing"]')
        ->assertSee('Loaded when you reach it.')
        ->assertPresent('[data-oriel-wizard-panel="billing"] [data-oriel-withheld]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    // The step's fields are not on the page, and no follow-up for it has been sent: it is hidden,
    // so it never reaches the viewport.
    $page->assertMissing('input[placeholder="4242424242424242"]');
    expect(array_filter(wizardDeferralCalls($page), fn (array $call): bool => str_contains((string) $call['loaded'], 'billing')))->toBe([]);
})->with(['light', 'dark']);

it('asks for the step on arrival, holds Next on it until the fields are here, then gates on them', function (string $mode) {
    $page = wizardDeferralPage($mode, hold: true);

    $page->type('input[placeholder="ada@example.com"]', 'ada@example.com')->click(WD_NEXT)
        ->assertAttribute('[data-oriel-wizard-step="billing"]', 'aria-current', 'step');

    // Next on the account step validated that step's own fields, and only those.
    $gate = array_values(array_filter(wizardDeferralCalls($page), fn (array $call): bool => $call['only'] !== null));
    expect($gate)->toHaveCount(1)
        ->and($gate[0]['only'])->toBe('email,email.*');

    // Arrived at the step: its follow-up went out, and is held. The placeholder is still drawn and
    // Next is disabled, so nothing is validated against fields the reader does not hold.
    $page->assertScript('window.__wdHeld.length > 0', true)
        ->assertPresent('[data-oriel-wizard-panel="billing"] [data-oriel-withheld]')
        ->assertScript('document.querySelector(\'form [data-slot="wizard-next"]\').disabled', true)
        ->assertNoAccessibilityIssues();

    $held = $page->script('window.__wdHeld.length');
    expect($held)->toBeGreaterThan(0);

    $page->script('window.__wdRelease()');
    $page->assertPresent('input[placeholder="4242424242424242"]')
        ->assertMissing('[data-oriel-wizard-panel="billing"] [data-oriel-withheld]');

    // The fields are here: Next enables, and the gate names the step's fields, refusing an empty card.
    $page->assertScript('document.querySelector(\'form [data-slot="wizard-next"]\').disabled', false)
        ->click(WD_NEXT)
        ->assertSee('field is required.')
        ->assertAttribute('[data-oriel-wizard-step="billing"]', 'aria-current', 'step')
        ->assertNoAccessibilityIssues();

    $gates = array_values(array_filter(wizardDeferralCalls($page), fn (array $call): bool => $call['only'] !== null));
    expect(array_column($gates, 'only'))->toBe(['email,email.*', 'card,card.*,vat,vat.*']);

    // The positive control: with a card typed the gate passes and the reader moves on.
    $page->type('input[placeholder="4242424242424242"]', '4242424242424242')
        ->click(WD_NEXT)
        ->assertAttribute('[data-oriel-wizard-step="confirm"]', 'aria-current', 'step')
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);

it('places the order once every step is filled', function () {
    $page = wizardDeferralPage();

    $page->type('input[placeholder="ada@example.com"]', 'ada@example.com')->click(WD_NEXT)
        ->assertPresent('input[placeholder="4242424242424242"]')
        ->type('input[placeholder="4242424242424242"]', '4242424242424242')
        ->click(WD_NEXT)
        ->click('form [data-slot="wizard-submit"]')
        ->assertSee('Order placed')
        ->assertNoJavaScriptErrors();
});
