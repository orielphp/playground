<?php

declare(strict_types=1);

use App\Models\Project;

// ADR-0009 layer 4 for ADR-0043 and its amendment. ADR-0043 shipped with no
// browser layer at all, which is how three defects reached the maintainer: the
// deleted-row fallback fired on the wrong condition and quoted the wrong
// message, the drag binding died with the list element, and an item's heading
// was whatever the server froze into it.
//
// The surface is the project create/edit form's Checklist section, a repeater
// over the same JSON column the view page reads read-only.

/** The one repeater on the page, and the parts of it a test addresses. */
// Scoped to the checklist field: ADR-0064 put two more repeaters (the
// simple and table mode demos) on this form, and a bare data-slot selector
// resolves to three elements, which Playwright's strict locators refuse.
const REPEATER = '[data-oriel-repeater="checklist_items"]';

const ITEM = '[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-item"]';

const GRIP = '[data-oriel-repeater-grip]';

/**
 * Field-level errors: everything the repeater draws that is not inside one of
 * its items. That is the array-level rules and the deleted-row fallback, and
 * distinguishing the two levels is the whole of what D1 got wrong.
 */
const FIELD_ERROR_JS = <<<'JS'
    Array.from(document.querySelectorAll('[data-oriel-repeater="checklist_items"] [data-slot="field-error"]'))
        .filter(function (error) { return error.closest('[data-slot="oriel-repeater-item"]') === null; })
        .map(function (error) { return error.textContent.trim(); })
JS;

/** Every item's heading, step value and own error messages, in painted order. */
const ITEMS_JS = <<<'JS'
    Array.from(document.querySelectorAll('[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-item"]')).map(function (item) {
        return {
            heading: (item.querySelector('[data-slot="oriel-repeater-item-label"]') || {}).textContent.trim(),
            step: (item.querySelector('[data-slot="input"]') || {}).value,
            errors: Array.from(item.querySelectorAll('[data-slot="field-error"]'))
                .map(function (error) { return error.textContent.trim(); }),
        };
    })
JS;

/**
 * What every part of every row is PAINTED, against the page's own neutral
 * reference, plus the invalid markers the DOM carries.
 *
 * The reference is a field label OUTSIDE the repeater, so the assertion needs no
 * hard-coded token: "this row is painted the same as the rest of the form" is the
 * property, and it holds in both modes without knowing either palette.
 */
const ROW_PAINT_JS = <<<'JS'
    (function () {
        var neutral = null;
        var labels = document.querySelectorAll('[data-slot="field-label"]');

        for (var i = 0; i < labels.length; i++) {
            if (labels[i].closest('[data-slot="oriel-repeater"]') === null) {
                neutral = getComputedStyle(labels[i]).color;
                break;
            }
        }

        var repeater = document.querySelector('[data-oriel-repeater="checklist_items"]');
        var colour = function (element) { return getComputedStyle(element).color; };

        return {
            neutral: neutral,
            fieldLabel: colour(repeater.querySelector('[data-slot="field-label"]')),
            rows: Array.from(document.querySelectorAll('[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-item"]')).map(function (item) {
                return {
                    heading: colour(item.querySelector('[data-slot="oriel-repeater-item-label"]')),
                    labels: Array.from(item.querySelectorAll('[data-slot="field-label"]')).map(colour),
                    value: colour(item.querySelector('[data-slot="input"]')),
                    invalid: Array.from(item.querySelectorAll('[data-slot="field"]')).map(function (f) {
                        return f.getAttribute('data-invalid');
                    }),
                    aria: Array.from(item.querySelectorAll('input,[role="combobox"]')).map(function (c) {
                        return c.getAttribute('aria-invalid');
                    }),
                };
            }),
        };
    })()
JS;

/**
 * Records the body of every form POST the client makes, so the payload the
 * server actually receives can be asserted rather than inferred from the DOM
 * (rule 9). A repeater's whole submitted shape is client-owned: the server
 * expanded items, but the ORDER, the count, and the index each row lands on are
 * decided in the browser.
 *
 * Idempotent, per the ADR-0039 precedent: script() may be evaluated more than
 * once, and re-wrapping an already-wrapped send captures the wrapper as the
 * original and recurses until the stack gives out.
 */
const RECORD_PAYLOADS_JS = <<<'JS'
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

