<?php

declare(strict_types=1);

use App\Models\Project;

/**
 * ADR-0085 in the browser: the author attribute bag on all five of the landing
 * points that shipped, painted rather than serialized.
 *
 * What only a browser can see here is the ELEMENT the bag reaches. The core
 * suite proves the key leaves PHP and the renderer's unit suite proves it lands
 * on the component's root, but neither can say that the modal's card and the
 * modal's backdrop are two different boxes on the page — that is a portalled
 * DOM that only exists once a dialog is open. Every reach assertion below
 * therefore carries its opposite on the sibling element, because "the window
 * bag is present" passes just as happily on a bag that landed on everything.
 *
 * The keys are all `data-`, which is the ordinary use. The channel is RAW and
 * would carry an `onclick` identically; that property is asserted in core's
 * `ExtraAttributesTest`, where it belongs, rather than by painting an event
 * handler onto a demo page.
 */
it('puts an author bag on a field wrapper and not on its control', function () {
    $page = visit('/oriel-form')->inLightMode();

    $probe = $page->script(<<<'JS'
        (() => {
            const wrapper = document.querySelector('[data-testid="contact-name-wrapper"]');

            return {
                wrapperFound: wrapper !== null,
                wrapperIsTheFrame: wrapper?.getAttribute('data-slot') ?? null,
                demoKey: wrapper?.getAttribute('data-demo-field') ?? null,
                // The control inside it is the sibling control: extraInputAttributes()
                // is a separate v5 setter that ADR-0085 files rather than builds,
                // so a bag reaching the input would be a silent widening.
                controlCarriesIt: wrapper?.querySelector('input')?.hasAttribute('data-demo-field') ?? null,
            };
        })()
    JS);

    expect($probe['wrapperFound'])->toBeTrue()
        ->and($probe['wrapperIsTheFrame'])->toBe('field')
        ->and($probe['demoKey'])->toBe('name')
        ->and($probe['controlCarriesIt'])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts an author bag on an entry wrapper and not on its value', function () {
    $project = Project::factory()->create(['name' => 'Bagged project', 'status' => 'active']);

    $page = visit("/oriel-projects/{$project->getKey()}")->inLightMode();

    $probe = $page->script(<<<'JS'
        (() => {
            const wrapper = document.querySelector('[data-testid="project-due-entry"]');

            return {
                wrapperFound: wrapper !== null,
                wrapperIsTheFrame: wrapper?.getAttribute('data-slot') ?? null,
                demoKey: wrapper?.getAttribute('data-demo-entry') ?? null,
                valueCarriesIt: wrapper?.querySelector('[data-slot="entry-value"]')?.hasAttribute('data-demo-entry') ?? null,
            };
        })()
    JS);

    expect($probe['wrapperFound'])->toBeTrue()
        ->and($probe['wrapperIsTheFrame'])->toBe('entry')
        ->and($probe['demoKey'])->toBe('due_date')
        ->and($probe['valueCarriesIt'])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts three separate bags on the trigger, the modal card and the backdrop', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $trigger = $page->script(<<<'JS'
        (() => {
            const el = document.querySelector('[data-testid="bagged-trigger"]');

            return { tag: el?.tagName ?? null, bag: el?.getAttribute('data-demo-bag') ?? null };
        })()
    JS);

    expect($trigger['tag'])->toBe('BUTTON')
        ->and($trigger['bag'])->toBe('trigger');

    $page->click('Open a modal wearing author attributes')
        ->assertVisible('[data-testid="bagged-window"]');

    // The three-way separation, which is the whole point of keeping three bags.
    // Each element is asserted to carry ITS key and NOT its siblings', so a bag
    // that merged onto one element fails here rather than passing quietly.
    $open = $page->script(<<<'JS'
        (() => {
            const win = document.querySelector('[data-testid="bagged-window"]');
            const overlay = document.querySelector('[data-testid="bagged-overlay"]');

            return {
                windowBag: win?.getAttribute('data-demo-bag') ?? null,
                windowIsTheCard: win?.getAttribute('data-slot') ?? null,
                overlayBag: overlay?.getAttribute('data-demo-bag') ?? null,
                overlayIsTheBackdrop: overlay?.getAttribute('data-slot') ?? null,
                windowAndOverlayAreDifferentElements: win !== null && overlay !== null && win !== overlay,
                overlayDidNotTakeTheWindowKey: overlay?.getAttribute('data-testid') !== 'bagged-window',
            };
        })()
    JS);

    expect($open['windowBag'])->toBe('window')
        ->and($open['windowIsTheCard'])->toBe('dialog-content')
        ->and($open['overlayBag'])->toBe('overlay')
        ->and($open['overlayIsTheBackdrop'])->toBe('dialog-overlay')
        ->and($open['windowAndOverlayAreDifferentElements'])->toBeTrue()
        ->and($open['overlayDidNotTakeTheWindowKey'])->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('passes axe with the bagged modal open, in both modes', function (string $mode) {
    $page = withoutMotion($mode === 'dark'
        ? visit('/oriel-actions')->inDarkMode()
        : visit('/oriel-actions')->inLightMode());

    $page->click('Open a modal wearing author attributes')
        ->assertVisible('[data-testid="bagged-window"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);
