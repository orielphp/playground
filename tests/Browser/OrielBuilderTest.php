<?php

declare(strict_types=1);

use App\Models\Project;

// ADR-0009 layer 4 for ADR-0043 B1. The Repeater shipped with no browser layer
// and three defects reached the maintainer through the gap; this field gets its
// browser layer on day one, and it opens with the two pins that cost the most
// last time: an error landing on the right item after a reorder, and every
// surviving item staying visually clean when the one that failed is removed.
//
// The surface is the project edit form's "Page content" section, a Builder over
// the `content` JSON column with three block types (heading, paragraph, quote).

const BUILDER = '[data-slot="oriel-builder"]';

const BLOCK = '[data-slot="oriel-builder-item"]';

const BLOCK_GRIP = '[data-oriel-builder-grip]';

const PICKER = '[data-slot="oriel-builder-picker"]';

const ADD_BLOCK = '[data-slot="oriel-builder-add"]';
/** ADR-0096: one per GAP, so on a two-block builder there is exactly one. */
const ADD_BETWEEN = '[data-slot="oriel-builder-add-between"]';

/** Field-level errors: everything the Builder draws that is not inside a block. */
const BUILDER_FIELD_ERROR_JS = <<<'JS'
    Array.from(document.querySelectorAll('[data-slot="oriel-builder"] [data-slot="field-error"]'))
        .filter(function (error) { return error.closest('[data-slot="oriel-builder-item"]') === null; })
        .map(function (error) { return error.textContent.trim(); })
JS;

/** Every block's type, heading and own error messages, in painted order. */
const BLOCKS_JS = <<<'JS'
    Array.from(document.querySelectorAll('[data-slot="oriel-builder-item"]')).map(function (block) {
        return {
            type: block.getAttribute('data-block-type'),
            heading: (block.querySelector('[data-slot="oriel-builder-item-label"]') || {}).textContent.trim(),
            errors: Array.from(block.querySelectorAll('[data-slot="field-error"]'))
                .map(function (error) { return error.textContent.trim(); }),
        };
    })
JS;

/**
 * What every part of every block is PAINTED, against the page's own neutral
 * reference, plus the invalid markers the DOM carries.
 *
 * The reference is a field label OUTSIDE the Builder, so the assertion needs no
 * hard-coded token and holds in both modes without knowing either palette. This
 * is the shape ADR-0043 amendment 2 arrived at: every one of `aria-invalid`,
 * `data-invalid` and the class list was CORRECT while the rows were painted red,
 * so only the computed colour catches that defect class (rule 11).
 */
const BLOCK_PAINT_JS = <<<'JS'
    (function () {
        var neutral = null;
        var labels = document.querySelectorAll('[data-slot="field-label"]');

        for (var i = 0; i < labels.length; i++) {
            if (labels[i].closest('[data-slot="oriel-builder"]') === null) {
                neutral = getComputedStyle(labels[i]).color;
                break;
            }
        }

        var builder = document.querySelector('[data-slot="oriel-builder"]');
        var colour = function (element) { return element === null ? null : getComputedStyle(element).color; };

        return {
            neutral: neutral,
            fieldLabel: colour(builder.querySelector('[data-slot="field-label"]')),
            blocks: Array.from(document.querySelectorAll('[data-slot="oriel-builder-item"]')).map(function (block) {
                return {
                    type: block.getAttribute('data-block-type'),
                    heading: colour(block.querySelector('[data-slot="oriel-builder-item-label"]')),
                    labels: Array.from(block.querySelectorAll('[data-slot="field-label"]')).map(colour),
                    invalid: Array.from(block.querySelectorAll('[data-slot="field"]')).map(function (f) {
                        return f.getAttribute('data-invalid');
                    }),
                    aria: Array.from(block.querySelectorAll('input,textarea,[role="combobox"]')).map(function (c) {
                        return c.getAttribute('aria-invalid');
                    }),
                };
            }),
        };
    })()