/**
 * Whether a SortableJS instance is bound to an element right now.
 *
 * SortableJS stamps its instance onto the element under a timestamped
 * `Sortable<ms>` expando, so this reads the binding itself rather than a
 * consequence of it. That matters because the pointer drag cannot be driven
 * deterministically from this layer (see the skipped test below), and the
 * binding LIFECYCLE is the defect that shipped: a list element behind a v-if
 * that never existed at mount, or was destroyed when the reader emptied it.
 */
function sortableBoundTo(string $selector): string
{
    return <<<JS
        (function () {
            var element = document.querySelector('{$selector}');

            return element === null
                ? false
                : Object.keys(element).some(function (key) { return key.indexOf('Sortable') === 0; });
        })()
    JS;
}

/** A project whose checklist already holds three named, valid rows. */
function seedChecklistProject(): Project
{
    return Project::factory()->create([
        'name' => 'Checklist demo',
        'checklist' => [
            'items' => [
                ['label' => 'Alpha', 'state' => 'Todo'],
                ['label' => 'Bravo', 'state' => 'In progress'],
                ['label' => 'Charlie', 'state' => 'Done'],
            ],
        ],
    ]);
}

// ---- The round trip (N1, N2) ----

it('adds, removes and reorders rows, and submits them in the order they are painted', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->assertVisible(REPEATER)
        ->assertScript('document.querySelectorAll(\''.ITEM.'\').length', 3);

    // The server-resolved headings arrive already resolved against each row.
    expect($page->script(ITEMS_JS))->toMatchArray([
        ['heading' => 'Alpha', 'step' => 'Alpha', 'errors' => []],
        ['heading' => 'Bravo', 'step' => 'Bravo', 'errors' => []],
        ['heading' => 'Charlie', 'step' => 'Charlie', 'errors' => []],
    ]);

    $page->script(RECORD_PAYLOADS_JS);

    // Remove the middle row, then move what was the last row to the top.
    $page->click(ITEM.' >> nth=1 >> [aria-label="Remove item 2"]')
        ->assertScript('document.querySelectorAll(\''.ITEM.'\').length', 2)
        ->click(ITEM.' >> nth=1 >> '.GRIP)
        ->keys(ITEM.' >> nth=1 >> '.GRIP, ['ArrowUp']);

    expect(array_column($page->script(ITEMS_JS), 'step'))->toBe(['Charlie', 'Alpha']);

    $page->click('form >> text="Save changes"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    // Rule 9: the payload, not the DOM. The order and the indices are the
    // client's own work, and the server would render either order identically.
    $bodies = $page->script('window.__orielBodies');
    $submitted = collect($bodies)
        ->map(fn (string $body): mixed => json_decode($body, true))
        ->first(fn (mixed $decoded): bool => is_array($decoded) && array_key_exists('checklist_items', $decoded));

    // Each row carries the untouched KeyValue's empty map (ADR-0063 V1: the
    // demo's meta field seeds {} at depth, which json_decode reads as []).
    expect($submitted['checklist_items'])->toBe([
        ['label' => 'Charlie', 'state' => 'Done', 'meta' => []],
        ['label' => 'Alpha', 'state' => 'Todo', 'meta' => []],
    ]);

    // ...and it is a LIST, never a map keyed by anything the client invented
    // (ADR-0043 rejected N2 d for exactly this reason).
    expect(array_keys($submitted['checklist_items']))->toBe([0, 1]);

    expect($project->fresh()->checklist_items)->toBe([
        ['label' => 'Charlie', 'state' => 'Done', 'meta' => []],
        ['label' => 'Alpha', 'state' => 'Todo', 'meta' => []],
    ]);
});

// ---- Index-stable error routing (N2), the point of the whole design ----

it('keeps a returned error on its own row after the reader reorders', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Break the SECOND row only, then submit.
    $page->fill(ITEM.' >> nth=1 >> [data-slot="input"]', '')
        ->click('form >> text="Save changes"')
        ->assertSee('The checklist_items.1.label field is required.');

    expect(array_column($page->script(ITEMS_JS), 'errors'))
        ->toBe([[], ['The checklist_items.1.label field is required.'], []]);

    // Move the erroring row to the top. The message has to travel with it,
    // which is the one behaviour the submit-time snapshot exists for.
    $page->click(ITEM.' >> nth=1 >> '.GRIP)
        ->keys(ITEM.' >> nth=1 >> '.GRIP, ['ArrowUp']);

    expect(array_column($page->script(ITEMS_JS), 'errors'))
        ->toBe([['The checklist_items.1.label field is required.'], [], []]);

    $page->assertNoJavaScriptErrors();
});

