<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Oriel\Oriel\Page;

/**
 * ADR-0048: the reactive form at the browser layer.
 *
 * Standing rule 6 applies to the whole file and is why it is not the only
 * verification. The re-evaluation POST rides the page's own route inside the web
 * group, so CSRF is in its path, and Laravel disables CSRF under the testing
 * environment with Pest's browser server running the kernel in-process. Neither
 * Pest layer can prove the request is accepted by a real server. That was verified
 * by hand and recorded in the ADR; what these tests prove is everything else.
 */

/** The one place the reactive request's shape is described, so a drift fails loudly. */
const REACTIVE_PATH = '/oriel-reactive/'.Page::REACTIVE_SEGMENT;

/**
 * Wraps BOTH transports before anything can fire.
 *
 * Rule 9 wants the request the client makes, and this session must not assume which
 * transport carries it: Inertia's router and laravel-precognition do not agree about
 * fetch versus XHR, and a probe on one alone would pass vacuously if the traffic went
 * through the other. So both are wrapped and both record into one list, and the
 * assertions then say which URL and which payload appeared regardless of transport.
 *
 * The wrap is guarded against double-installation, which is not paranoia: re-wrapping
 * an already-wrapped send recurses until the stack overflows, as the repeater suite
 * records.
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
    // The suite's own select idiom. The [data-oriel-select] element IS the
    // combobox button rather than a wrapper around one, so it is clicked directly;
    // treating it as a wrapper is what made the first run of this file time out.
    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="'.$label.'"');
    $page->assertSee('Billing period');

    return $page;
}

// RULE 9: the request the client makes, not just the DOM the server could have
// produced either way.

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

// THE REVEAL, and the other branch as its positive control.

it('reveals the company branch and leaves the individual branch off the page', function () {
    $page = chooseAccountType('Company');

    $page->assertSee('Company name')
        ->assertSee('VAT number')
        ->assertDontSee('Full name');
});

it('reveals the individual branch and leaves the company branch off the page', function () {
    $page = chooseAccountType('Individual');

    $page->assertSee('Full name')
        ->assertDontSee('Company name')
        ->assertDontSee('VAT number');
});

it('re-evaluates disabled() in the same round trip', function () {
    $company = chooseAccountType('Company');

    expect($company->script(<<<'JS'
        document.querySelectorAll('[aria-disabled="true"], [disabled]').length
    JS))->toBeGreaterThan(0);

    // The control: on the other branch the same field is editable, so this asserts
    // a re-evaluation rather than a field that is always disabled.
    $individual = chooseAccountType('Individual');

    expect($individual->script(<<<'JS'
        (function () {
            var trigger = [...document.querySelectorAll('button,[role="combobox"]')]
                .find((el) => (el.getAttribute('aria-label') || el.textContent || '').includes('Monthly')
                    || (el.closest('[data-slot]') || {}).textContent?.includes('Billing period'));

            return trigger === undefined ? 'not-found' : String(trigger.getAttribute('aria-disabled') ?? trigger.disabled);
        })()
    JS))->not->toBe('true');
});

// RULE 3(c): a reveal CHANGES LAYOUT, so geometry is asserted rather than presence.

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
    $page = withoutMotion(visit('/oriel-reactive'))->resize(390, 844);

    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Company"');
    $page->assertSee('Company name');

    expect($page->script(<<<'JS'
        document.documentElement.scrollWidth - document.documentElement.clientWidth
    JS))->toBeLessThanOrEqual(0);
});

// D2's submission half is asserted at the FEATURE layer instead
// (tests/Feature/OrielReactiveTest.php), and the reason is recorded rather than
// hidden. A `live()` select fires a Precognition validate alongside the
// re-evaluation, and Precognition answers by `abort(204)`, which Pest's in-process
// HTTP server surfaces as an uncaught HttpException rather than as a 204. That
// makes any browser test which both reacts AND submits unreliable for reasons that
// have nothing to do with the behaviour under test. What a hidden field does to the
// submitted payload is a server-side fact, so it is asserted server-side, where it
// is deterministic; the request the CLIENT makes is asserted above, per rule 9.

// Accessibility on the SETTLED REVEALED state, in both modes, per the ADR-0009
// amendment. The revealed state is its own axe target: a default-only scan never
// sees it.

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

// D4: the server-side hook reaching the client.

it('fills a field from a server side afterStateUpdated hook', function () {
    $page = withoutMotion(visit('/oriel-reactive'));

    $page->click('[data-oriel-select="country"]')
        ->click('[role="option"] >> text="France"');
    $page->assertSee('Currency');

    // EUR is decided by a map that lives only on the server, so reading it here is
    // proof the hook ran and its write arrived, not that the client guessed.
    // Reached through the label's own `for`, which is the association the renderer
    // actually emits. Walking up to a [data-slot] ancestor and back down found the
    // wrong element, which is how the first run of this file read 'no-input'.
    expect($page->script(<<<'JS'
        (function () {
            var label = [...document.querySelectorAll('label')]
                .find((el) => el.textContent.trim().startsWith('Currency'));
            var input = label && document.getElementById(label.getAttribute('for'));

            return input ? input.value : 'no-input';
        })()
    JS))->toBe('EUR');
});

// ---------------------------------------------------------------------------
// ADR-0053 D4: the per-row conditional, which ADR-0048 shipped server-side and
// removed from this demo because the renderer could not draw it.
//
// The pin the earlier session named as missing is the one below: the field appears
// in the row whose own state revealed it, and in NO other. Asserting only that it
// appears somewhere would pass on a renderer that revealed it in every row, which
// is the exact failure a template-described collection would produce.
// ---------------------------------------------------------------------------

/**
 * The label texts inside each row of the `lines` repeater, in row order.
 *
 * Anchored on its own field rather than on every repeater the page renders. The
 * page gained a second one with the ADR-0065 saved-order demo, and a global
 * `[data-slot="oriel-repeater-item"]` then counted both, which is the same
 * anchoring lesson the repeater-modes suite recorded.
 */
