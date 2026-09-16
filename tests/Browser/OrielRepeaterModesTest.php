<?php

declare(strict_types=1);

use App\Models\Project;

// ADR-0009 layer 4 for ADR-0064: the two repeater modes on the project edit
// form. simple() is the state-shape mode, so rule 9 makes its SUBMITTED BODY
// the thing under test — a flat list of scalars, with the index-stable error
// mapping proven against a failing middle row. table() is presentation only,
// so its pins are the inverse: the body must NOT move, the markup must be a
// real table, and the geometry at 390 must scroll in its own box rather than
// the page.
//
// The page holds three repeaters, so every locator anchors on the field's own
// data-oriel-repeater attribute (Playwright strict locators refuse a selector
// resolving to three elements). Every const and function
// here is prefixed: Pest browser files share one global namespace, and
// OrielRepeaterTest already owns the bare names (the seedThreeBrowserUsers precedent).

const MODES_SIMPLE = '[data-oriel-repeater="attendee_emails"]';

const MODES_TABLE = '[data-oriel-repeater="budget_lines"]';

const MODES_ITEM = '[data-slot="oriel-repeater-item"]';

/**
 * Records the body of every form POST the client makes (rule 9), on its own
 * window keys so it can never fight OrielRepeaterTest's probe. Idempotent per
 * the ADR-0039 precedent: script() may run more than once, and re-wrapping an
 * already-wrapped send recurses until the stack gives out.
 */
const MODES_PAYLOADS_JS = <<<'JS'
    window.__orielModeBodies = [];

    if (!window.__orielModeSendProbe) {
        window.__orielModeSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielModeBodies.push(body);
            }
            return window.__orielModeSendProbe.call(this, body);
        };
    }
JS;

/** The simple repeater's rows: each row's single input value, in painted order. */
const MODES_SIMPLE_ROWS_JS = <<<'JS'
    Array.from(document.querySelector('[data-oriel-repeater="attendee_emails"]')
        .querySelectorAll('[data-slot="oriel-repeater-item"]'))
        .map(function (item) { return item.querySelector('input').value; })
JS;

/** The simple repeater's per-row error texts, in painted order. */
const MODES_SIMPLE_ERRORS_JS = <<<'JS'
    Array.from(document.querySelector('[data-oriel-repeater="attendee_emails"]')
        .querySelectorAll('[data-slot="oriel-repeater-item"]'))
        .map(function (item) {
            return Array.from(item.querySelectorAll('[data-slot="field-error"]'))
                .map(function (error) { return error.textContent.trim(); });
        })
JS;

/** The table's header cells: scope, visible text, and inline width, in order. */
const MODES_TABLE_HEAD_JS = <<<'JS'
    Array.from(document.querySelectorAll('[data-slot="oriel-repeater-table"] thead th'))
        .map(function (th) {
            return {
                scope: th.getAttribute('scope'),
                text: th.textContent.trim(),
                width: th.style.width || null,
                align: getComputedStyle(th).textAlign,
            };
        })
JS;

/** One table row's cells: whether each renders a control, in column order. */
function modesRowCellsJs(int $row): string
{
    return <<<JS
        Array.from(document.querySelectorAll('[data-slot="oriel-repeater-table"] tbody tr')[{$row}]
            .querySelectorAll('[data-slot="oriel-repeater-cell"]'))
            .map(function (cell) { return cell.querySelector('input,[role="combobox"],button') !== null; })
    JS;
}

/**
 * The horizontal geometry rule 3(c) demands at 390: the page must never scroll
 * sideways, and any overflow belongs to the table's own wrapper.
 */
const MODES_GEOMETRY_JS = <<<'JS'
    (function () {
        var wrap = document.querySelector('[data-slot="oriel-repeater-table-wrap"]');
        var scrolling = document.scrollingElement;

        return {
            pageOverflow: scrolling.scrollWidth - scrolling.clientWidth,
            wrapClient: wrap.clientWidth,
            wrapScroll: wrap.scrollWidth,
            wrapOverflowX: getComputedStyle(wrap).overflowX,
            itemInputWidth: wrap.querySelector('tbody input').getBoundingClientRect().width,
        };
    })()
JS;

/** A project whose two mode demos are both populated. */
function seedModesProject(): Project
{
    return Project::factory()->create([
        'name' => 'Modes demo',
        'checklist' => [
            'items' => [['label' => 'Alpha', 'state' => 'Todo']],
            'attendees' => ['ada@example.com', 'grace@example.com', 'katherine@example.com'],
            'budget' => [
                ['item' => 'Venue', 'kind' => 'material', 'amount' => '1200'],
                ['item' => 'Catering', 'kind' => 'service', 'amount' => '800'],
            ],
        ],
    ]);
}

/** The first recorded POST body carrying the given key, decoded. */
function modesSubmittedBody($page, string $key): array
{
    $bodies = $page->script('window.__orielModeBodies');

    $decoded = collect(is_array($bodies) ? $bodies : [])
        ->map(fn (string $body): mixed => json_decode($body, true))
        ->first(fn (mixed $body): bool => is_array($body) && array_key_exists($key, $body));

    expect($decoded)->not->toBeNull("no recorded POST carried {$key}");

    return $decoded;
}