it('names the removed row at field level when its error can no longer be placed', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->fill(ITEM.' >> nth=1 >> [data-slot="input"]', '')
        ->click('form >> text="Save changes"')
        ->assertSee('The checklist_items.1.label field is required.');

    // Remove the row the message belongs to. It cannot be drawn on any row now,
    // so it surfaces at field level naming the position it came from.
    $page->click(ITEM.' >> nth=1 >> [aria-label="Remove item 2"]');

    expect($page->script(FIELD_ERROR_JS))->toBe([
        'Row 2 was removed after it failed validation. The checklist_items.1.label field is required.',
    ]);

    $page->assertNoJavaScriptErrors();
});

it('stays silent at field level when the row removed had no error of its own', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->fill(ITEM.' >> nth=2 >> [data-slot="input"]', '')
        ->click('form >> text="Save changes"')
        ->assertSee('The checklist_items.2.label field is required.');

    // Remove a CLEAN row. Nothing was orphaned, so the field must say nothing:
    // this is the case the shipped fallback got wrong, announcing a failure
    // that had not disappeared and quoting a live row's message to do it.
    $page->click(ITEM.' >> nth=0 >> [aria-label="Remove item 1"]');

    expect($page->script(FIELD_ERROR_JS))->toBe([]);

    // Positive control: the message did not merely vanish, it followed its row.
    expect(array_column($page->script(ITEMS_JS), 'errors'))
        ->toBe([[], ['The checklist_items.2.label field is required.']]);

    $page->assertNoJavaScriptErrors();
});

it('clears a row error once the reader edits that row', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->fill(ITEM.' >> nth=1 >> [data-slot="input"]', '')
        ->click('form >> text="Save changes"')
        ->assertSee('The checklist_items.1.label field is required.');

    $page->fill(ITEM.' >> nth=1 >> [data-slot="input"]', 'Bravo again');

    expect(array_column($page->script(ITEMS_JS), 'errors'))->toBe([[], [], []]);

    $page->assertNoJavaScriptErrors();
});

// ---- The item heading (D3) ----

it('falls back to a position when a closure label cannot resolve, and renumbers', function () {
    // A create page seeds one blank row, and the playground's closure returns
    // null for a blank row, so nothing resolves and the position is drawn.
    $page = withoutMotion(visit('/oriel-projects/create')->inLightMode());

    $page->click('[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-add"]');

    expect(array_column($page->script(ITEMS_JS), 'heading'))->toBe(['Item 1', 'Item 2']);

    $page->click(ITEM.' >> nth=0 >> [aria-label="Remove item 1"]');

    expect(array_column($page->script(ITEMS_JS), 'heading'))->toBe(['Item 1']);

    $page->assertNoJavaScriptErrors();
});

// ---- The drag (D2) ----

it('reorders on a real pointer drag, with Vue and the DOM agreeing afterwards', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->drag(ITEM.' >> nth=0 >> '.GRIP, ITEM.' >> nth=2');

    // The row moved, and its VALUES moved with it: SortableJS mutates the DOM
    // during the drag, so a DOM order that matched while the bound state did
    // not would look identical here without the pairing check.
    expect(array_column($page->script(ITEMS_JS), 'step'))->toBe(['Bravo', 'Charlie', 'Alpha']);

    $page->assertNoJavaScriptErrors();
})->skip('Playwright dragTo is unreliable against custom JS/pointer reorder widgets, the same finding ADR-0025 recorded for the column manager (OrielUsersTest). Synthesized PointerEvents do not reach SortableJS either, because its non-fallback path rides native HTML5 drag-and-drop, which only real input generates. The pointer path was verified live through agent-browser CDP input this session, in both directions and against the empty-then-refilled list; the deterministic browser coverage is the binding probe below plus the keyboard reorder tests, which is the path that must work regardless.');