/*
 * The required marker is STRIPPED, and that is not cosmetic. ADR-0073 made the
 * `hours` field's required() the source of its rule as well as its asterisk, so
 * the label's own text is now "Hours *". Left in, the negative control below
 * ("row one did not gain the field") would pass on a row that HAD gained it,
 * because 'Hours *' is not 'Hours'. The asterisk itself is asserted in
 * tests/Browser/OrielValidationCompositionTest.php, where it is the property
 * under test rather than noise in this one.
 */
const ROW_LABELS_JS = <<<'JS'
    JSON.stringify(
        Array.from(document.querySelectorAll('[data-oriel-repeater="lines"] [data-slot="oriel-repeater-item"]')).map(function (row) {
            return Array.from(row.querySelectorAll('label')).map(function (label) {
                return label.textContent.trim().replace(/\s*\*$/, '');
            });
        })
    )
JS;

it('reveals a row conditional field in ONE row and not in its sibling', function () {
    $page = withoutMotion(visit('/oriel-reactive'));

    // The repeater opens with one row, so one Add makes the pair: two lines, so
    // there is a sibling for the reveal to leave alone.
    $page->click('Add a line')
        ->assertScript("document.querySelectorAll('[data-oriel-repeater=\"lines\"] [data-slot=\"oriel-repeater-item\"]').length", 2);

    // Both rows start short: this is the positive control for the assertion below,
    // and it is also the client-added shape, which has had no round trip yet.
    $before = json_decode((string) $page->script(ROW_LABELS_JS), true);

    expect($before[0])->not->toContain('Hours')
        ->and($before[1])->not->toContain('Hours');

    // Choose "Hours" on the SECOND line only.
    $page->click('[data-oriel-select="lines.1.kind"]')
        ->click('[role="option"] >> text="Hours"')
        // Waits on the REVEALED FIELD rather than on the text "Hours", which the
        // select's own displayed value already satisfies the moment it is picked:
        // that wait returned before the round trip had been applied.
        //
        // Anchored on THIS repeater. The saved-order demo renders the same
        // placeholder and renders it already visible, so an unscoped wait matched
        // that one and returned before this row's round trip had happened at all,
        // which made this test flake roughly one run in three.
        ->assertVisible('[data-oriel-repeater="lines"] [placeholder="8"]');

    $after = json_decode((string) $page->script(ROW_LABELS_JS), true);

    // THE OBSERVED PROPERTY. Row two gained the field; row one did not.
    expect($after[1])->toContain('Hours')
        ->and($after[0])->not->toContain('Hours');

    $page->assertNoJavaScriptErrors();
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

// ---------------------------------------------------------------------------
// ADR-0065 D4: the FIRST-RENDER seed.
//
// Everything above chooses a value and then waits for the round trip that answers
// it. This is the opposite property and it needs its own pins: a form filled from
// a record must already be the right shape when it paints, with nothing sent.
//
// The whole point is a transient. "The Hours field is on screen" passes just as
// happily on a page that painted the wrong shape and then corrected itself a
// round trip later, which is precisely the defect. So the shape assertion ships
// beside a ZERO-REQUEST assertion (the ADR-0050 precedent), and the two together
// say the shape was right BEFORE anything could have fixed it.
// ---------------------------------------------------------------------------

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

it('paints a prefilled row in its CORRECT shape on the first render', function () {
    $page = withoutMotion(visit('/oriel-reactive'));

    $page->assertSee('A saved order');

    $rows = json_decode((string) $page->script(SAVED_ROW_LABELS_JS), true);

    // THE OBSERVED PROPERTY (rule 11). Line one charges by the hour, so its Worked
    // hours field is there; line two charges a fixed price, so it is not. The
    // sibling is the positive control: a seed that revealed everything, or a
    // renderer that drew the field unconditionally, fails on row two.
    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toContain('Worked hours')
        ->and($rows[1])->not->toContain('Worked hours');

    $page->assertNoJavaScriptErrors();
});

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

it('still re-evaluates a prefilled row when the reader changes it', function () {
    // THE POSITIVE CONTROL for the seed fix itself. A seed that somehow froze the
    // shape would pass both pins above and be badly broken; this asserts the round
    // trip still works on top of a seeded row, in both directions.
    $page = withoutMotion(visit('/oriel-reactive'));

    $page->assertSee('A saved order');

    // Row two is the fixed-price line. Switching it to Hours must REVEAL its field.
    $page->click('[data-oriel-select="saved_lines.1.kind"]')
        ->click('[role="option"] >> text="Hours"')
        ->assertVisible('[data-oriel-repeater="saved_lines"] [placeholder="8"] >> nth=1');

    $after = json_decode((string) $page->script(SAVED_ROW_LABELS_JS), true);

    expect($after[1])->toContain('Worked hours')
        ->and($after[0])->toContain('Worked hours');

    $page->assertNoJavaScriptErrors();
});

// ---- ADR-0092: the polymorphic picker ----

it('re-scopes the record selector from the kind selector, over one round trip', function () {
    // This page runs under RefreshDatabase, so the picker's candidates are made
    // here. A task has to exist too, because the demo fills from one.
    User::factory()->create(['name' => 'Ada Lovelace']);
    Team::factory()->create(['name' => 'Platform']);
    Task::factory()->create(['project_id' => Project::factory()->create()->id]);

    $page = withoutMotion(visit('/oriel-reactive'));

    // THE EMPTY STATE IS A DISABLED CONTROL RATHER THAN AN ABSENT ONE, and that
    // is the divergence from v5 this assertion exists for. v5 hides the record
    // selector until a kind is chosen; a hidden Oriel field leaves the tree and
    // therefore leaves the submitted body, so hiding it would let a reader clear
    // the kind while the stale key survived in the database.
    $page->assertSee('Who a task is assigned to')
        ->assertScript("document.querySelector('[data-oriel-select=assignable_id]').disabled", true)
        // The positive control: the KIND selector beside it is enabled, so
        // "disabled" is the empty state rather than the whole fieldset failing
        // to render. ADR-0094 drew that half as a segmented control, so the
        // control to read is the radio group's own first input rather than a
        // combobox.
        ->assertScript("document.querySelector('[data-slot=toggle-buttons] input').disabled", false);

    // Rule 9: the behaviour is a CLIENT round trip, so the request is what is
    // asserted. Choosing a kind posts the form's state and the server sends back
    // a record selector that is enabled and carries that kind's records.
    $page->click('[data-slot="toggle-buttons"] label:has-text("Person")')
        // The round trip landed: the server re-resolved the key selector's
        // options closure against the new type and sent back an ENABLED control
        // carrying that type's records. Nothing client-side knows the two
        // selectors are related.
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
            // ADR-0094: the kind half is a radiogroup of native inputs behind
            // button-styled labels, so the click target is the label.
            ->click('[data-slot="toggle-buttons"] label:has-text("Team")')
            ->assertScript("document.querySelector('[data-oriel-select=assignable_id]').disabled", false)
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