JS;

/** Records every form POST body, so the submitted shape is asserted rather than inferred (rule 9). */
const RECORD_BUILDER_PAYLOADS_JS = <<<'JS'
    window.__orielBodies = [];

    if (!window.__orielSendProbe) {
        window.__orielSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielBodies.push(body);
            }
            return window.__orielSendProbe.call(this, body);
        };
    }
JS;

/** A project whose content already holds one valid block of each of two types. */
function seedContentProject(): Project
{
    return Project::factory()->create([
        'name' => 'Content demo',
        'content' => [
            ['type' => 'heading', 'data' => ['text' => 'Alpha heading', 'level' => '2']],
            ['type' => 'paragraph', 'data' => ['body' => 'Bravo paragraph']],
        ],
    ]);
}

/** The submitted `content` value out of the recorded payloads. */
function submittedContent(mixed $page): mixed
{
    return collect($page->script('window.__orielBodies'))
        ->map(fn (string $body): mixed => json_decode($body, true))
        ->first(fn (mixed $decoded): bool => is_array($decoded) && array_key_exists('content', $decoded))['content'] ?? null;
}

// ---- The picker, pointer and keyboard ----

it('adds two different block types through the picker, and submits them in painted order', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->assertVisible(BUILDER)
        ->assertScript('document.querySelectorAll(\''.BLOCK.'\').length', 2);

    // The heading is the block's own label plus its position, v5's shape.
    expect(array_column($page->script(BLOCKS_JS), 'heading'))->toBe(['Heading 1', 'Paragraph 2']);

    $page->script(RECORD_BUILDER_PAYLOADS_JS);

    // Two more blocks, of two DIFFERENT types, both through the picker.
    $page->click(ADD_BLOCK)
        ->click(PICKER.' >> [data-block-type="quote"]')
        ->click(ADD_BLOCK)
        ->click(PICKER.' >> [data-block-type="heading"]');

    expect(array_column($page->script(BLOCKS_JS), 'type'))
        ->toBe(['heading', 'paragraph', 'quote', 'heading']);

    // Fill the two new blocks so the submit is valid.
    $page->fill(BLOCK.' >> nth=2 >> textarea', 'A quotable line')
        ->fill(BLOCK.' >> nth=3 >> [data-slot="input"]', 'Delta heading');

    $page->click(BLOCK.' >> nth=3 >> [role="combobox"]')
        ->click('[role="option"] >> text="H3"');

    $page->click('form >> text="Save changes"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    // Rule 9: the payload, not the DOM. The discriminator and the nesting under
    // `data` are the client's own work, and the server renders either shape
    // identically.
    $submitted = submittedContent($page);

    expect(array_column($submitted, 'type'))->toBe(['heading', 'paragraph', 'quote', 'heading'])
        ->and($submitted[0]['data']['text'])->toBe('Alpha heading')
        ->and($submitted[2]['data']['quote'])->toBe('A quotable line')
        ->and($submitted[3]['data']['text'])->toBe('Delta heading');

    // A LIST, never a map keyed by anything the client invented (ADR-0043
    // rejected N2 d for exactly this reason, and order is semantic here).
    expect(array_keys($submitted))->toBe([0, 1, 2, 3]);

    expect(array_column($project->fresh()->content, 'type'))
        ->toBe(['heading', 'paragraph', 'quote', 'heading']);
});

// ---- ADR-0096: the between-item pickers ----

