<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Oriel\Oriel\Page;

// The CSRF-bearing re-evaluation POST cannot be proven by either Pest layer, so it is clicked
// live; these tests prove everything else.

/** The one place the reactive request's shape is described, so a drift fails loudly. */
const REACTIVE_PATH = '/oriel-reactive/'.Page::REACTIVE_SEGMENT;

/**
 * Wraps both transports before anything can fire.
 *
 * Inertia's router and laravel-precognition do not agree about fetch versus XHR, and a probe on
 * one alone would pass vacuously if the traffic went through the other. So both are wrapped and
 * both record into one list, and the assertions then say which URL and which payload appeared
 * regardless of transport.
 *
 * The wrap is guarded against double-installation: re-wrapping an already-wrapped send recurses
 * until the stack overflows.
 */
const PROBE_JS = <<<'JS'
(function () {
    if (window.__orielProbeInstalled) { return; }
    window.__orielProbeInstalled = true;
    window.__orielCalls = [];

    var send = XMLHttpRequest.prototype.send;
    var open = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (method, url) {
        this.__orielUrl = url;
        this.__orielMethod = method;
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        window.__orielCalls.push({
            transport: 'xhr',
            method: this.__orielMethod,
            url: this.__orielUrl,
            body: typeof body === 'string' ? body : null,
        });
        return send.apply(this, arguments);
    };

    var fetchImpl = window.fetch;
    window.fetch = function (input, init) {
        window.__orielCalls.push({
            transport: 'fetch',
            method: (init && init.method) || 'GET',
            url: typeof input === 'string' ? input : (input && input.url) || '',
            body: init && typeof init.body === 'string' ? init.body : null,
        });
        return fetchImpl.apply(this, arguments);
    };
})();
JS;

function chooseAccountType(string $label): object
{
    $page = withoutMotion(visit('/oriel-reactive'));

    $page->script(PROBE_JS);
    // The suite's own select idiom. The [data-oriel-select] element is the combobox button rather
    // than a wrapper around one, so it is clicked directly.
    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="'.$label.'"');
    // Billing period is on both branches, so only the branch's own field says the round trip landed.
    $page->assertSee(['Company' => 'Company name', 'Individual' => 'Full name'][$label]);

    return $page;
}

// The request the client makes, not just the DOM the server could have produced either way.

it('posts the form state to the page reactive endpoint on a live change', function () {
    $page = chooseAccountType('Company');

    $calls = $page->script('window.__orielCalls') ?? [];

    $reactive = collect($calls)->filter(
        fn (array $call): bool => str_contains((string) ($call['url'] ?? ''), REACTIVE_PATH)
    );

    expect($reactive)->not->toBeEmpty('No request reached '.REACTIVE_PATH.' on either transport.');

    $call = $reactive->first();

    expect(strtoupper((string) $call['method']))->toBe('POST');

    // The payload carries the framework key, the field that changed, and the
    // state. Asserting the CHANGED PATH matters as much as the state: without it
    // the server would replay every hook on the form rather than one field's.
    $body = (string) $call['body'];

    expect($body)->toContain('_oriel_reactive')
        ->and($body)->toContain('"updated":"type"')
        ->and($body)->toContain('company');
});

it('makes no reactive request at all for a field that is not live', function () {
    // The positive control for the assertion above: a request appearing is only
    // meaningful if one does NOT appear when nothing asked for it.
    $page = withoutMotion(visit('/oriel-reactive'));
    $page->script(PROBE_JS);

    $page->fill('Description', 'Consulting work');
    $page->assertSee('Billing period');

    $calls = $page->script('window.__orielCalls') ?? [];

    expect(collect($calls)->filter(
        fn (array $call): bool => str_contains((string) ($call['url'] ?? ''), REACTIVE_PATH)
    ))->toBeEmpty();
});

// A reveal changes layout, so geometry is asserted rather than presence.

