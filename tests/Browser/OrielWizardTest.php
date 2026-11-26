<?php

declare(strict_types=1);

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
        // The stepper below is the same node outside a form. Its label is its progress list's
        // accessible name rather than visible text, exactly as the gated wizard's is, so the
        // assertion is on a step it draws.
        ->assertSee('A read-only stepper')
        ->assertVisible('[data-oriel-wizard-step="ship-something"]')
        ->assertNoAccessibilityIssues()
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
    // A first-step-only scan never sees the Back control, the completed markers, or a compound
    // field's chip row, which is the state an author actually reaches.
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

// A repeater's rule keys are three segments deep (`tasks.*.name`), and the `name` plus `name.*`
// rule of thumb is two. So a step holding a repeater gates on nothing unless the repeater
// contributes its template's own field names as patterns. Core pins the request; these pin what
// the reader experiences when it is wrong: a Next that lets an invalid row past and a final
// submit that fails on a step already left behind.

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

    // Go back and break the row, then return to the last step and submit. The concealed-errors
    // contract has to reveal People, which it reaches through the repeater's own collected name.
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

it('takes a step label out of the picture and leaves it in the name', function () {
    // The geometry is the claim, not the class. `sr-only` clips an element to a 1px box and leaves
    // it in the accessible tree, so what separates a hidden label from a dropped one is that the
    // painted box is tiny while the text is still there. The unflagged third step of the same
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
            // The name survives: the panel still resolves through the button, and the button still
            // contains the word.
            ->and($read['hidden']['panelLabelledBy'])->toBe($read['hidden']['stepId']);

        $page->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