it('inserts a chosen block into the gap it was chosen from', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Two blocks, so exactly ONE gap: the slot after the last block is the bottom
    // add control, and drawing both would offer one position twice.
    $page->assertScript('document.querySelectorAll(\''.BLOCK.'\').length', 2)
        ->assertScript('document.querySelectorAll(\''.ADD_BETWEEN.'\').length', 1);

    $page->script(RECORD_BUILDER_PAYLOADS_JS);

    $page->click(ADD_BETWEEN)
        ->click(PICKER.' >> [data-block-type="quote"]');

    // ORDER is the assertion rather than the count. A splice that appended would
    // give three blocks too, and only the position tells a working insert from a
    // broken one.
    expect(array_column($page->script(BLOCKS_JS), 'type'))
        ->toBe(['heading', 'quote', 'paragraph']);

    // A second gap appears with the third block, because gaps are one fewer than
    // blocks.
    $page->assertScript('document.querySelectorAll(\''.ADD_BETWEEN.'\').length', 2);

    $page->fill(BLOCK.' >> nth=1 >> textarea', 'A quotable line');

    $page->click('form >> text="Save changes"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    // Rule 9: the payload is the behaviour, and the inserted block must carry its
    // own data at its own index rather than the one it displaced.
    $submitted = submittedContent($page);

    expect(array_column($submitted, 'type'))->toBe(['heading', 'quote', 'paragraph'])
        ->and($submitted[0]['data']['text'])->toBe('Alpha heading')
        ->and($submitted[1]['data']['quote'])->toBe('A quotable line')
        ->and($submitted[2]['data']['body'])->toBe('Bravo paragraph');

    expect(array_column($project->fresh()->content, 'type'))->toBe(['heading', 'quote', 'paragraph']);
});

it('paints the trigger in the gap, not inside the block above it', function () {
    // RULE 3(c). Presence, count and the accessible name all passed on a build
    // that rendered this control as the last thing INSIDE the block above, where
    // it read as "add something to this block" rather than "insert a block here".
    // Only painted position tells those two apart, so that is what is asserted.
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())->resize(1440, 900);

    $geometry = $page->script(<<<'JS'
    (function () {
        var blocks = document.querySelectorAll('[data-slot="oriel-builder-item"]');
        var trigger = document.querySelector('[data-slot="oriel-builder-add-between"]');
        var first = blocks[0].getBoundingClientRect();
        var second = blocks[1].getBoundingClientRect();
        var box = trigger.getBoundingClientRect();
        var centre = box.top + box.height / 2;

        return {
            // The trigger's centre sits BELOW the first card's bottom edge and
            // ABOVE the second card's top edge: in the gap, in other words.
            belowFirst: centre > first.bottom,
            aboveSecond: centre < second.top,
            // And it is horizontally centred on the list rather than tucked into
            // a corner of either card.
            centred: Math.abs((box.left + box.width / 2) - (first.left + first.width / 2)) <= 1,
            // The gap it has to live in, so a later change to the list's own
            // spacing shows up here as a number rather than as a silent overlap.
            gap: Math.round(second.top - first.bottom),
        };
    })()
    JS);

    expect($geometry['belowFirst'])->toBeTrue()
        ->and($geometry['aboveSecond'])->toBeTrue()
        ->and($geometry['centred'])->toBeTrue()
        ->and($geometry['gap'])->toBeGreaterThan(0);
});
it('names every between trigger for the block it sits under', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->click(ADD_BETWEEN)->click(PICKER.' >> [data-block-type="paragraph"]');

    // Where Oriel goes past v5, which names every between-slot with one shared
    // word and leaves DOM order to disambiguate. Two triggers reading the same
    // thing is a list a screen reader cannot navigate.
    $names = $page->script('Array.from(document.querySelectorAll(\''.ADD_BETWEEN.'\')).map(function (t) { return t.getAttribute("aria-label"); })');

    expect($names)->toBe(['Add a block after block 1', 'Add a block after block 2'])
        ->and(array_unique($names))->toHaveCount(2);
});

