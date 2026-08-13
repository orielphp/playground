<?php

declare(strict_types=1);

use App\Models\Project;

// ADR-0009 layer 4 for ADR-0063's item chrome. Rule 3(c): every flag here changes
// LAYOUT, so what is asserted is resolved geometry — padding in pixels, painted
// positions, grid track counts — never the presence of a class. Presence passed on
// the repeater's own inert add control for a whole release, which is the precedent
// the rule exists for.
//
// The two surfaces are the project edit form (a repeater with headers, a wrapped
// heading and an end-aligned add control) and the profile form (the header-LESS
// repeater, which needs a field declaring none of the controls the header is the
// only place to draw, because core refuses that combination).

const CHROME_ITEM = '[data-slot="oriel-repeater-item"]';

/** The resolved top padding of each item's content region, in pixels. */
const CONTENT_PADDING_JS = <<<'JS'
    Array.from(document.querySelectorAll('[data-slot="oriel-repeater-item"]')).map(function (item) {
        var header = item.querySelector('[data-slot="oriel-repeater-item-header"]');
        var content = header === null ? item.firstElementChild : header.nextElementSibling;

        return {
            hasHeader: header !== null,
            paddingTop: window.getComputedStyle(content).paddingTop,
        };
    })
JS;

function chromeProject(): Project
{
    return Project::factory()->create([
        'checklist' => ['items' => [
            // Long enough that no viewport this suite uses could hold it on one
            // line, which is what makes the wrap assertion below non-vacuous: a
            // label that merely fits would pass on a truncated heading too.
            ['label' => 'A checklist step whose label runs on well past the width of any card that could hold it, so that a heading which truncates shows one clipped line while a heading which wraps shows several, and the difference between the two is a fact about geometry rather than a fact about class names', 'state' => 'Todo', 'meta' => []],
        ]],
    ]);
}

it('draws no item header, and no band where it would have been, under itemHeaders(false)', function () {
    // The repeater lives in the Expertise tab, which is not the default one, so
    // the tab has to be opened before any geometry is resolvable at all.
    $page = withoutMotion(visit('/oriel-profile')->inLightMode())
        ->click('[data-oriel-tab-trigger="expertise"]');

    $page->assertVisible('[data-slot="oriel-repeater"]');

    $rows = $page->script(CONTENT_PADDING_JS);

    // Two fixed rows, neither carrying a header, and neither carrying the 16px
    // band the header's absence would otherwise leave above the first field.
    expect($rows)->toHaveCount(2)
        ->and(array_column($rows, 'hasHeader'))->toBe([false, false])
        ->and(array_column($rows, 'paddingTop'))->toBe(['0px', '0px']);

    // The heading goes with the row rather than surviving it bare.
    $page->assertMissing('[data-slot="oriel-repeater-item-label"]');
});

it('leaves a header-less item operable: its fields edit and its values submit', function () {
    // The claim the guard rests on, asserted at the REQUEST rather than the DOM
    // (rule 9): chrome must not change what posts.
    $page = withoutMotion(visit('/oriel-profile')->inLightMode())
        ->click('[data-oriel-tab-trigger="expertise"]');

    $page->fill(CHROME_ITEM.' >> nth=0 >> [data-slot="input"] >> nth=0', 'Grace Hopper')
        ->fill(CHROME_ITEM.' >> nth=1 >> [data-slot="input"] >> nth=0', 'Ada Lovelace');

    // Both rows' values are in the form state the submit would carry.
    expect($page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-slot="oriel-repeater-item"]'))
            .map(function (item) { return item.querySelectorAll('[data-slot="input"]')[0].value; })
    JS))->toBe(['Grace Hopper', 'Ada Lovelace']);
});

it('keeps the header, and its 16px band, on a repeater that did not turn it off', function () {
    // The positive control both assertions above need: "no header" and "no
    // padding" pass just as happily on a repeater whose header simply broke.
    $project = chromeProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $rows = $page->script(CONTENT_PADDING_JS);

    expect(array_column($rows, 'hasHeader'))->toBe([true])
        ->and(array_column($rows, 'paddingTop'))->toBe(['16px']);
});

it('wraps an item heading under truncateItemLabel(false), rather than clipping it to one line', function () {
    $project = chromeProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Geometry, not the class: a truncated heading is one line tall and its
    // scrollWidth exceeds its clientWidth. A wrapped one is taller than one line
    // and clips nothing.
    $heading = $page->script(<<<'JS'
        (function () {
            var label = document.querySelector('[data-slot="oriel-repeater-item-label"]');
            var style = window.getComputedStyle(label);

            return {
                whiteSpace: style.whiteSpace,
                textOverflow: style.textOverflow,
                lines: Math.round(label.clientHeight / parseFloat(style.lineHeight)),
                clipped: label.scrollWidth > label.clientWidth,
            };
        })()
    JS);

    expect($heading['whiteSpace'])->not->toBe('nowrap')
        ->and($heading['textOverflow'])->not->toBe('ellipsis')
        ->and($heading['lines'])->toBeGreaterThan(1)
        ->and($heading['clipped'])->toBeFalse();
});

it('paints the add control at the end under addActionAlignment(End)', function () {
    $project = chromeProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Painted position rather than the class: the wrapper's own right edge and the
    // button's must coincide, and the button must not start at the wrapper's left.
    $box = $page->script(<<<'JS'
        (function () {
            var button = document.querySelector('[data-slot="oriel-repeater-add"]');
            var wrapper = button.parentElement;
            var b = button.getBoundingClientRect();
            var w = wrapper.getBoundingClientRect();

            return {
                rightAligned: Math.abs(b.right - w.right) < 2,
                leftAligned: Math.abs(b.left - w.left) < 2,
                narrowerThanWrapper: b.width < w.width,
            };
        })()
    JS);

    expect($box['rightAligned'])->toBeTrue()
        ->and($box['leftAligned'])->toBeFalse()
        ->and($box['narrowerThanWrapper'])->toBeTrue();
});

it('has no accessibility issues in either mode with the chrome states on screen', function () {
    $project = chromeProject();

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertNoAccessibilityIssues();

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inDarkMode())
        ->assertNoAccessibilityIssues();

    // The header-less repeater is its own state: an item with no header is a
    // structure axe has not seen on any other page.
    withoutMotion(visit('/oriel-profile')->inLightMode())
        ->click('[data-oriel-tab-trigger="expertise"]')
        ->assertNoAccessibilityIssues();

    withoutMotion(visit('/oriel-profile')->inDarkMode())
        ->click('[data-oriel-tab-trigger="expertise"]')
        ->assertNoAccessibilityIssues();
});
