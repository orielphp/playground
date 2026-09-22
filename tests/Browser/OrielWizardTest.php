<?php

declare(strict_types=1);

// ADR-0009 layer 4 for ADR-0041. Covers walking the steps forward and back, the
// gate refusing an invalid step, the submit-time reveal of an earlier step, the
// multi-step modal end to end, the surviving effects chain, and axe in both modes
// including mid-wizard rather than only on the first step.

it('renders the first step, its progress list, and the read-only stepper', function () {
    $page = visit('/oriel-wizard');

    $page->assertSee('A gated wizard')
        ->assertAttribute('form [data-slot="wizard-steps"]', 'aria-label', 'Create a project')
        ->assertVisible('[data-oriel-wizard-step="project"]')
        ->assertVisible('[placeholder="Apollo"]')
        // Step one, so a Back control would have nothing to go back to.
        ->assertMissing('form [data-slot="wizard-previous"]')
        ->assertVisible('form [data-slot="wizard-next"]')
        ->assertSee('Continue')
        // The stepper below is the same node outside a form (W3). Its label is
        // its progress list's accessible name rather than visible text, exactly
        // as the gated wizard's is, so the assertion is on a step it draws.
        ->assertSee('A read-only stepper')
        ->assertVisible('[data-oriel-wizard-step="ship-something"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('blocks the next control on an invalid step and shows that step its errors', function () {
    $page = visit('/oriel-wizard');

    // Too short for min:2, so the gate's 422 keeps the reader here.
    $page->type('[placeholder="Apollo"]', 'A')
        ->type('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('form [data-slot="wizard-next"]')
        ->assertSee('The project field must be at least 2 characters.')
        ->assertAttribute('[data-oriel-wizard-step="project"]', 'aria-current', 'step')
        ->assertPresent('[data-oriel-wizard-step="project"] [data-oriel-wizard-step-error]')
        // The transport-failure line is for a 419/429/offline only, so a plain
        // validation failure must not show it.
        ->assertMissing('[data-slot="wizard-unavailable"]')
        ->assertNoJavaScriptErrors();
});

it('walks every step forward and back once each one is valid', function () {
    $page = visit('/oriel-wizard');

    $page->type('[placeholder="Apollo"]', 'Apollo')
        ->type('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('form [data-slot="wizard-next"]')
        ->assertAttribute('[data-oriel-wizard-step="people"]', 'aria-current', 'step')
        ->assertSee('Optional. Up to five invitations.')
        // Step two has no required field, so its gate passes with nothing typed.
        ->click('form [data-slot="wizard-next"]')
        ->assertAttribute('[data-oriel-wizard-step="review"]', 'aria-current', 'step')
        // The last step: the form's own submit label, drawn by the wizard.
        ->assertMissing('form [data-slot="wizard-next"]')
        ->assertSee('Create project')
        // Back the whole way, with no request in between.
        ->click('form [data-slot="wizard-previous"]')
        ->assertAttribute('[data-oriel-wizard-step="people"]', 'aria-current', 'step')
        ->click('form [data-slot="wizard-previous"]')
        ->assertAttribute('[data-oriel-wizard-step="project"]', 'aria-current', 'step')
        ->assertNoJavaScriptErrors();
});

it('reveals an earlier step when the final submit names one of its fields', function () {
    $page = visit('/oriel-wizard');

    $page->type('[placeholder="Apollo"]', 'Apollo')
        ->type('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('form [data-slot="wizard-next"]')
        ->click('form [data-slot="wizard-next"]')
        ->assertAttribute('[data-oriel-wizard-step="review"]', 'aria-current', 'step');

    // Back to step one to break it, then forward again through the markers, which
    // stay reachable because the reader already got past them.
    $page->click('[data-oriel-wizard-step="project"]')
        ->type('[placeholder="Apollo"]', 'A')
        ->click('[data-oriel-wizard-step="review"]')
        ->assertAttribute('[data-oriel-wizard-step="review"]', 'aria-current', 'step');

    // The real submit runs every rule. It names a field two steps back, and a
    // marked-but-not-shown step would be unfindable, so the reveal NAVIGATES.
    $page->type('[placeholder="grace@example.com"]', 'grace@example.com')
        ->click('form [data-slot="wizard-submit"]')
        ->assertAttribute('[data-oriel-wizard-step="project"]', 'aria-current', 'step')
        ->assertSee('The project field must be at least 2 characters.')
        ->assertNoJavaScriptErrors();
});

it('persists on a valid submit through the one route the steps validated against', function () {
    $page = withoutMotion(visit('/oriel-wizard'));

    $page->type('[placeholder="Apollo"]', 'Apollo')
        ->type('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('form [data-slot="wizard-next"]')
        ->click('form [data-slot="wizard-next"]')
        ->type('[placeholder="grace@example.com"]', 'grace@example.com')
        ->click('These details are right')
        ->click('form [data-slot="wizard-submit"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Apollo created')
        ->assertNoJavaScriptErrors();
});

it('scans mid-wizard rather than only on the first step, in both modes', function () {
    // A first-step-only scan never sees the Back control, the completed markers,
    // or a compound field's chip row, which is the state an author actually
    // reaches (the ADR-0009 non-default-state rule).
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark' ? visit('/oriel-wizard')->inDarkMode() : visit('/oriel-wizard')->inLightMode());

        $page->type('[placeholder="Apollo"]', 'Apollo')
            ->type('[placeholder="ada@example.com"]', 'ada@example.com')
            ->click('form [data-slot="wizard-next"]')
            ->assertAttribute('[data-oriel-wizard-step="people"]', 'aria-current', 'step')
            ->assertVisible('form [data-slot="wizard-previous"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('scans an erroring step in dark mode, where the marker and the error text sit together', function () {
    $page = withoutMotion(visit('/oriel-wizard')->inDarkMode());

    $page->type('[placeholder="Apollo"]', 'A')
        ->type('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('form [data-slot="wizard-next"]')
        ->assertPresent('[data-oriel-wizard-step-error]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ---- ADR-0041 S1: the multi-step modal ----

it('walks the multi-step modal end to end', function () {
    $page = withoutMotion(visit('/oriel-actions'));

    $page->click('Start the setup')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('Set up a project')
        // The wizard owns the footer, so the modal's own submit is not drawn
        // alongside its Next.
        ->assertVisible('form [data-slot="wizard-next"]')
        ->assertMissing('form [data-slot="wizard-submit"]')
        ->type('[placeholder="Artemis"]', 'Artemis')
        ->type('[placeholder="contact@example.com"]', 'ada@example.com')
        ->click('form [data-slot="wizard-next"]')
        ->assertAttribute('[data-oriel-wizard-step="people"]', 'aria-current', 'step')
        ->click('form [data-slot="wizard-next"]')
        ->assertVisible('form [data-slot="wizard-submit"]')
        ->type('[placeholder="owner@example.com"]', 'grace@example.com')
        ->click('These details are right')
        ->click('form [data-slot="wizard-submit"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Artemis set up')
        ->assertNoJavaScriptErrors();
});

it('scans the multi-step modal open and settled, in both modes', function () {
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark' ? visit('/oriel-actions')->inDarkMode() : visit('/oriel-actions')->inLightMode());

        $page->click('Start the setup')
            ->assertVisible('[data-slot="dialog-content"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// ---- The surviving effects chain, kept as the escape hatch ----

it('still runs the effects chain, which picks its own second step', function () {
    $page = withoutMotion(visit('/oriel-actions'));

    $page->click('Start a chain that picks its own second step')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('What are you setting up?')
        ->click('A team')
        ->click('Continue')
        // The second modal was BUILT from the first answer, which is the thing a
        // declared wizard cannot express.
        ->assertSee('Who is joining?')
        ->assertNoJavaScriptErrors();
});

// ---- ADR-0043 I1 at the browser layer ----
//
// A repeater's rule keys are three segments deep (`tasks.*.name`), and the
// ADR-0041 rule of thumb sends `name` plus `name.*`, which is two. So a step
// holding a repeater gates on nothing unless the repeater contributes its
// template's own field names as patterns. Core pins the request; these pin what
// the reader experiences when it is wrong: a Next that lets an invalid row past
// and a final submit that fails on a step already left behind.

it('gates a step on a repeater row inside it, not just on the fields beside it', function () {
    $page = withoutMotion(visit('/oriel-wizard'));

    $page->type('[placeholder="Apollo"]', 'Apollo')
        ->type('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('form [data-slot="wizard-next"]')
        ->assertAttribute('[data-oriel-wizard-step="people"]', 'aria-current', 'step');

    // One row, too short for the min:3 on its own three-segment rule key.
    $page->click('[data-slot="oriel-repeater-add"]')
        ->fill('[placeholder="Name the task"]', 'no')
        ->click('form [data-slot="wizard-next"]');

    // The gate held: still on People, with the message on the row that failed.
    $page->assertAttribute('[data-oriel-wizard-step="people"]', 'aria-current', 'step')
        ->assertSee('The tasks.0.name field must be at least 3 characters.')
        ->assertMissing('[data-slot="wizard-unavailable"]')
        ->assertNoJavaScriptErrors();

    // Positive control: a valid row lets the same click through, so the gate is
    // refusing this row rather than refusing everything.
    $page->fill('[placeholder="Name the task"]', 'Kick off')
        ->click('form [data-slot="wizard-next"]')
        ->assertAttribute('[data-oriel-wizard-step="review"]', 'aria-current', 'step')
        ->assertNoJavaScriptErrors();
});

it('reveals the step holding a repeater when the final submit names one of its rows', function () {
    $page = withoutMotion(visit('/oriel-wizard'));

    $page->type('[placeholder="Apollo"]', 'Apollo')
        ->type('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('form [data-slot="wizard-next"]')
        ->click('[data-slot="oriel-repeater-add"]')
        ->fill('[placeholder="Name the task"]', 'Kick off')
        ->click('form [data-slot="wizard-next"]')
        ->assertAttribute('[data-oriel-wizard-step="review"]', 'aria-current', 'step');

    // Go back and break the row, then return to the last step and submit. The
    // concealed-errors contract (ADR-0032 T2) has to reveal People, which it
    // reaches through the repeater's own collected name.
    $page->click('[data-oriel-wizard-step="people"]')
        ->fill('[placeholder="Name the task"]', 'no')
        ->click('[data-oriel-wizard-step="review"]')
        ->type('[placeholder="grace@example.com"]', 'grace@example.com')
        ->click('These details are right')
        ->click('form [data-slot="wizard-submit"]');

    $page->assertAttribute('[data-oriel-wizard-step="people"]', 'aria-current', 'step')
        ->assertSee('The tasks.0.name field must be at least 3 characters.')
        ->assertNoJavaScriptErrors();
});

// ---- ADR-0087: the wizard's own label setters ----

it('lets the wizard\'s own word beat the modal\'s on the last step', function () {
    $page = withoutMotion(visit('/oriel-wizard'));

    // Both words are on the wire: the modal says "Save the setup" and the
    // wizard says "Create the team". A test that set only one would pass on a
    // renderer with no precedence at all.
    $page->click('Set up a team')
        ->assertVisible('[data-slot="dialog-content"] [data-slot="wizard-cancel"]')
        ->click('[data-slot="dialog-content"] [data-slot="wizard-next"]')
        ->assertSeeIn('[data-slot="dialog-content"] [data-slot="wizard-submit"]', 'Create the team')
        // Scoped to the dialog on purpose: the section's own prose names both
        // words, so a page-wide assertion here would fail on the description
        // rather than on the button.
        ->assertDontSeeIn('[data-slot="dialog-content"]', 'Save the setup')
        ->assertNoJavaScriptErrors();
});

it('draws the cancel on the first step only, and dismisses without submitting', function () {
    $page = withoutMotion(visit('/oriel-wizard'));

    $page->click('Set up a team')
        ->assertSeeIn('[data-slot="dialog-content"] [data-slot="wizard-cancel"]', 'Not now')
        // Past the first step Back is the way out, which is v5's placement.
        ->click('[data-slot="dialog-content"] [data-slot="wizard-next"]')
        ->assertMissing('[data-slot="dialog-content"] [data-slot="wizard-cancel"]')
        ->click('[data-slot="dialog-content"] [data-slot="wizard-previous"]')
        ->assertVisible('[data-slot="dialog-content"] [data-slot="wizard-cancel"]')
        ->click('[data-slot="dialog-content"] [data-slot="wizard-cancel"]')
        ->assertMissing('[data-slot="dialog-content"] [data-slot="wizard-cancel"]')
        // It dismissed rather than posting: no success notification, and the
        // reader is still on the page they started on.
        ->assertDontSee('Apollo created')
        ->assertPathIs('/oriel-wizard')
        ->assertNoJavaScriptErrors();
});

it('scans the labelled wizard modal in both modes, on both of its steps', function () {
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark' ? visit('/oriel-wizard')->inDarkMode() : visit('/oriel-wizard')->inLightMode());

        // First step: the cancel is painted here and nowhere else, so this is
        // the only state that scans it.
        $page->click('Set up a team')
            ->assertVisible('[data-slot="dialog-content"] [data-slot="wizard-cancel"]')
            ->assertNoAccessibilityIssues()
            ->click('[data-slot="dialog-content"] [data-slot="wizard-next"]')
            ->assertVisible('[data-slot="dialog-content"] [data-slot="wizard-submit"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// ---- ADR-0090: the two closers ----

it('draws no step strip under hiddenHeader while every panel keeps a name', function () {
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark' ? visit('/oriel-wizard')->inDarkMode() : visit('/oriel-wizard')->inLightMode());

        // The positive control the suppression needs: the gated wizard above it
        // on the same page still paints its strip, so "no strip" here is the
        // flag working rather than the whole surface failing to render.
        $page->assertVisible('form [data-slot="wizard-steps"]')
            ->assertSee('A wizard with no step strip')
            ->assertPresent('[data-oriel-wizard-panel="upload"]')
            ->assertMissing('[data-oriel-wizard-step="upload"]')
            // The half a presence check would miss. With the strip gone the
            // button that named the panel is gone too, so the panel names
            // itself or it has no name at all.
            ->assertAttributeMissing('[data-oriel-wizard-panel="upload"]', 'aria-labelledby')
            ->assertAttribute('[data-oriel-wizard-panel="upload"]', 'aria-label', 'Upload')
            ->assertSee('Choose the file to read.')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// ---- ADR-0094: the step's own hidden label ----

it('takes a step label out of the picture and leaves it in the name', function () {
    // THE GEOMETRY IS THE CLAIM, NOT THE CLASS (rule 3c). `sr-only` clips an
    // element to a 1px box and leaves it in the accessible tree, so what
    // separates a hidden label from a dropped one is that the painted box is
    // tiny while the text is still there. The unflagged third step of the same
    // wizard is the positive control: same strip, same markup, a painted label.
    $measure = <<<'JS'
        (function () {
            var read = function (id, word) {
                var step = document.querySelector('[data-oriel-wizard-step="' + id + '"]');
                // The LEAF span only: the button's flex wrapper has the same
                // textContent, and it is the one that comes first in document
                // order, so matching on text alone measures the wrong box.
                var span = Array.prototype.slice.call(step.querySelectorAll('span')).filter(function (s) {
                    return s.children.length === 0 && s.textContent.trim() === word;
                })[0];

                return {
                    width: span === undefined ? null : Math.round(span.getBoundingClientRect().width),
                    stepId: step.id,
                    panelLabelledBy: document
                        .querySelector('[data-oriel-wizard-panel="' + id + '"]')
                        .getAttribute('aria-labelledby'),
                };
            };

            return { hidden: read('build', 'Build'), shown: read('publish', 'Publish') };
        })()
    JS;

    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark' ? visit('/oriel-wizard')->inDarkMode() : visit('/oriel-wizard')->inLightMode());

        $page->assertSee('A stepper with icon-only markers');

        $read = $page->script($measure);

        expect($read['hidden']['width'])->not->toBeNull()
            ->and($read['hidden']['width'])->toBeLessThan(4)
            ->and($read['shown']['width'])->toBeGreaterThan(20)
            // The NAME survives, which is the whole of why the refusal this
            // replaces was wrong: the panel still resolves through the button,
            // and the button still contains the word.
            ->and($read['hidden']['panelLabelledBy'])->toBe($read['hidden']['stepId']);

        $page->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('draws a first-step cancel in a modal wizard that never named the word', function () {
    // ADR-0090, BREAKING. "Start the setup" sets no cancelLabel anywhere, so
    // under the opt-in default it drew nothing. The word is the node's own
    // chrome.
    $page = withoutMotion(visit('/oriel-actions'));

    $page->click('Start the setup')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertVisible('[data-slot="wizard-cancel"]')
        ->assertSeeIn('[data-slot="wizard-cancel"]', 'Cancel')
        ->assertAttribute('[data-slot="wizard-cancel"]', 'type', 'button')
        ->click('[data-slot="wizard-cancel"]')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertNoJavaScriptErrors();
});