it('scans clean with a between picker open, in both modes', function () {
    $project = seedContentProject();

    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'light'
            ? visit("/oriel-projects/{$project->id}/edit")->inLightMode()
            : visit("/oriel-projects/{$project->id}/edit")->inDarkMode());

        // Settled, not mid-transition: withoutMotion removes the transient whose
        // partial opacity is what a mid-open scan reports as a contrast failure.
        $page->click(ADD_BETWEEN)
            ->assertVisible(PICKER)
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
it('adds a block of a chosen type by keyboard alone', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // The menu content is PORTALLED, which is the ADR-0015 gotcha: a keyboard
    // path over a portalled menu is its own surface and cannot be inferred from
    // the pointer one working.
    $page->keys(ADD_BLOCK, ['Enter'])
        ->assertVisible(PICKER)
        ->keys(PICKER, ['ArrowDown'])
        ->keys(PICKER, ['Enter']);

    // ArrowDown from the first entry lands on the second, so this is a
    // paragraph: the reader chose a TYPE with the keyboard, not just "a block".
    expect(array_column($page->script(BLOCKS_JS), 'type'))
        ->toBe(['heading', 'paragraph', 'paragraph']);

    $page->assertNoJavaScriptErrors();
});

it('greys out a type that has reached its own per-block cap, while the others stay available', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // The quote block is maxItems(1). Before one exists, it is available: the
    // positive control, without which "it is disabled" would pass on a picker
    // that had failed to render its entries at all.
    $page->click(ADD_BLOCK);

    expect($page->script('document.querySelector(\''.PICKER.' [data-block-type="quote"]\').getAttribute("data-disabled")'))
        ->toBeNull();

    $page->click(PICKER.' >> [data-block-type="quote"]')
        ->click(ADD_BLOCK);

    expect($page->script('document.querySelector(\''.PICKER.' [data-block-type="quote"]\').getAttribute("data-disabled")'))
        ->not->toBeNull();
    expect($page->script('document.querySelector(\''.PICKER.' [data-block-type="heading"]\').getAttribute("data-disabled")'))
        ->toBeNull();
});

// ---- Index-stable routing at the deeper key, across mixed types ----

it('keeps a returned error on its own block, of its own type, after a reorder', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Break the SECOND block only, which is the paragraph, then submit.
    $page->fill(BLOCK.' >> nth=1 >> textarea', '')
        ->click('form >> text="Save changes"')
        ->assertScript('document.querySelectorAll(\''.BLOCK.' [data-slot="field-error"]\').length', 1);

    expect(array_column($page->script(BLOCKS_JS), 'errors'))
        ->toBe([[], ['The body field is required.']]);

    // Now move the failed block to the top. Its message has to travel with it,
    // which is the one behaviour the submit-time snapshot exists for, and here it
    // has to survive four path segments rather than three.
    $page->click(BLOCK.' >> nth=1 >> '.BLOCK_GRIP)
        ->keys(BLOCK.' >> nth=1 >> '.BLOCK_GRIP, ['ArrowUp']);

    $blocks = $page->script(BLOCKS_JS);

    expect(array_column($blocks, 'type'))->toBe(['paragraph', 'heading'])
        ->and($blocks[0]['errors'])->toBe(['The body field is required.'])
        ->and($blocks[1]['errors'])->toBe([]);

    $page->assertNoJavaScriptErrors();
});

it('marks only the block that failed, and paints every other one the page neutral', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->fill(BLOCK.' >> nth=1 >> textarea', '')
        ->click('form >> text="Save changes"')
        ->assertScript('document.querySelectorAll(\''.BLOCK.' [data-slot="field-error"]\').length', 1);

    $paint = $page->script(BLOCK_PAINT_JS);

    // The failing block reddens, which is the positive control for the
    // assertion below.
    expect($paint['blocks'][1]['labels'])->not->toBe([$paint['neutral']]);
    expect($paint['blocks'][1]['aria'])->toContain('true');

    // The clean block is painted exactly what the rest of the form is, and
    // carries no invalid marker anywhere.
    expect($paint['blocks'][0]['heading'])->toBe($paint['neutral']);

    foreach ($paint['blocks'][0]['labels'] as $colour) {
        expect($colour)->toBe($paint['neutral']);
    }

    expect($paint['blocks'][0]['aria'])->not->toContain('true')
        ->and($paint['blocks'][0]['invalid'])->not->toContain('true');
});