// ---- simple(): the flat submitted body (rule 9) ----

it('submits a simple repeater as a FLAT list of scalars, in painted order', function () {
    $project = seedModesProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    expect($page->script(MODES_SIMPLE_ROWS_JS))
        ->toBe(['ada@example.com', 'grace@example.com', 'katherine@example.com']);

    $page->script(MODES_PAYLOADS_JS);

    // Edit the first row, remove the middle one, add a fourth: every structural
    // verb the mode offers, so the body below is the client's own work.
    $page->fill(MODES_SIMPLE.' >> '.MODES_ITEM.' >> nth=0 >> input', 'lovelace@example.com')
        ->click(MODES_SIMPLE.' >> '.MODES_ITEM.' >> nth=1 >> [aria-label="Remove item 2"]')
        ->click(MODES_SIMPLE.' >> [data-slot="oriel-repeater-add"]')
        ->fill(MODES_SIMPLE.' >> '.MODES_ITEM.' >> nth=2 >> input', 'annie@example.com');

    $page->click('form >> text="Save changes"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    // THE MODE'S WHOLE POINT: bare scalars at the raw request body — a LIST,
    // no keyed rows, no field-name wrapper anywhere (the shape v5's internal
    // Livewire wrap would produce if it ever escaped).
    $submitted = modesSubmittedBody($page, 'attendee_emails');

    expect($submitted['attendee_emails'])->toBe([
        'lovelace@example.com',
        'katherine@example.com',
        'annie@example.com',
    ])->and(array_keys($submitted['attendee_emails']))->toBe([0, 1, 2]);

    // ...and the stored row agrees, closing the loop at the column.
    expect($project->refresh()->checklist['attendees'])->toBe([
        'lovelace@example.com',
        'katherine@example.com',
        'annie@example.com',
    ]);
});

it('routes a failing MIDDLE value to its own row, and keeps it there across a reorder', function () {
    $project = seedModesProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Break exactly the middle row, so a routing that were off by one in either
    // direction lands visibly on a neighbour.
    $page->fill(MODES_SIMPLE.' >> '.MODES_ITEM.' >> nth=1 >> input', 'not-an-email')
        ->click('form >> text="Save changes"')
        ->assertVisible(MODES_SIMPLE.' >> [data-slot="field-error"]');

    expect($page->script(MODES_SIMPLE_ERRORS_JS))->toHaveCount(3)
        ->and($page->script(MODES_SIMPLE_ERRORS_JS)[0])->toBe([])
        ->and($page->script(MODES_SIMPLE_ERRORS_JS)[1])->not->toBe([])
        ->and($page->script(MODES_SIMPLE_ERRORS_JS)[2])->toBe([]);

    // The erroring state is its own axe target.
    $page->assertNoAccessibilityIssues();

    // Move the failing row to the top: the message must travel WITH it, which
    // is the ADR-0043 N2 contract on the bare key (`attendee_emails.1`).
    $page->click(MODES_SIMPLE.' >> '.MODES_ITEM.' >> nth=1 >> [aria-label="Reorder item 2"]')
        ->keys(MODES_SIMPLE.' >> '.MODES_ITEM.' >> nth=1 >> [data-oriel-repeater-grip]', ['ArrowUp']);

    expect($page->script(MODES_SIMPLE_ROWS_JS)[0])->toBe('not-an-email')
        ->and($page->script(MODES_SIMPLE_ERRORS_JS)[0])->not->toBe([])
        ->and($page->script(MODES_SIMPLE_ERRORS_JS)[1])->toBe([]);

    $page->assertNoJavaScriptErrors();
});

it('passes accessibility in simple mode, in both modes', function (string $mode) {
    $project = seedModesProject();

    $visit = visit("/oriel-projects/{$project->id}/edit");
    $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

    $page->assertVisible(MODES_SIMPLE.' >> '.MODES_ITEM.' >> nth=0')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

// ---- table(): submit-neutrality, semantics, geometry ----

it('submits table-mode rows byte-identical to what the stacked rendering would send', function () {
    $project = seedModesProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $page->script(MODES_PAYLOADS_JS);

    // Untouched submit: presentation must add nothing, reshape nothing.
    $page->click('form >> text="Save changes"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    $submitted = modesSubmittedBody($page, 'budget_lines');

    expect($submitted['budget_lines'])->toBe([
        ['item' => 'Venue', 'kind' => 'material', 'amount' => '1200'],
        ['item' => 'Catering', 'kind' => 'service', 'amount' => '800'],
    ]);
});

it('renders a REAL table: scoped headers, the derived asterisk, the declared widths', function () {
    $project = seedModesProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $head = $page->script(MODES_TABLE_HEAD_JS);

    // Reorder + three declared columns + actions, every one scope=col.
    expect($head)->toHaveCount(5)
        ->and(array_column($head, 'scope'))->toBe(['col', 'col', 'col', 'col', 'col'])
        ->and($head[0]['text'])->toBe('Reorder')
        ->and($head[1]['text'])->toBe('Item *')
        ->and($head[2]['text'])->toBe('Kind')
        ->and($head[3]['text'])->toBe('Amount')
        ->and($head[4]['text'])->toBe('Actions')
        ->and($head[2]['width'])->toBe('11rem')
        ->and($head[3]['width'])->toBe('8rem');

    // MEASURED paint, not class presence: a static text-start beside the bound
    // text-end resolved by stylesheet order and painted the Amount heading
    // start-aligned while the class sat in the DOM — the visual pass caught it,
    // so the pin is the computed value (the ADR-0063 track-width lesson).
    expect($head[1]['align'])->toBe('start')
        ->and($head[3]['align'])->toBe('end');

    $amountCellAlign = $page->script(
        'getComputedStyle(document.querySelectorAll(\'[data-slot="oriel-repeater-table"] tbody tr\')[0]'
        .'.querySelectorAll(\'[data-slot="oriel-repeater-cell"]\')[2]).textAlign'
    );

    expect($amountCellAlign)->toBe('end');

    // verticalAlignment() has no assertion here because the demo no longer sets
    // it: the visual pass found `center` wrong on a table whose every cell holds
    // a one-line control (see ProjectResource). The prop's own geometry is pinned
    // at the renderer instead, where a fixture can give a column an unequal
    // height without a demo having to fake one — `repeater.test.ts` asserts the
    // class per cell, exactly one `align-*` per cell, and that the header keeps
    // none of it. The COMPUTED paint was verified live in the visual pass
    // (top/middle/middle, the centred controls measured 14px off the top-aligned
    // one), which is what found the demo wrong. What is asserted here is the
    // DEFAULT: every cell paints top, the positive control for the omitted
    // `start` — and it is a computed value, not a class.
    $cellVerticalAligns = $page->script(
        'Array.from(document.querySelectorAll(\'[data-slot="oriel-repeater-table"] tbody tr\')[0]'
        .'.querySelectorAll(\'[data-slot="oriel-repeater-cell"]\')).map(td => getComputedStyle(td).verticalAlign)'
    );

    expect(array_unique($cellVerticalAligns))->toBe(['top']);

    // The asterisk is DERIVED from the item field's own required prop
    // (ADR-0064 D2): only Item declares required(), so only Item carries it.
    expect($head[1]['text'])->toContain('*')
        ->and($head[2]['text'])->not->toContain('*')
        ->and($head[3]['text'])->not->toContain('*');
});

it('empties exactly the conditional cell while its heading stays', function () {
    $project = seedModesProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Both rows start with all three cells populated: the positive control.
    expect($page->script(modesRowCellsJs(0)))->toBe([true, true, true]);

    // Turn row 0 into a note. The live kind Select's round trip omits row 0's
    // amount node; the wait is on the DISAPPEARANCE, not on the select's text.
    $page->click('[data-oriel-select="budget_lines.0.kind"]')
        ->click('[role="option"] >> text="Note"')
        ->assertMissing(MODES_TABLE.' >> [placeholder="1200"] >> nth=1');

    // Row 0 keeps THREE cells — the empty one holds its column — and row 1
    // keeps its amount: the condition resolved per row, not per field.
    expect($page->script(modesRowCellsJs(0)))->toBe([true, true, false])
        ->and($page->script(modesRowCellsJs(1)))->toBe([true, true, true])
        ->and($page->script(MODES_TABLE_HEAD_JS))->toHaveCount(5);

    $page->assertNoJavaScriptErrors();
});

it('scrolls the squeezed table in its OWN box at 390, never the page', function () {
    $project = seedModesProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->resize(390, 844);

    // The settle beat: geometry is read after the reflow, not during it.
    $page->assertVisible(MODES_TABLE.' >> [data-slot="oriel-repeater-table"]');

    $geometry = $page->script(MODES_GEOMETRY_JS);

    // MEASURED, not presence (rule 3(c)): the page itself has no horizontal
    // overflow, the wrapper's overflow-x is a scroll context, and the table
    // genuinely overflows INTO it at this width, so the scroll is real.
    expect($geometry['pageOverflow'])->toBe(0)
        ->and($geometry['wrapOverflowX'])->toBe('auto')
        ->and($geometry['wrapScroll'])->toBeGreaterThan($geometry['wrapClient']);

    // Two regressions this pass caught, pinned as paint. Without the table's
    // min-width floor the un-widthed column's inputs crushed to 38px while the
    // declared widths held; without [contain:layout] on the wrap, Chromium
    // propagated the table's layout overflow to the ROOT scroller through the
    // clip, and the page grew a scrollbar over nothing paintable (asserted by
    // pageOverflow above). A readable input is the reader-visible property.
    expect($geometry['itemInputWidth'])->toBeGreaterThan(150);
});

it('passes accessibility in table mode, in both modes', function (string $mode) {
    $project = seedModesProject();

    $visit = visit("/oriel-projects/{$project->id}/edit");
    $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

    $page->assertVisible(MODES_TABLE.' >> [data-slot="oriel-repeater-table"]')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);