it('still binds the drag after the list has been emptied and refilled', function () {
    // The list element sits behind a v-if, so a repeater that renders with no
    // items never had one to bind to, and emptying a populated one destroyed
    // the binding for good, with no way back short of a reload. Both are the
    // ordinary path on a create page.
    $page = withoutMotion(visit('/oriel-projects/create')->inLightMode());

    // Wait for the app to mount before probing: assertScript does not retry.
    $page->assertVisible(ITEM.' >> nth=0')
        ->assertScript(sortableBoundTo('[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-items"]'), true);

    $page->click(ITEM.' >> nth=0 >> [aria-label="Remove item 1"]')
        ->assertVisible('[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-empty"]')
        ->click('[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-add"]')
        ->click('[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-add"]')
        ->assertScript('document.querySelectorAll(\''.ITEM.'\').length', 2);

    $page->assertScript(sortableBoundTo('[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-items"]'), true);

    // The probe discriminates: it reads false on an element that never had a
    // Sortable, so the two assertions above are not both passing on a stub.
    $page->assertScript(sortableBoundTo('[data-oriel-repeater="checklist_items"]'), false);

    $page->assertNoJavaScriptErrors();
});

it('leaves focus on the grip of the row the keyboard just moved', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->click(ITEM.' >> nth=2 >> '.GRIP)
        ->keys(ITEM.' >> nth=2 >> '.GRIP, ['ArrowUp']);

    expect(array_column($page->script(ITEMS_JS), 'step'))->toBe(['Alpha', 'Charlie', 'Bravo']);

    // Moving a keyed item relocates its DOM node, which blurs whatever inside
    // it held focus, so without re-acquiring it every press drops the reader
    // back onto the body and the next arrow goes nowhere (ADR-0025).
    $page->assertScript(
        'document.activeElement === document.querySelectorAll(\''.ITEM.'\')[1].querySelector(\''.GRIP.'\')',
        true,
    );

    // Which is what makes a SECOND press work without touching the mouse.
    $page->keys(ITEM.' >> nth=1 >> '.GRIP, ['ArrowUp']);

    expect(array_column($page->script(ITEMS_JS), 'step'))->toBe(['Charlie', 'Alpha', 'Bravo']);

    $page->assertNoJavaScriptErrors();
});

// ---- Geometry, per rule 3(c) ----

it('lines the grip up with the heading it sits beside, at a real hit target size', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $geometry = $page->script(<<<'JS'
        (function () {
            var item = document.querySelector('[data-slot="oriel-repeater-item"]');
            var grip = item.querySelector('[data-oriel-repeater-grip]');
            var heading = item.querySelector('[data-slot="oriel-repeater-item-label"]');
            var gripBox = grip.getBoundingClientRect();
            var headingBox = heading.getBoundingClientRect();

            return {
                offset: Math.abs((gripBox.top + gripBox.bottom) / 2 - (headingBox.top + headingBox.bottom) / 2),
                width: gripBox.width,
                height: gripBox.height,
            };
        })()
    JS);

    // The grip used to carry a hand-tuned mt-1 that put it 4px below the
    // heading. Presence passes on that; only the painted position catches it.
    expect($geometry['offset'])->toBeLessThanOrEqual(1.0);

    // ...and it used to be an 11.5 by 20 glyph with no padding at all.
    expect($geometry['width'])->toBeGreaterThanOrEqual(24.0);
    expect($geometry['height'])->toBeGreaterThanOrEqual(24.0);
});

it('sizes the add control to its own label rather than the whole field', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $geometry = $page->script(<<<'JS'
        (function () {
            var field = document.querySelector('[data-slot="oriel-repeater"]');
            var add = document.querySelector('[data-slot="oriel-repeater-add"]');
            var label = add.textContent.trim();

            return {
                add: add.getBoundingClientRect().width,
                field: field.getBoundingClientRect().width,
                label: label,
            };
        })()
    JS);

    // The vendored fieldVariants puts `*:w-full` on the Field container, which
    // compiles to `:is(.*\:w-full > *) { width: 100% }`: the same specificity as
    // the `w-fit` this button already carried, emitted afterwards, so the class
    // was present and inert and the control spanned the entire field. Presence
    // of the class passes on that, and so does axe; only the painted width
    // catches it (rule 3(c), and rule 11 -- the property that was observed).
    expect($geometry['add'])->toBeLessThan($geometry['field'] * 0.6);

    // The positive control: narrower than the field is also true of a control
    // that has collapsed to nothing, so assert it still holds its own label.
    expect($geometry['label'])->toBe('Add step');
    expect($geometry['add'])->toBeGreaterThanOrEqual(64.0);
});