it('lays the revealed fields out inside the form rather than merely present', function () {
    $page = chooseAccountType('Company');

    $geometry = $page->script(<<<'JS'
        (function () {
            var labels = [...document.querySelectorAll('label')];
            var label = labels.find((el) => el.textContent.trim().startsWith('Company name'));

            if (!label) { return { found: false }; }

            // The INPUT, reached through the label's own `for`. Measuring the
            // label's nearest [data-slot] ancestor measured the LABEL (19px of text)
            // rather than the control, which the height floor below caught.
            var field = document.getElementById(label.getAttribute('for'));

            if (!field) { return { found: false }; }

            var form = document.querySelector('form');
            var fieldBox = field.getBoundingClientRect();
            var formBox = form.getBoundingClientRect();

            return {
                found: true,
                height: Math.round(fieldBox.height),
                // Positive overflow means the revealed field is painted outside the
                // form's own box, which presence and axe both pass on.
                rightOverflow: Math.round(fieldBox.right - formBox.right),
                leftOverflow: Math.round(formBox.left - fieldBox.left),
                pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
            };
        })()
    JS);

    expect($geometry['found'])->toBeTrue()
        // A revealed field that collapsed to nothing is "visible" and unusable.
        ->and($geometry['height'])->toBeGreaterThan(20)
        ->and($geometry['rightOverflow'])->toBeLessThanOrEqual(0)
        ->and($geometry['leftOverflow'])->toBeLessThanOrEqual(0)
        ->and($geometry['pageOverflow'])->toBeLessThanOrEqual(0);
});

it('keeps the revealed fields inside the viewport at 390', function () {
    $page = resizeAndSettle(withoutMotion(visit('/oriel-reactive')), 390, 844);

    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Company"');
    $page->assertSee('Company name');

    expect($page->script(<<<'JS'
        document.documentElement.scrollWidth - document.documentElement.clientWidth
    JS))->toBeLessThanOrEqual(0);
});

// The submission half is asserted at the feature layer instead. A `live()` select fires a
// Precognition validate alongside the re-evaluation, and Precognition answers by `abort(204)`,
// which Pest's in-process HTTP server surfaces as an uncaught HttpException rather than as a
// 204. That makes any browser test which both reacts and submits unreliable for reasons that
// have nothing to do with the behaviour under test. What a hidden field does to the submitted
// payload is a server-side fact, so it is asserted server-side, where it is deterministic; the
// request the client makes is asserted above.

// Accessibility on the settled revealed state, in both modes. The revealed state is its own axe
// target: a default-only scan never sees it.

it('is accessible with a revealed branch in light mode', function () {
    $page = withoutMotion(visit('/oriel-reactive')->inLightMode());

    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Company"');
    $page->assertSee('Company name');

    $page->assertNoAccessibilityIssues();
});

it('is accessible with a revealed branch in dark mode', function () {
    $page = withoutMotion(visit('/oriel-reactive')->inDarkMode());

    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Company"');
    $page->assertSee('Company name');

    $page->assertNoAccessibilityIssues();
});