// ---- The defect class amendment 2 killed, pinned here on day one ----

it('paints every surviving block clean after the block that failed is removed, in light mode', function () {
    assertSurvivorsClean('light');
})->group('builder-survivors');

it('paints every surviving block clean after the block that failed is removed, in dark mode', function () {
    assertSurvivorsClean('dark');
})->group('builder-survivors');

function assertSurvivorsClean(string $mode): void
{
    $project = seedContentProject();

    $visit = visit("/oriel-projects/{$project->id}/edit");
    $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

    // Fail on the paragraph, then remove the paragraph. The field then legitimately
    // carries a notice of its own, and the surviving heading must not inherit its
    // treatment: a Builder is, like the Repeater, a Field that ENCLOSES other
    // independent Fields, so `color` would otherwise cascade into blocks that
    // never failed (ADR-0043 amendment 2).
    $page->fill(BLOCK.' >> nth=1 >> textarea', '')
        ->click('form >> text="Save changes"')
        ->assertScript('document.querySelectorAll(\''.BLOCK.' [data-slot="field-error"]\').length', 1)
        ->click(BLOCK.' >> nth=1 >> [aria-label="Remove block 2"]');

    // The field speaks for the block that is gone, which is what makes the
    // container invalid and is the whole cause of the defect class.
    expect($page->script(BUILDER_FIELD_ERROR_JS))->not->toBeEmpty();

    $paint = $page->script(BLOCK_PAINT_JS);

    expect($paint['blocks'])->toHaveCount(1);
    expect($paint['blocks'][0]['heading'])->toBe($paint['neutral']);

    foreach ($paint['blocks'][0]['labels'] as $colour) {
        expect($colour)->toBe($paint['neutral']);
    }

    // And the DOM markers agree, which they always did: this is the half that
    // was never wrong, asserted beside the half that was.
    expect($paint['blocks'][0]['aria'])->not->toContain('true')
        ->and($paint['blocks'][0]['invalid'])->not->toContain('true');
}

it('keeps a genuine failure marked when the reader removes a CLEAN block', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Add a third block that will not fail, break the paragraph, submit, then
    // remove the block that never failed. The paragraph's message must stay.
    $page->click(ADD_BLOCK)
        ->click(PICKER.' >> [data-block-type="quote"]')
        ->fill(BLOCK.' >> nth=2 >> textarea', 'Still fine')
        ->fill(BLOCK.' >> nth=1 >> textarea', '')
        ->click('form >> text="Save changes"')
        ->assertScript('document.querySelectorAll(\''.BLOCK.' [data-slot="field-error"]\').length', 1);

    $page->click(BLOCK.' >> nth=2 >> [aria-label="Remove block 3"]');

    $blocks = $page->script(BLOCKS_JS);

    expect($blocks)->toHaveCount(2)
        ->and($blocks[1]['errors'])->toBe(['The body field is required.']);

    // Removing a block that never failed orphans nothing, so the field says
    // nothing: the suppression control for the notice above.
    expect($page->script(BUILDER_FIELD_ERROR_JS))->toBe([]);
});

// ---- Tolerance for a stored type the schema no longer declares (BD5) ----

