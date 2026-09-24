<?php

declare(strict_types=1);

use Oriel\Oriel\Page;

/**
 * ADR-0102: the page's re-evaluation endpoint reaching an action's modal, at the
 * browser layer, on /oriel-reactive.
 *
 * Rule 6 binds this file as it binds OrielReactiveTest.php: the round trip is a
 * CSRF-bearing POST, and both Pest layers run inside Laravel's testing exemption,
 * so the accepted request was verified live against the .test site and recorded
 * in the ADR. Rule 9 binds it too: the modal's round trip is something the CLIENT
 * does, so its URL, payload and the prop it asks for are asserted, not only the
 * fields that come back.
 */
const MODAL_REACTIVE_PATH = '/oriel-reactive/'.Page::REACTIVE_SEGMENT;

/** Records every XHR with its url, body and the partial it asked for. */
const MODAL_PROBE_JS = <<<'JS'
(function () {
    if (window.__modalProbe) { return; }
    window.__modalProbe = true;
    window.__modalCalls = [];

    var open = XMLHttpRequest.prototype.open;
    var header = XMLHttpRequest.prototype.setRequestHeader;
    var send = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this.__call = { method: method, url: String(url), partial: null, body: null };
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
        if (this.__call && name === 'X-Inertia-Partial-Data') { this.__call.partial = value; }
        return header.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        if (this.__call) {
            this.__call.body = typeof body === 'string' ? body : null;
            window.__modalCalls.push(this.__call);
        }
        return send.apply(this, arguments);
    };
})();
JS;

/**
 * @return list<array{method: string, url: string, partial: ?string, body: ?string}>
 */
function modalCalls(mixed $page): array
{
    return array_values((array) ($page->script('window.__modalCalls') ?? []));
}

function openEstimateModal(): mixed
{
    $page = withoutMotion(visit('/oriel-reactive')->inLightMode());
    $page->script(MODAL_PROBE_JS);

    $page->click('button:has-text("Estimate delivery")')
        ->assertVisible('[role="dialog"] [data-oriel-select="method"]');

    return $page;
}

function chooseInModal(mixed $page, string $select, string $option): void
{
    $page->click('[role="dialog"] [data-oriel-select="'.$select.'"]')
        ->click('[role="option"] >> text="'.$option.'"');
}

/**
 * @return list<string>
 */
function modalLabels(mixed $page): array
{
    return array_map('strval', (array) $page->script('[...document.querySelectorAll(\'[role="dialog"] label\')].map((label) => label.textContent.trim())'));
}

it('reveals a modal field from its own state and writes the server\'s answer into another', function () {
    $page = openEstimateModal();

    expect(modalLabels($page))->toBe(['Delivery method', 'Arrives in']);

    chooseInModal($page, 'method', 'Express');
    $page->assertSeeIn('[role="dialog"]', 'Express fee');

    expect(modalLabels($page))->toBe(['Delivery method', 'Arrives in', 'Express fee'])
        ->and($page->script('document.querySelector(\'[role="dialog"] input\').value'))->toBe('1 working day');

    // Rule 9: the page's endpoint, the modal's own state naming its action, and
    // the action scope as the ONLY thing asked for.
    $reactive = collect(modalCalls($page))->filter(fn (array $call): bool => str_contains($call['url'], MODAL_REACTIVE_PATH))->values();

    expect($reactive)->toHaveCount(1)
        ->and($reactive[0]['partial'])->toBe(Page::ACTION_SCOPE_PROP)
        ->and(json_decode((string) $reactive[0]['body'], true)[Page::REACTIVE_KEY])->toMatchArray([
            'updated' => 'method',
            Page::REACTIVE_ACTION_KEY => 'estimate',
            'state' => ['method' => 'express', 'eta' => '5 working days'],
        ]);
});

it('submits the fields the modal shows to its own endpoint, carrying nothing of the round trip', function () {
    $page = openEstimateModal();

    chooseInModal($page, 'method', 'Express');
    $page->assertSeeIn('[role="dialog"]', 'Express fee');

    $page->click('[role="dialog"] button:has-text("Send estimate")')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Estimate sent: express, 1 working day')
        ->assertNoJavaScriptErrors();

    $submit = collect(modalCalls($page))->first(fn (array $call): bool => str_ends_with($call['url'], '/oriel-reactive/estimate'));
    $body = json_decode((string) $submit['body'], true);

    expect($body)->toMatchArray(['method' => 'express', 'eta' => '1 working day', 'fee' => '9.50'])
        ->and($body)->not->toHaveKeys([Page::REACTIVE_KEY, Page::REACTIVE_ACTION_KEY]);
});