it('keeps what the reader typed in a row when that row shape changes', function () {
    // Shapes come from the response and values stay the client's, so a reveal cannot
    // wipe the line the reader was in the middle of writing.
    $page = withoutMotion(visit('/oriel-reactive'));

    $page->fill('[data-oriel-repeater="lines"] [placeholder="Consulting"] >> nth=0', 'Design review')
        ->click('[data-oriel-select="lines.0.kind"]')
        ->click('[role="option"] >> text="Hours"')
        ->assertVisible('[data-oriel-repeater="lines"] [placeholder="8"]')
        ->assertValue('[data-oriel-repeater="lines"] [placeholder="Consulting"] >> nth=0', 'Design review')
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with a row conditional revealed, in both modes', function () {
    foreach ([true, false] as $light) {
        $visit = visit('/oriel-reactive');
        $page = withoutMotion($light ? $visit->inLightMode() : $visit->inDarkMode());

        $page->click('[data-oriel-select="lines.0.kind"]')
            ->click('[role="option"] >> text="Hours"')
            ->assertVisible('[data-oriel-repeater="lines"] [placeholder="8"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// Everything above chooses a value and then waits for the round trip that answers it. This is
// the opposite property and it needs its own pins: a form filled from a record must already be
// the right shape when it paints, with nothing sent.
//
// The whole point is a transient. "The Hours field is on screen" passes just as happily on a
// page that painted the wrong shape and then corrected itself a round trip later. So the shape
// assertion ships beside a zero-request assertion, and the two together say the shape was right
// before anything could have fixed it.

/** The label texts inside each SAVED row, in row order. */
const SAVED_ROW_LABELS_JS = <<<'JS'
    JSON.stringify(
        Array.from(document.querySelectorAll('[data-oriel-repeater="saved_lines"] [data-slot="oriel-repeater-item"]')).map(function (row) {
            return Array.from(row.querySelectorAll('label')).map(function (label) {
                return label.textContent.trim();
            });
        })
    )
JS;

it('makes NO reactive request while painting that shape', function () {
    // The half that makes the assertion above mean "on the first render" rather
    // than "eventually". Without it the pin passes on the defect, because the
    // wrong shape corrects itself on the first round trip and the read lands after.
    $page = withoutMotion(visit('/oriel-reactive'));

    $page->script(PROBE_JS);
    $page->assertSee('A saved order');

    // Nothing has been touched, so nothing should have been asked of the server.
    $calls = $page->script('window.__orielCalls') ?? [];

    expect(collect($calls)->filter(
        fn (array $call): bool => str_contains((string) ($call['url'] ?? ''), REACTIVE_PATH)
    ))->toBeEmpty();

    // And the shape is still correct with that established, which is the two
    // assertions joined rather than merely adjacent.
    $rows = json_decode((string) $page->script(SAVED_ROW_LABELS_JS), true);

    expect($rows[0])->toContain('Worked hours')
        ->and($rows[1])->not->toContain('Worked hours');
});

it('re-scopes the record selector from the kind selector, over one round trip', function () {
    // This page runs under RefreshDatabase, so the picker's candidates are made
    // here. A task has to exist too, because the demo fills from one.
    User::factory()->create(['name' => 'Ada Lovelace']);
    Team::factory()->create(['name' => 'Platform']);
    Task::factory()->create(['project_id' => Project::factory()->create()->id]);

    $page = withoutMotion(visit('/oriel-reactive'));

    // The empty state is a disabled control rather than an absent one, and that is the divergence
    // from v5 this assertion exists for. v5 hides the record selector until a kind is chosen; a
    // hidden Oriel field leaves the tree and therefore leaves the submitted body, so hiding it
    // would let a reader clear the kind while the stale key survived in the database.
    $page->assertSee('Who a task is assigned to')
        ->assertScript("document.querySelector('[data-oriel-select=assignable_id]').disabled", true)
        // The positive control: the kind selector beside it is enabled, so "disabled" is the empty
        // state rather than the whole fieldset failing to render. That half is a segmented
        // control, so the control to read is the radio group's own first input rather than a
        // combobox.
        ->assertScript("document.querySelector('[data-slot=toggle-buttons] input').disabled", false);

    // The behaviour is a client round trip, so the request is what is asserted. Choosing a kind
    // posts the form's state and the server sends back a record selector that is enabled and
    // carries that kind's records.
    $page->click('[data-slot="toggle-buttons"] label:has-text("Person")')
        // The round trip landed: the server re-resolved the key selector's options closure against
        // the new type and sent back an enabled control carrying that type's records. Nothing
        // client-side knows the two selectors are related.
        ->assertScript("document.querySelector('[data-oriel-select=assignable_id]').disabled", false)
        ->click('[data-oriel-select="assignable_id"]')
        ->assertSee('Ada Lovelace')
        ->assertDontSee('Platform')
        ->assertNoJavaScriptErrors();
});

it('scans the picker in both modes, in its disabled state and its filled one', function () {
    User::factory()->create(['name' => 'Ada Lovelace']);
    Team::factory()->create(['name' => 'Platform']);
    Task::factory()->create(['project_id' => Project::factory()->create()->id]);

    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark' ? visit('/oriel-reactive')->inDarkMode() : visit('/oriel-reactive')->inLightMode());

        // The disabled empty state is the DEFAULT render here, so scanning only
        // it would miss the state a reader actually works in; both are scanned.
        $page->assertNoAccessibilityIssues()
            // The kind half is a radiogroup of native inputs behind button-styled labels, so the
            // click target is the label.
            ->click('[data-slot="toggle-buttons"] label:has-text("Team")')
            ->assertScript("document.querySelector('[data-oriel-select=assignable_id]').disabled", false)
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