it('names a stored block whose type it no longer declares, and keeps the ones it does', function () {
    $project = Project::factory()->create([
        'name' => 'Outlived its schema',
        'content' => [
            ['type' => 'heading', 'data' => ['text' => 'Kept heading', 'level' => '2']],
            ['type' => 'marquee', 'data' => ['speed' => 'fast']],
        ],
    ]);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // The declared block still renders as itself: the positive control, since
    // "the unknown one is a placeholder" would pass on a page that had failed to
    // render the field at all.
    expect($page->script('document.querySelectorAll(\''.BLOCK.'\').length'))->toBe(2);
    expect($page->script('document.querySelectorAll(\''.BLOCK.'\')[0].querySelector(\'[data-slot="input"]\') !== null'))->toBeTrue();

    // The unknown one is NAMED rather than dropped, read-only, and says which
    // type it was. v5 renders it nowhere while still saving it.
    $page->assertVisible(BLOCK.' >> nth=1 >> [data-slot="oriel-builder-unknown"]');

    expect($page->script('document.querySelectorAll(\''.BLOCK.'\')[1].getAttribute("data-unknown-block")'))
        ->toBe('true');
    expect($page->script('document.querySelectorAll(\''.BLOCK.'\')[1].querySelector(\'[data-slot="oriel-builder-unknown"]\').textContent'))
        ->toContain('marquee');

    $page->assertNoJavaScriptErrors();
});

// ---- Collapse, and the geometry it changes (rule 3(c)) ----

it('drops the header divider and its padding when a block is collapsed', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $geometry = <<<'JS'
        (function () {
            var header = document.querySelector('[data-slot="oriel-builder-item-header"]');
            var style = getComputedStyle(header);

            return { borderBottom: style.borderBottomWidth, paddingBottom: style.paddingBottom };
        })()
    JS;

    $before = $page->script($geometry);

    expect($before['borderBottom'])->not->toBe('0px');

    $page->click(BLOCK.' >> nth=0 >> [aria-label="Collapse block 1"]');

    $after = $page->script($geometry);

    // Presence passes on a collapsed block sitting flush against its own bottom
    // edge with a rule dividing nothing, which is the ADR-0032 precedent rule
    // 3(c) exists for.
    expect($after['borderBottom'])->toBe('0px')
        ->and($after['paddingBottom'])->toBe('0px');

    // The fields are hidden with v-show rather than removed, matching the
    // repeater, so the property to assert is that the container is not DISPLAYED.
    // Counting inputs would pass on a collapse that changed nothing but the
    // divider.
    expect($page->script('getComputedStyle(document.querySelectorAll(\''.BLOCK.'\')[0].querySelector(\'[data-slot="oriel-builder-item-header"]\').nextElementSibling).display'))
        ->toBe('none');
});

// ---- Accessibility, settled, in both modes and across the states ----

it('scans an empty, a populated and an erroring builder in both modes', function () {
    $empty = Project::factory()->create(['name' => 'No blocks yet', 'content' => []]);

    foreach (['light', 'dark'] as $mode) {
        $visit = visit("/oriel-projects/{$empty->id}/edit");
        $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

        $page->assertVisible('[data-slot="oriel-builder-empty"]')
            ->assertNoAccessibilityIssues();
    }

    $project = seedContentProject();

    foreach (['light', 'dark'] as $mode) {
        $visit = visit("/oriel-projects/{$project->id}/edit");
        $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

        $page->assertVisible(BLOCK.' >> nth=0')->assertNoAccessibilityIssues();

        $page->fill(BLOCK.' >> nth=1 >> textarea', '')
            ->click('form >> text="Save changes"')
            ->assertScript('document.querySelectorAll(\''.BLOCK.' [data-slot="field-error"]\').length', 1)
            ->assertNoAccessibilityIssues();
    }
});

it('scans the block picker open, in both modes', function () {
    $project = seedContentProject();

    // Opened under withoutMotion so the scan sees a SETTLED menu: a mid-open
    // fade blends the content toward the background and fails contrast on a
    // widget that is fine once it lands.
    foreach (['light', 'dark'] as $mode) {
        $visit = visit("/oriel-projects/{$project->id}/edit");
        $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

        $page->click(ADD_BLOCK)
            ->assertVisible(PICKER)
            ->assertNoAccessibilityIssues();
    }
});