it('refunds the row the modal was opened from, after its round trip answered with the table\'s template', function () {
    $page = withoutMotion(visit('/oriel-reactive')->inLightMode());
    $page->script(MODAL_PROBE_JS);

    $page->click('[data-slot="table-body"] tr:nth-child(2) button:has-text("Refund")')
        ->assertVisible('[role="dialog"] [data-oriel-select="reason"]');

    chooseInModal($page, 'reason', 'Something else');
    $page->assertSeeIn('[role="dialog"]', 'Tell us what happened')
        ->type('[role="dialog"] textarea', 'The box was empty')
        ->click('[role="dialog"] button:has-text("Request refund")')
        ->assertSee('Refund requested for order A-1002: other')
        ->assertNoJavaScriptErrors();

    // The submit went to the row's own url: the modal kept the one the table
    // filled with the row's key, not the `{key}` template the page answered with.
    // The GET beside it is the prefill fetch, which reads the same row's url.
    expect(collect(modalCalls($page))->filter(fn (array $call): bool => $call['method'] === 'POST' && str_contains($call['url'], '/oriel-reactive/refund/'))->pluck('url')->values()->all())
        ->toHaveCount(1)
        ->each->toEndWith('/oriel-reactive/refund/A-1002');
});

it('opens a row\'s modal on its fetched values and re-evaluates once, so a prefilled condition is already met', function () {
    $page = withoutMotion(visit('/oriel-reactive')->inLightMode());
    $page->script(MODAL_PROBE_JS);

    // Order A-1003's last reason was "Something else", so its note is on screen
    // without the reader choosing anything.
    $page->click('[data-slot="table-body"] tr:nth-child(3) button:has-text("Refund")')
        ->assertSeeIn('[role="dialog"]', 'Tell us what happened');

    expect($page->script('document.querySelector(\'[role="dialog"] textarea\').value'))->toBe('Left at the wrong address');

    $opening = collect(modalCalls($page))->filter(fn (array $call): bool => str_contains($call['url'], MODAL_REACTIVE_PATH))->values();

    expect($opening)->toHaveCount(1)
        ->and(json_decode((string) $opening[0]['body'], true)[Page::REACTIVE_KEY])->toMatchArray(['updated' => null, Page::REACTIVE_ACTION_KEY => 'refund']);

    // The control: an order with nothing to prefill opens on the defaults and
    // sends nothing until the reader chooses.
    $page->click('[role="dialog"] [data-slot="dialog-close"]');
    $page->script('window.__modalCalls = []');
    $page->click('[data-slot="table-body"] tr:nth-child(1) button:has-text("Refund")')
        ->assertVisible('[role="dialog"] [data-oriel-select="reason"]');

    expect(modalLabels($page))->toBe(['Reason'])
        ->and(collect(modalCalls($page))->filter(fn (array $call): bool => str_contains($call['url'], MODAL_REACTIVE_PATH))->all())->toBe([]);
});

it('keeps each side\'s round trip out of the other under a click-through modal', function () {
    $page = withoutMotion(visit('/oriel-reactive')->inLightMode());
    $page->script(MODAL_PROBE_JS);

    // The page form's own state reveals its company branch first.
    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Company"');
    $page->assertSee('Company name');

    // The modal's round trip asks for the modal alone, so the branch the page
    // form's state revealed behind it stays on the page.
    $page->click('button:has-text("Estimate delivery")');
    chooseInModal($page, 'method', 'Express');
    $page->assertSeeIn('[role="dialog"]', 'Express fee')
        ->assertSee('Company name')
        ->assertSee('VAT number');

    // And the page form's round trip, made through the modal it leaves usable,
    // never reaches the modal. Since the ADR-0048 amendment of 2026-09-24 it asks
    // for its own form alone, so it rebuilds neither the modal nor the envelope.
    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Individual"');
    $page->assertSee('Full name')
        ->assertSeeIn('[role="dialog"]', 'Express fee');

    expect(modalLabels($page))->toBe(['Delivery method', 'Arrives in', 'Express fee'])
        ->and(collect(modalCalls($page))->pluck('partial')->filter()->values()->all())->toBe([Page::FORM_SCOPE_PROP, Page::ACTION_SCOPE_PROP, Page::FORM_SCOPE_PROP]);
});

it('passes axe with the modal open and its revealed field drawn, in both modes', function () {
    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = withoutMotion(visit('/oriel-reactive')->{$mode}());

        $page->click('button:has-text("Estimate delivery")');
        chooseInModal($page, 'method', 'Pick up in store');

        $page->assertSeeIn('[role="dialog"] label >> nth=2', 'Store');

        expect(modalLabels($page))->toBe(['Delivery method', 'Arrives in', 'Store']);

        $page->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
