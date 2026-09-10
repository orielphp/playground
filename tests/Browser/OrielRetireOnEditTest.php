<?php

declare(strict_types=1);

// ADR-0009 layer 4 for ADR-0043 amendment 4, and the first test in this suite
// whose subject is a WINDOW rather than a state.
//
// The reported defect: after a failed submit, correct the offending values (the
// invalid styling clears as you type), then save. The corrected fields flashed
// their invalid outline again for the duration of the request and cleared when
// the response landed. Every assertion in this suite ran after a response, so
// every one of them passed on the live defect.
//
// Rule 11 makes the transient itself the property under test, which means the
// test has to observe the round trip from the inside. Two mechanisms make that
// possible and neither is a sleep:
//
//   - The delay. `?slow=1200` arms App\Http\Middleware\SlowSubmits for the
//     session, so the POST the form makes takes 1.2s. The middleware is armed on
//     a GET because a form's action is built by the resource route rather than
//     from the current URL, so the query string cannot be carried onto the POST.
//   - The sampler. A 40ms interval records which controls carry `aria-invalid`
//     and whether the submit is still disabled, and the assertions run over the
//     RECORDING rather than racing the window. A vacuous pass is impossible: the
//     first assertion is that samples were taken while the request was in
//     flight, so a window that closed too early fails rather than passes.
//
// Coverage is a plain field, a repeater item's field and a builder block's
// field in ONE submit, because the fix lives in the one place every field
// adapter's writes pass through (useOrielField). Three kinds through one seam is
// what proves the seam is shared.

/**
 * Samples, every 40ms, which of the form's controls are painted invalid and
 * whether the submit is still in flight.
 *
 * A control is named by its own field's label, which is what the reader sees;
 * the alternative (ids) are generated per render and say nothing. `disabled` on
 * the submit is `form.processing`, the same flag the renderer binds, so "was
 * this sample taken during the request" is read off the DOM rather than timed.
 */
const SAMPLE_INVALID_JS = <<<'JS'
    window.__orielFlash = [];

    if (window.__orielFlashTimer) {
        clearInterval(window.__orielFlashTimer);
    }

    window.__orielFlashTimer = setInterval(function () {
        var submit = document.querySelector('form button[type="submit"]');

        // The success path navigates away mid-recording, so there is a tick with
        // no form on the page. Recording nothing beats throwing inside a timer.
        if (submit === null) {
            return;
        }

        var marked = Array.from(document.querySelectorAll('form [aria-invalid]')).map(function (control) {
            var field = control.closest('[data-slot="field"]');
            var label = field === null ? null : field.querySelector('[data-slot="field-label"]');

            return label === null ? '?' : label.textContent.trim().replace(/\s*\*$/, '');
        });

        window.__orielFlash.push({ processing: submit.disabled, marked: marked });
    }, 40);
JS;

const STOP_SAMPLING_JS = <<<'JS'
    clearInterval(window.__orielFlashTimer);
    window.__orielFlashTimer = null;

    window.__orielFlash;
JS;

it('does not re-mark a corrected field while the submit that clears it is in flight', function () {
    $page = withoutMotion(visit('/oriel-projects/create?slow=1200')->inLightMode());

    // A heading block, so the builder has an item with rules of its own.
    $page->click('[data-slot="oriel-builder-add"]')
        ->click('[data-slot="oriel-builder-picker"] >> [data-block-type="heading"]');

    // Fail the submit: the name, the seeded checklist row and the new block all
    // break their rules, so one round trip puts a key in the bag for all three
    // kinds of field at once.
    $page->click('form >> text="Create"')
        ->assertSee('The name field is required.');

    // This file rendered two real pages and scanned neither, which is how it
    // came to be one of the two zero-scan files the tenth election's bundle 1
    // found while counting the gate's reach. The scan target is chosen rather
    // than incidental: this is the 422 error state with a plain field, a
    // repeater item's field and a builder block's field all marked at once, and
    // no other test in this suite reaches that state. It is settled (the
    // response has landed) and motion is already off, so there is no transient
    // to race.
    $page->assertNoAccessibilityIssues();

    // Correct everything except the block's Level, which is the positive
    // control: an assertion that a corrected field is unmarked passes just as
    // happily when the marking is broken everywhere, so one field has to stay
    // marked through the identical window.
    $page->fill('[placeholder="Project name"]', 'Retire on edit')
        ->fill('[data-slot="oriel-repeater-item"] [data-slot="input"]', 'Draft the brief')
        ->click('[data-slot="oriel-repeater-item"] [role="combobox"]')
        ->click('[role="option"] >> text="Todo"')
        ->fill('[data-slot="oriel-builder-item"] [data-slot="input"]', 'A heading');

    // Before the submit, only the uncorrected control is marked. This is the
    // clear-on-edit contract itself, and under the mechanism this replaced it
    // held here and then broke one moment later.
    expect($page->script('Array.from(document.querySelectorAll(\'form [aria-invalid]\')).length'))->toBe(1);

    $page->script(SAMPLE_INVALID_JS);
    $page->click('form >> text="Create"')
        ->assertVisible('form button[type="submit"][disabled]');

    // The response is a 422 (Level is still missing), so the window ends with
    // the submit re-enabled rather than with a navigation.
    $page->assertMissing('form button[type="submit"][disabled]');

    $samples = $page->script(STOP_SAMPLING_JS);
    $inFlight = collect($samples)->filter(fn (array $sample): bool => $sample['processing'] === true);

    // Without this the rest is vacuous: a window that never opened, or closed
    // before the first sample, would leave nothing to be wrong about.
    expect($inFlight->count())->toBeGreaterThanOrEqual(10);

    // THE DEFECT. Every sample taken while the request was in flight shows the
    // uncorrected Level and nothing else: no corrected field is re-marked, and
    // the positive control proves the sampler can see a marking when there is
    // one to see.
    expect($inFlight->pluck('marked')->unique()->values()->all())->toBe([['Level']]);

    $page->assertNoJavaScriptErrors();
});

it('keeps a corrected field clear through the window of a submit that SUCCEEDS', function () {
    $page = withoutMotion(visit('/oriel-projects/create?slow=1200')->inLightMode());

    $page->click('form >> text="Create"')
        ->assertSee('The name field is required.');

    // The same error state reached without a builder block, which is the other
    // surface this file renders.
    $page->assertNoAccessibilityIssues();

    $page->fill('[placeholder="Project name"]', 'Retire on edit, valid')
        ->fill('[data-slot="oriel-repeater-item"] [data-slot="input"]', 'Draft the brief')
        ->click('[data-slot="oriel-repeater-item"] [role="combobox"]')
        ->click('[role="option"] >> text="Todo"');

    expect($page->script('Array.from(document.querySelectorAll(\'form [aria-invalid]\')).length'))->toBe(0);

    $page->script(SAMPLE_INVALID_JS);
    $page->click('form >> text="Create"')
        ->assertVisible('form button[type="submit"][disabled]')
        // This one lands on the new record's edit page, so the window ends with
        // a navigation and the success toast rather than a re-enabled submit.
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertPathEndsWith('/edit');

    $samples = $page->script(STOP_SAMPLING_JS);
    $inFlight = collect($samples)->filter(fn (array $sample): bool => $sample['processing'] === true);

    expect($inFlight->count())->toBeGreaterThanOrEqual(10);
    expect($inFlight->pluck('marked')->unique()->values()->all())->toBe([[]]);

    $page->assertNoJavaScriptErrors();
});