it('keeps the builder inside its column at a narrow width', function () {
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->resize(390, 844);

    $overflow = $page->script(<<<'JS'
        (function () {
            var field = document.querySelector('[data-slot="oriel-builder"]');
            var block = document.querySelector('[data-slot="oriel-builder-item"]');

            return {
                page: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                block: Math.round(block.getBoundingClientRect().right - field.getBoundingClientRect().right),
            };
        })()
    JS);

    expect($overflow['page'])->toBeLessThanOrEqual(0);
    expect($overflow['block'])->toBeLessThanOrEqual(0);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// ---- The picker levers (ADR-0063 V2) ----

/**
 * The painted geometry of the open picker. Rule 3(c) in its strictest reading,
 * because this exact surface is where a geometry assertion has already been the
 * WRONG geometry once: the first build of these levers passed a resolved
 * track-count and max-width assertion while the painted menu was ~128px wide,
 * its label wrapped to three lines inside the first track, and its entries
 * overlapped. So what is asserted now is the width a TRACK actually paints,
 * the width the PANEL actually paints, and the label sitting full-width above
 * the grid rather than inside it.
 */
const PICKER_GEOMETRY_JS = <<<'JS'
    (function () {
        var panel = document.querySelector('[data-slot="oriel-builder-picker"]');
        var entries = panel.querySelector('[data-slot="oriel-builder-picker-entries"]');
        var label = panel.querySelector('[data-slot="dropdown-menu-label"]');
        var items = Array.from(entries.querySelectorAll('[role="menuitem"]'));
        var style = getComputedStyle(entries);

        return {
            panelWidth: panel.getBoundingClientRect().width,
            display: style.display,
            columnGap: parseFloat(style.columnGap) || 0,
            entriesWidth: entries.getBoundingClientRect().width,
            trackWidths: items.map(function (item) { return item.getBoundingClientRect().width; }),
            labelWidth: label.getBoundingClientRect().width,
            labelTop: label.getBoundingClientRect().top,
            firstItemTop: items.length ? items[0].getBoundingClientRect().top : null,
        };
    })()
JS;

function assertPickerPaintsUsableTracks(string $mode): void
{
    $project = seedContentProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());

    $page->click(ADD_BLOCK)->assertVisible(PICKER);

    $geometry = $page->script(PICKER_GEOMETRY_JS);

    // The panel paints the DERIVED width: blockPickerColumns(2) derives md
    // (28rem = 448px), v5's own coupling. The shed build painted ~128px here.
    expect($geometry['panelWidth'])->toBeGreaterThan(440.0, "[{$mode}] panel width")
        ->and($geometry['panelWidth'])->toBeLessThan(456.0, "[{$mode}] panel width");

    // Two real tracks: each of the three entries paints at half the row minus
    // the gap, and every track is wide enough to read.
    expect($geometry['display'])->toBe('grid', "[{$mode}] entries display");

    $expectedTrack = ($geometry['entriesWidth'] - $geometry['columnGap']) / 2;

    expect($geometry['trackWidths'])->toHaveCount(3);

    foreach ($geometry['trackWidths'] as $position => $width) {
        expect(abs($width - $expectedTrack))->toBeLessThan(2.0, "[{$mode}] track {$position} painted {$width}, expected ~{$expectedTrack}");
        expect($width)->toBeGreaterThan(150.0, "[{$mode}] track {$position} usable width");
    }

    // The label spans the menu ABOVE the grid — never a wrapping cell in it.
    expect($geometry['labelWidth'])->toBeGreaterThan($expectedTrack * 1.5, "[{$mode}] label spans the menu");
    expect($geometry['labelTop'])->toBeLessThan($geometry['firstItemTop'], "[{$mode}] label above the entries");

    // The open, settled picker is its own axe target (non-default widget state).
    $page->assertNoAccessibilityIssues();

    $page->assertNoJavaScriptErrors();
}

it('paints the derived-width panel and two usable tracks with the label above them, in light mode', function () {
    assertPickerPaintsUsableTracks('light');
});

it('paints the derived-width panel and two usable tracks with the label above them, in dark mode', function () {
    assertPickerPaintsUsableTracks('dark');
});