it('keeps the repeater inside its column at a narrow width', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->resize(390, 844);

    $overflow = $page->script(<<<'JS'
        (function () {
            var field = document.querySelector('[data-slot="oriel-repeater"]');
            var item = document.querySelector('[data-slot="oriel-repeater-item"]');

            return {
                page: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                item: Math.round(item.getBoundingClientRect().right - field.getBoundingClientRect().right),
            };
        })()
    JS);

    expect($overflow['page'])->toBeLessThanOrEqual(0);
    expect($overflow['item'])->toBeLessThanOrEqual(0);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// ---- Accessibility, settled, in both modes and in all three states ----

it('scans an empty, a populated, and an erroring repeater in both modes', function () {
    $project = seedChecklistProject();

    foreach (['light', 'dark'] as $mode) {
        // Populated.
        $populated = withoutMotion($mode === 'dark'
            ? visit("/oriel-projects/{$project->id}/edit")->inDarkMode()
            : visit("/oriel-projects/{$project->id}/edit")->inLightMode());

        $populated->assertVisible(ITEM.' >> nth=0')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();

        // Erroring, settled after the response has landed.
        $populated->fill(ITEM.' >> nth=1 >> [data-slot="input"]', '')
            ->click('form >> text="Save changes"')
            ->assertSee('The checklist_items.1.label field is required.')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();

        // Empty, which draws its own placeholder rather than a list.
        $empty = withoutMotion($mode === 'dark'
            ? visit('/oriel-projects/create')->inDarkMode()
            : visit('/oriel-projects/create')->inLightMode());

        $empty->click(ITEM.' >> nth=0 >> [aria-label="Remove item 1"]')
            ->assertVisible('[data-oriel-repeater="checklist_items"] [data-slot="oriel-repeater-empty"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('scans a collapsed row, whose header is all that is left of it', function () {
    $project = seedChecklistProject();

    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark'
            ? visit("/oriel-projects/{$project->id}/edit")->inDarkMode()
            : visit("/oriel-projects/{$project->id}/edit")->inLightMode());

        $page->click(ITEM.' >> nth=0 >> [aria-label="Collapse item 1"]')
            ->assertVisible(ITEM.' >> nth=0 >> [aria-label="Expand item 1"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// ---- The two interactions ADR-0043 recorded as unverified ----
//
// The tasks relation manager is both at once: its create and edit forms belong
// to a relation manager, and they open in modals. So one surface answers both
// questions, and the report says so rather than claiming two independent
// verifications. What is NOT covered here is a repeater in a modal that is not
// a relation manager's; the seam is the same OrielForm either way, but that is
// an argument, not a test.

it('grows, routes an error, and persists a repeater inside a relation manager modal', function () {
    $project = Project::factory()->create(['name' => 'Relation host']);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->click('New task')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] [placeholder="What needs doing"]', 'Ship the thing');

    // Empty on open, which is the state whose drag binding shipped dead.
    $page->assertVisible('[data-slot="dialog-content"] [data-slot="oriel-repeater-empty"]')
        ->assertScript(sortableBoundTo('[data-slot="dialog-content"] [data-slot="oriel-repeater-items"]'), false);

    $page->click('[data-slot="dialog-content"] [data-slot="oriel-repeater-add"]')
        ->click('[data-slot="dialog-content"] [data-slot="oriel-repeater-add"]')
        ->assertScript('document.querySelectorAll(\'[data-slot="dialog-content"] [data-slot="oriel-repeater-item"]'.'\').length', 2);

    // ...and once it has rows, the binding is there, which is the rebind the
    // watched element buys and the mounted-only binding never did.
    $page->assertScript(sortableBoundTo('[data-slot="dialog-content"] [data-slot="oriel-repeater-items"]'), true);

    // Fill only the second row, so the FIRST one fails and the message has to
    // land on it rather than on the row the reader actually filled.
    $page->fill('[data-slot="dialog-content"] [data-slot="oriel-repeater-item"]'.' >> nth=1 >> [placeholder="What this step is"]', 'Second step')
        ->click('[data-slot="dialog-content"] >> text="Create task"');

    // The modal stays open on a failed submit (ADR-0018), with the error routed
    // to its own row inside it.
    $page->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('The steps_items.0.body field is required.');

    $errors = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-slot="dialog-content"] [data-slot="oriel-repeater-item"]'))
            .map(function (item) {
                return Array.from(item.querySelectorAll('[data-slot="field-error"]'))
                    .map(function (error) { return error.textContent.trim(); });
            })
    JS);

    expect($errors)->toBe([['The steps_items.0.body field is required.'], []]);

    // Fix it and the modal closes on success, rows and order intact.
    $page->fill('[data-slot="dialog-content"] [data-slot="oriel-repeater-item"]'.' >> nth=0 >> [placeholder="What this step is"]', 'First step')
        ->click('[data-slot="dialog-content"] >> text="Create task"')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSee('Ship the thing')
        ->assertNoJavaScriptErrors();

    // owner is null rather than '' because ConvertEmptyStringsToNull runs over
    // the nested array too, which is worth pinning: the repeater submits a
    // plain list, so the ordinary request middleware reaches inside it.
    expect($project->tasks()->firstOrFail()->steps_items)->toBe([
        ['body' => 'First step', 'owner' => null],
        ['body' => 'Second step', 'owner' => null],
    ]);
});

it('prefills a relation manager modal with the rows already stored, and reorders them', function () {
    $project = Project::factory()->create(['name' => 'Relation host']);
    $project->tasks()->create([
        'title' => 'Existing task',
        'done' => false,
        'steps' => [
            ['body' => 'Alpha', 'owner' => 'ana'],
            ['body' => 'Bravo', 'owner' => 'bo'],
        ],
    ]);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->click('[data-slot="table-body"] tr:first-child >> text="Edit"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertScript('document.querySelectorAll(\'[data-slot="dialog-content"] [data-slot="oriel-repeater-item"]'.'\').length', 2);

    // The VALUES came from the record, through the prefill channel.
    $steps = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-slot="dialog-content"] [placeholder="What this step is"]'))
            .map(function (input) { return input.value; })
    JS);

    expect($steps)->toBe(['Alpha', 'Bravo']);

    // The HEADINGS are positional, and that is the honest answer rather than a
    // shortfall to paper over. A prefill carries record VALUES, not a schema
    // (ADR-0018 A2), so the modal's subtree was expanded server side with no
    // record behind it and the itemLabel closure never saw these rows. Before
    // the positional fallback existed this rendered two headings reading
    // whatever the closure returned for an empty row, or none at all.
    $headings = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-slot="dialog-content"] [data-slot="oriel-repeater-item-label"]'))
            .map(function (label) { return label.textContent.trim(); })
    JS);

    expect($headings)->toBe(['Item 1', 'Item 2']);

    $page->click('[data-slot="dialog-content"] [data-slot="oriel-repeater-item"]'.' >> nth=1 >> '.GRIP)
        ->keys('[data-slot="dialog-content"] [data-slot="oriel-repeater-item"]'.' >> nth=1 >> '.GRIP, ['ArrowUp'])
        ->click('[data-slot="dialog-content"] >> text="Save changes"')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertNoJavaScriptErrors();

    expect($project->tasks()->firstOrFail()->steps_items)->toBe([
        ['body' => 'Bravo', 'owner' => 'bo'],
        ['body' => 'Alpha', 'owner' => 'ana'],
    ]);
});

