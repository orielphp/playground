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
const REPEATER = '[data-slot="oriel-repeater"]';

const ITEM = '[data-slot="oriel-repeater-item"]';

const GRIP = '[data-oriel-repeater-grip]';

/**
 * Field-level errors: everything the repeater draws that is not inside one of
 * its items. That is the array-level rules and the deleted-row fallback, and
 * distinguishing the two levels is the whole of what D1 got wrong.
 */
const FIELD_ERROR_JS = <<<'JS'
    Array.from(document.querySelectorAll('[data-slot="oriel-repeater"] [data-slot="field-error"]'))
        .filter(function (error) { return error.closest('[data-slot="oriel-repeater-item"]') === null; })
        .map(function (error) { return error.textContent.trim(); })
JS;

/** Every item's heading, step value and own error messages, in painted order. */
const ITEMS_JS = <<<'JS'
    Array.from(document.querySelectorAll('[data-slot="oriel-repeater-item"]')).map(function (item) {
        return {
            heading: (item.querySelector('[data-slot="oriel-repeater-item-label"]') || {}).textContent.trim(),
            step: (item.querySelector('[data-slot="input"]') || {}).value,
            errors: Array.from(item.querySelectorAll('[data-slot="field-error"]'))
                .map(function (error) { return error.textContent.trim(); }),
        };
    })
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

    expect($submitted['checklist_items'])->toBe([
        ['label' => 'Charlie', 'state' => 'Done'],
        ['label' => 'Alpha', 'state' => 'Todo'],
    ]);

    // ...and it is a LIST, never a map keyed by anything the client invented
    // (ADR-0043 rejected N2 d for exactly this reason).
    expect(array_keys($submitted['checklist_items']))->toBe([0, 1]);

    expect($project->fresh()->checklist_items)->toBe([
        ['label' => 'Charlie', 'state' => 'Done'],
        ['label' => 'Alpha', 'state' => 'Todo'],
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

    $page->click('[data-slot="oriel-repeater-add"]');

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
        ->assertScript(sortableBoundTo('[data-slot="oriel-repeater-items"]'), true);

    $page->click(ITEM.' >> nth=0 >> [aria-label="Remove item 1"]')
        ->assertVisible('[data-slot="oriel-repeater-empty"]')
        ->click('[data-slot="oriel-repeater-add"]')
        ->click('[data-slot="oriel-repeater-add"]')
        ->assertScript('document.querySelectorAll(\''.ITEM.'\').length', 2);

    $page->assertScript(sortableBoundTo('[data-slot="oriel-repeater-items"]'), true);

    // The probe discriminates: it reads false on an element that never had a
    // Sortable, so the two assertions above are not both passing on a stub.
    $page->assertScript(sortableBoundTo('[data-slot="oriel-repeater"]'), false);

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
            ->assertVisible('[data-slot="oriel-repeater-empty"]')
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
        ->assertScript('document.querySelectorAll(\'[data-slot="dialog-content"] '.ITEM.'\').length', 2);

    // ...and once it has rows, the binding is there, which is the rebind the
    // watched element buys and the mounted-only binding never did.
    $page->assertScript(sortableBoundTo('[data-slot="dialog-content"] [data-slot="oriel-repeater-items"]'), true);

    // Fill only the second row, so the FIRST one fails and the message has to
    // land on it rather than on the row the reader actually filled.
    $page->fill('[data-slot="dialog-content"] '.ITEM.' >> nth=1 >> [placeholder="What this step is"]', 'Second step')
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
    $page->fill('[data-slot="dialog-content"] '.ITEM.' >> nth=0 >> [placeholder="What this step is"]', 'First step')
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
        ->assertScript('document.querySelectorAll(\'[data-slot="dialog-content"] '.ITEM.'\').length', 2);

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

    $page->click('[data-slot="dialog-content"] '.ITEM.' >> nth=1 >> '.GRIP)
        ->keys('[data-slot="dialog-content"] '.ITEM.' >> nth=1 >> '.GRIP, ['ArrowUp'])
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
            ->assertVisible('[data-slot="dialog-content"] '.ITEM.' >> nth=0')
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