it('scans a relation manager modal holding a populated repeater, in both modes', function () {
    $project = Project::factory()->create(['name' => 'Relation host']);
    $project->tasks()->create([
        'title' => 'Existing task',
        'done' => false,
        'steps' => [['body' => 'Alpha', 'owner' => 'ana']],
    ]);

    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark'
            ? visit("/oriel-projects/{$project->id}/edit")->inDarkMode()
            : visit("/oriel-projects/{$project->id}/edit")->inLightMode());

        $page->click('[data-slot="table-body"] tr:first-child >> text="Edit"')
            ->assertVisible('[data-slot="dialog-content"] [data-slot="oriel-repeater-item"]'.' >> nth=0')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('drops the header divider and its padding when a row is collapsed', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $expanded = $page->script(<<<'JS'
        (function () {
            var header = document.querySelector('[data-slot="oriel-repeater-item-header"]');
            var style = getComputedStyle(header);

            return { border: parseFloat(style.borderBottomWidth), padding: parseFloat(style.paddingBottom) };
        })()
    JS);

    // Positive control: the rule is there while there is something to divide.
    expect($expanded['border'])->toBeGreaterThan(0.0);
    expect($expanded['padding'])->toBeGreaterThan(0.0);

    $page->click(ITEM.' >> nth=0 >> [aria-label="Collapse item 1"]')
        ->assertVisible(ITEM.' >> nth=0 >> [aria-label="Expand item 1"]');

    $collapsed = $page->script(<<<'JS'
        (function () {
            var item = document.querySelector('[data-slot="oriel-repeater-item"]');
            var header = item.querySelector('[data-slot="oriel-repeater-item-header"]');
            var style = getComputedStyle(header);

            return {
                border: parseFloat(style.borderBottomWidth),
                padding: parseFloat(style.paddingBottom),
                // What is left between the header's box and the card's own
                // bottom edge, against what the card's padding alone accounts
                // for. Equal means the collapsed row carries no leftover gap.
                slack: item.getBoundingClientRect().bottom - header.getBoundingClientRect().bottom,
                cardPadding: parseFloat(getComputedStyle(item).paddingBottom),
            };
        })()
    JS);

    expect((float) $collapsed['border'])->toBe(0.0);
    expect((float) $collapsed['padding'])->toBe(0.0);
    expect(abs((float) $collapsed['slack'] - (float) $collapsed['cardPadding']))->toBeLessThanOrEqual(1.0);

    $page->assertNoJavaScriptErrors();
});

// ---- The invalid STATE a removal leaves behind (amendment 2, 2026-07-28) ----

/**
 * The maintainer-reported defect, in the sequence it was reported in: a row
 * fails, the reader removes it, and every SURVIVING row renders in the invalid
 * state. The amendment of 2026-07-27 fixed the adjacent property (which rows draw
 * a MESSAGE) and its test asserted only that, which is why this shipped: the
 * message routing was already exact, and the state that was wrong was the
 * container's own destructive colour being INHERITED by rows that had not failed.
 *
 * Asserted as computed colour rather than as presence, per rule 3(c): the classes
 * and the `data-invalid` attributes were all already correct while the rows were
 * painted red.
 */
function assertSurvivingRowsPaintClean(string $mode): void
{
    $project = seedChecklistProject();

    $visit = visit("/oriel-projects/{$project->id}/edit");
    $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

    // Break the SECOND row only, then submit.
    $page->fill(ITEM.' >> nth=1 >> [data-slot="input"]', '')
        ->click('form >> text="Save changes"')
        ->assertSee('The checklist_items.1.label field is required.');

    $before = $page->script(ROW_PAINT_JS);

    // Positive control: the marking works at all, and only on the row that
    // failed. Without this, everything below passes on a repeater that never
    // marks anything.
    expect($before['rows'][1]['aria'])->toContain('true');
    expect($before['rows'][1]['labels'][0])->not->toBe($before['neutral'], "[{$mode}] the failing row reddens");
    expect($before['rows'][0]['labels'])->each->toBe($before['neutral']);
    expect($before['rows'][2]['labels'])->each->toBe($before['neutral']);

    // Remove the row that failed. Its error can no longer be placed, so the
    // FIELD carries the notice...
    $page->click(ITEM.' >> nth=1 >> [aria-label="Remove item 2"]');

    $after = $page->script(ROW_PAINT_JS);

    expect($page->script(FIELD_ERROR_JS))->toBe([
        'Row 2 was removed after it failed validation. The checklist_items.1.label field is required.',
    ]);

    // ...and the field's own label reddens, which is the positive control for
    // the containment: a container that stopped flagging would pass the rest of
    // this test while saying nothing about the bug.
    expect($after['fieldLabel'])->not->toBe($after['neutral'], "[{$mode}] the field itself still reddens");

    // The defect: every surviving row must be painted like the rest of the form.
    expect($after['rows'])->toHaveCount(2);

    foreach ($after['rows'] as $position => $row) {
        expect($row['heading'])->toBe($after['neutral'], "[{$mode}] row {$position} heading");
        expect($row['labels'])->each->toBe($after['neutral']);
        expect($row['value'])->toBe($after['neutral'], "[{$mode}] row {$position} value");
        // Three fields per row since ADR-0063 V1's demo: label, state, and the
        // KeyValue map. All clean is still the property.
        expect($row['invalid'])->toBe([null, null, null], "[{$mode}] row {$position} data-invalid");
        expect($row['aria'])->toBe([null, null], "[{$mode}] row {$position} aria-invalid");
    }

    $page->assertNoJavaScriptErrors();
}

it('paints every surviving row clean after the row that failed is removed, in light mode', function () {
    assertSurvivingRowsPaintClean('light');
});

it('paints every surviving row clean after the row that failed is removed, in dark mode', function () {
    assertSurvivingRowsPaintClean('dark');
});

it('keeps a genuine failure marked when the reader removes a CLEAN row', function () {
    $project = seedChecklistProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // The THIRD row fails; the first is clean.
    $page->fill(ITEM.' >> nth=2 >> [data-slot="input"]', '')
        ->click('form >> text="Save changes"')
        ->assertSee('The checklist_items.2.label field is required.');

    $page->click(ITEM.' >> nth=0 >> [aria-label="Remove item 1"]');

    $paint = $page->script(ROW_PAINT_JS);

    // Nothing was orphaned, so the field says nothing...
    expect($page->script(FIELD_ERROR_JS))->toBe([]);
    expect($paint['fieldLabel'])->toBe($paint['neutral']);

    // ...and the failure did not merely vanish: it followed its row, and that row
    // is still marked and still painted as the invalid one.
    expect(array_column($page->script(ITEMS_JS), 'errors'))
        ->toBe([[], ['The checklist_items.2.label field is required.']]);
    expect($paint['rows'][1]['aria'])->toContain('true');
    expect($paint['rows'][1]['labels'][0])->not->toBe($paint['neutral']);

    // The clean survivor stays clean.
    expect($paint['rows'][0]['labels'])->each->toBe($paint['neutral']);
    expect($paint['rows'][0]['aria'])->toBe([null, null]);

    $page->assertNoJavaScriptErrors();
});

it('stops marking a wizard step once the row that failed it is gone', function () {
    // The adjacent surface, and the only one where the CLIENT's error bag is
    // observable from this layer: the ADR-0032 T2 fold marks a step from the
    // repeater's own prefix, so a key whose row the reader deleted kept a step
    // marked with nothing left inside it to look at. (page.props.errors is the
    // transport, not the bag every matcher reads; that one is pinned in the
    // renderer's vitest layer, which owns the stub form.)
    $page = withoutMotion(visit('/oriel-wizard')->inLightMode());

    $page->type('[placeholder="Apollo"]', 'Apollo')
        ->type('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('form [data-slot="wizard-next"]')
        ->assertAttribute('[data-oriel-wizard-step="people"]', 'aria-current', 'step');

    // A blank task fails `tasks.*.name`, so the gate holds the step and marks
    // it. The wizard's repeater is its own `tasks` field, not the project
    // form's, so it anchors on its own name.
    $page->click('[data-oriel-repeater="tasks"] [data-slot="oriel-repeater-add"]')
        ->click('form [data-slot="wizard-next"]')
        ->assertPresent('[data-oriel-wizard-step="people"] [data-oriel-wizard-step-error]');

    // Remove the row the failure belongs to. Its key is dropped rather than left
    // in the bag, so the marker goes with it: a step marked as erroring while
    // nothing inside it can show an error is a dead end for a reader.
    $page->click('[data-oriel-repeater="tasks"] [data-slot="oriel-repeater-item"] >> nth=0 >> [aria-label="Remove item 1"]')
        ->assertMissing('[data-oriel-wizard-step-error]');

    // Positive control: the marking still works on the step that IS failing.
    $page->click('form [data-slot="wizard-previous"]')
        ->fill('[placeholder="Apollo"]', 'A')
        ->click('form [data-slot="wizard-next"]')
        ->assertPresent('[data-oriel-wizard-step="project"] [data-oriel-wizard-step-error]');

    $page->assertNoJavaScriptErrors();
});
