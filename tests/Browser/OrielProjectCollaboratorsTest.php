<?php

declare(strict_types=1);

use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * ADR-0047 at the browser layer: attach, detach and bulk detach over a real
 * pivot table, plus the pivot column and the pivot edit.
 *
 * SCOPING. The project's Edit page now carries THREE tables (tasks,
 * collaborators, labels), each in its own Section and its own ADR-0039 region,
 * so every selector here is scoped to a card by its heading. An unscoped
 * `[data-slot="table-body"]` would match whichever table rendered first, which
 * is exactly the collision ADR-0037 T1 exists to prevent in the URL and which
 * the DOM has no equivalent guard for.
 */
const COLLABORATORS = '[data-slot="card"]:has-text("Collaborators")';
const LABELS_CARD = '[data-slot="card"]:has-text("Labels")';

/**
 * Records the body of every write the client makes, over BOTH transports.
 * Precognition rides fetch and Inertia rides XHR, so a probe on one alone
 * silently misses half the requests. Lifted from the ADR-0046 browser suite,
 * idempotent for the ADR-0039 reason.
 */
const RECORD_ATTACH_BODIES_JS = <<<'JS'
    window.__orielBodies = [];

    if (!window.__orielSendProbe) {
        window.__orielSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielBodies.push(body);
            } else if (body instanceof FormData) {
                window.__orielBodies.push(JSON.stringify(Object.fromEntries(body.entries())));
            }
            return window.__orielSendProbe.call(this, body);
        };
    }

    if (!window.__orielFetchProbe) {
        window.__orielFetchProbe = window.fetch;
        window.fetch = function (input, init) {
            var body = init && init.body;
            if (typeof body === 'string') {
                window.__orielBodies.push(body);
            } else if (body instanceof FormData) {
                window.__orielBodies.push(JSON.stringify(Object.fromEntries(body.entries())));
            }
            return window.__orielFetchProbe.call(window, input, init);
        };
    }
JS;

/**
 * The fixture, built explicitly rather than through the seeder, following the
 * idiom of every other browser test here: three collaborators with distinct
 * pivot roles, one user left UNATTACHED as the picker's positive control, and a
 * label attached to a TASK rather than to the project so the morph-type
 * exclusion has something to not exclude.
 */
function collaboratorProject(): Project
{
    $project = Project::factory()->create(['name' => 'Wire protocol v2']);

    $ada = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    $grace = User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
    $alan = User::factory()->create(['name' => 'Alan Turing', 'email' => 'alan@example.com']);

    // Attachable, and never attached: the control the exclusion is measured
    // against.
    User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);

    $project->collaborators()->attach([
        $ada->id => ['role' => 'editor'],
        $grace->id => ['role' => 'viewer'],
        $alan->id => ['role' => 'owner'],
    ]);

    $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Draft the protocol', 'done' => false]);

    $backend = Label::create(['name' => 'Backend']);
    $research = Label::create(['name' => 'Research']);

    $project->labels()->attach($backend->id, ['note' => 'Core wire protocol work']);

    DB::table('labelables')->insert([
        'label_id' => $research->id,
        'labelable_id' => $task->id,
        'labelable_type' => Task::class,
    ]);

    return $project;
}

// THE RULE 9 PIN. Attaching is something the CLIENT does, and a server that
// ignored the pivot field entirely would paint the same table for a role the
// author never picked, so the assertion is on the REQUEST.

it('posts the picked record id AND the pivot role in the attach body', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));
    $page->script(RECORD_ATTACH_BODIES_JS);

    $page->click(COLLABORATORS.' >> text="Attach"')
        ->assertVisible('[data-slot="dialog-content"]')
        // The picker is the shipped async select: type, wait for the options
        // route, pick the one option that is not already attached.
        ->click('[data-oriel-select="recordId"] input')
        ->fill('[data-oriel-select="recordId"] input', 'Olive')
        ->waitForText('Olive Owner', 8)
        // The listbox is portalled out of the dialog, so the option is reached
        // through it rather than through the dialog's subtree.
        ->click('[data-oriel-select-listbox] >> text="Olive Owner"');

    // The role select is the author's pivot field, beside the record select. It
    // is a plain listbox (static options), so its trigger opens it.
    $page->click('[data-slot="dialog-content"] [data-slot="select-trigger"]')
        ->click('[data-slot="select-content"] >> text="Viewer"')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]');

    $bodies = $page->script('window.__orielBodies')[0];
    $attach = collect($bodies)->first(fn (string $body): bool => str_contains($body, 'recordId'));

    expect($attach)->not->toBeNull()
        ->and($attach)->toContain('recordId')
        // The pivot field rides the SAME body as the record id, flat and named
        // for its column, which is what the write's Arr::only() filters on.
        ->and($attach)->toContain('role')
        ->and($attach)->toContain('viewer');

    $olive = User::where('email', 'owner@example.com')->firstOrFail();

    expect($project->fresh()->collaborators()->whereKey($olive->id)->first()?->pivot->role)->toBe('viewer');
});

// ADR-0061 V4 rule-9 evidence. Which picker fetches and which does not is a
// CLIENT behaviour, and the painted option list looks identical either way, so
// the request count is the only thing that can tell the two levers apart.
it('opens the preloaded labels picker with options and no request, where the un-preloaded one opens empty (ADR-0061 V4)', function () {
    $project = collaboratorProject();

    $count = function (string $relationship): string {
        $needle = json_encode("/{$relationship}/attachable", JSON_THROW_ON_ERROR);

        return <<<JS
        (function () {
            return String(window.performance.getEntriesByType('resource').filter(function (e) {
                return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                    && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
            }).length);
        })()
        JS;
    };

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    // Neither picker has been opened, so neither has asked for anything.
    $page->assertScript($count('labels'), '0')
        ->assertScript($count('collaborators'), '0');

    // The PRELOADED picker: its options rode the modal, so opening it and reading
    // a real option costs nothing. The positive control is the option itself —
    // "fired no request" and "failed to open" are one reading without it.
    $page->click(LABELS_CARD.' >> text="Attach"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->click('[data-oriel-select="recordId"] input')
        ->assertVisible('[data-oriel-select-listbox] [data-oriel-select-option]')
        ->assertScript($count('labels'), '0')
        ->assertNoJavaScriptErrors();

    // THE CONTRAST, on the same page: the un-preloaded collaborators picker opens
    // with no options at all and asks for nothing either, because it waits for a
    // term. Its list only exists once one is typed — which is the pre-V4 shape,
    // kept, and the reason preloadRecordSelect() is worth having.
    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    $page->click(COLLABORATORS.' >> text="Attach"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->click('[data-oriel-select="recordId"] input')
        ->assertMissing('[data-oriel-select-listbox] [data-oriel-select-option]')
        ->assertScript($count('collaborators'), '0');

    // And once a term is typed it really does fetch, so the zero above is a
    // waiting picker rather than a broken one.
    $page->fill('[data-oriel-select="recordId"] input', 'Olive')
        ->waitForText('Olive Owner', 8)
        ->assertScript($count('collaborators'), '1')
        ->assertNoJavaScriptErrors();
});

it('shows the attached collaborator with the pivot role in its own column', function () {
    $project = collaboratorProject();

    $page = visit("/oriel-projects/{$project->id}/edit");

    // Seeded: Ada is an editor. The value comes off the hydrated pivot, which
    // is the whole D3 mechanism, and it renders as a badge like any column.
    $page->assertSee('Ada Lovelace')
        ->assertVisible(COLLABORATORS.' >> text="editor"');
});

it('excludes an already-attached collaborator from the picker, and offers one that is not', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    $page->click(COLLABORATORS.' >> text="Attach"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->click('[data-oriel-select="recordId"] input')
        // A term that matches BOTH the control and the excluded record, so the
        // two assertions below are about the exclusion rather than about the
        // search: "Olive Owner" and "Ada Lovelace" both contain "o"/"O".
        ->fill('[data-oriel-select="recordId"] input', 'o')
        // 1000ms of searchDebounce before the request even leaves, so the window
        // has to be wider than the default.
        ->waitForText('Olive Owner', 8);

    // The positive control sits beside the suppression, per the doctrine: Olive
    // IS offered (so the picker is working) and Ada is NOT (so the exclusion is
    // what is hiding her, rather than a picker that returned nothing).
    $page->assertVisible('[data-oriel-select-listbox] >> text="Olive Owner"')
        ->assertMissing('[data-oriel-select-listbox] >> text="Ada Lovelace"');
});

it('has no accessibility violations with the attach modal open', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    // The OPEN, SETTLED modal is its own axe target: a default-only page scan
    // never sees the picker, and withoutMotion is what keeps the scan off a
    // transition (the ADR-0009 amendment).
    $page->click(COLLABORATORS.' >> text="Attach"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertNoAccessibilityIssues();

    // ...and again in dark mode, where the badge column and the combobox are
    // both on non-default tokens.
    $dark = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inDarkMode());

    $dark->click(COLLABORATORS.' >> text="Attach"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertNoAccessibilityIssues();
});

it('detaches one collaborator through the confirm, leaving the user and the others', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    $page->assertSee('Ada Lovelace')
        ->click(COLLABORATORS.' >> [data-slot="table-body"] tr:first-child >> text="Detach"')
        ->assertVisible('[data-slot="alert-dialog-content"]')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertDontSee('[data-slot="table-body"] >> text="Ada Lovelace"');

    expect($project->fresh()->collaborators()->count())->toBe(2)
        // Detach removes the pivot row, never the record.
        ->and(User::where('name', 'Ada Lovelace')->exists())->toBeTrue();
});

it('bulk detaches the selected collaborators', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    // TWO rows ticked individually rather than the whole page, because this
    // table declares maxSelectableRecords(2) (ADR-0071's amendment) and three
    // collaborators are attached: select-all-on-page is refused at the cap, and
    // that refusal has its own test below. What this one pins is unchanged —
    // that a bulk detach removes the pivots it claimed and no records.
    $page->click(COLLABORATORS.' >> [data-slot="table-select-row"] >> nth=0')
        ->click(COLLABORATORS.' >> [data-slot="table-select-row"] >> nth=1')
        ->click(COLLABORATORS.' >> [data-slot="table-bulk-actions"]')
        ->click('text="Detach selected"')
        ->assertVisible('[data-slot="alert-dialog-content"]')
        ->click('[data-slot="alert-dialog-action"]');

    expect($project->fresh()->collaborators()->count())->toBe(1)
        ->and(User::whereIn('name', ['Ada Lovelace', 'Grace Hopper', 'Alan Turing'])->count())->toBe(3);
});

it('edits the pivot role through the row action, writing the pivot and not the user', function () {
    $project = collaboratorProject();
    $ada = User::where('name', 'Ada Lovelace')->firstOrFail();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    $page->click(COLLABORATORS.' >> [data-slot="table-body"] tr:first-child >> text="Edit role"')
        ->assertVisible('[data-slot="dialog-content"]')
        // The prefill merged the pivot's attributes flat beside the record's,
        // so the select already holds the current role.
        ->assertSee('Editor')
        ->click('[data-slot="dialog-content"] [data-slot="select-trigger"]')
        // Scoped: the project form above carries a field labelled "Owner" too.
        ->click('[data-slot="select-content"] >> text="Owner"')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]');

    expect($project->fresh()->collaborators()->whereKey($ada->id)->first()?->pivot->role)->toBe('owner')
        ->and($ada->fresh()->name)->toBe('Ada Lovelace');
});

// The MorphToMany half (D7), on the same page.

it('attaches a label over a morph pivot and shows its note', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));
    $page->script(RECORD_ATTACH_BODIES_JS);

    $page->click(LABELS_CARD.' >> text="Attach"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->click('[data-oriel-select="recordId"] input')
        ->fill('[data-oriel-select="recordId"] input', 'Research')
        ->waitForText('Research', 8)
        ->click('[data-oriel-select-listbox] >> text="Research"')
        ->fill('[data-slot="dialog-content"] [placeholder="Why this label applies"]', 'Follow up next week')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSee('Follow up next week');

    // Research was attached to a TASK in the seeder, so its presence in this
    // picker is the morph-type property: the exclusion only sees rows whose
    // morph type is this parent's.
    $research = Label::where('name', 'Research')->firstOrFail();

    expect($project->fresh()->labels()->whereKey($research->id)->first()?->pivot->note)
        ->toBe('Follow up next week');
});

it('renders three relation tables on one page without their state colliding', function () {
    $project = collaboratorProject();

    $page = visit("/oriel-projects/{$project->id}/edit");

    // ADR-0037 T1 at three tables rather than two, which is what this demo adds
    // to the shipped pin: each carries its own identity, so no two share a key.
    $page->assertSee('Tasks')
        ->assertSee('Collaborators')
        ->assertSee('Labels')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();
});

it('renders the collaborators table in dark mode', function () {
    $project = collaboratorProject();

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inDarkMode())
        ->assertSee('Ada Lovelace')
        ->assertNoAccessibilityIssues();
});

// ---- ADR-0071: modifyUngroupedRecordActionsUsing() ----
//
// The labels relation manager gives every UNGROUPED row action the same house
// style through the modifier. What is asserted is the rendered VARIANT, because
// that is the visible thing the modifier changed; asserting that the closure
// ran would pass on a closure whose effect never reached the DOM.
it('applies a house style to every ungrouped row action, and reaches the grouped ones through neither', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    $variants = json_decode((string) $page->script(<<<'JS'
        (() => {
            const card = [...document.querySelectorAll('[data-slot="card"]')]
                .find((c) => c.textContent.includes('Labels'));
            const cells = [...card.querySelectorAll('[data-slot="table-row-actions"] [data-variant]')];
            return JSON.stringify(cells.map((c) => c.getAttribute('data-variant')));
        })()
    JS), true);

    // Both of this table's row actions are ungrouped, so both carry the style.
    expect($variants)->not->toBeEmpty();
    expect(array_unique($variants))->toBe(['link']);

    // The control, on the same page: the collaborators table declares no
    // modifier, so its own row actions keep the default variant. Without this,
    // "every action is a link" would pass just as happily on a renderer that
    // had started drawing every row action as a link.
    $others = json_decode((string) $page->script(<<<'JS'
        (() => {
            const card = [...document.querySelectorAll('[data-slot="card"]')]
                .find((c) => c.textContent.includes('Collaborators'));
            const cells = [...card.querySelectorAll('[data-slot="table-row-actions"] [data-variant]')];
            return JSON.stringify(cells.map((c) => c.getAttribute('data-variant')));
        })()
    JS), true);

    expect($others)->not->toBeEmpty();
    expect($others)->not->toContain('link');

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------------------
// ADR-0071's three table-level members, built by that record's amendment and
// dogfooded on the two pivot tables this file already drives.
//
// The POSITION assertions are rule 3(c) territory: the property under test is
// painted position, so they read a left edge and a cell index rather than a
// presence. Presence passed on the old renderer too — it just put the cell at
// the other end of the row.
// ---------------------------------------------------------------------------

/**
 * The labels table's first body row, cell by cell: what each cell holds and
 * where it is painted. `:has-text()` is a Playwright selector rather than a CSS
 * one, so the card is found by its own content the way every other script probe
 * in this suite finds one, and a missing card answers a sentinel rather than an
 * empty list.
 */
const LABELS_ROW_CELLS_JS = <<<'JS'
    (function () {
        var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
            .find(function (element) { return /Labels/.test(element.querySelector('[data-slot="card-title"]')?.textContent || ''); });

        if (card === undefined) {
            return null;
        }

        var row = card.querySelector('tbody tr');

        if (row === null) {
            return null;
        }

        return Array.from(row.children).map(function (cell) {
            return {
                slot: cell.getAttribute('data-slot') || '',
                hasCheckbox: cell.querySelector('[data-slot="table-select-row"]') !== null,
                text: (cell.textContent || '').trim(),
                left: Math.round(cell.getBoundingClientRect().left),
            };
        });
    })()
JS;

/**
 * The Tasks card's per-page control count, which is the positive control for the
 * labels table's missing bar. Keyed on the card's own TITLE rather than on a row
 * title, because this file's fixture names its task differently from the reorder
 * suite's and a probe that cannot find its card answers -1 rather than 0.
 */
const TASKS_PAGINATION_JS = <<<'JS'
    (function () {
        var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
            .find(function (element) { return /Tasks/.test(element.querySelector('[data-slot="card-title"]')?.textContent || ''); });

        return card === undefined ? -1 : card.querySelectorAll('[data-slot="table-per-page"]').length;
    })()
JS;

/** Whether the labels card paints a pagination bar at all. */
const LABELS_PAGINATION_JS = <<<'JS'
    (function () {
        var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
            .find(function (element) { return /Labels/.test(element.querySelector('[data-slot="card-title"]')?.textContent || ''); });

        if (card === undefined) {
            return 'NO CARD';
        }

        return {
            perPage: card.querySelectorAll('[data-slot="table-per-page"]').length,
            nav: card.querySelectorAll('nav').length,
        };
    })()
JS;

it('paints no pagination bar on the labels table, and still paints one on the tasks table beside it', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // The whole bar goes as ONE unit: the per-page selector leaves with the
    // page links rather than being left behind on its own, which is the shape
    // Filament's own view has because it derives the bar from the record set's
    // runtime type.
    expect($page->script(LABELS_PAGINATION_JS))->toBe(['perPage' => 0, 'nav' => 0]);

    // The positive control, and it is on the same page: the Tasks card in the
    // same edit view still paginates, so "no bar" is this table's decision and
    // not a renderer that stopped drawing bars.
    expect($page->script(TASKS_PAGINATION_JS))->toBe(1);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('paints the labels row actions AHEAD of the data cells and behind the checkbox', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $cells = $page->script(LABELS_ROW_CELLS_JS);

    expect($cells)->not->toBeNull();

    // before-columns, spelled out: the checkbox leads, the actions follow it,
    // and the data cells come last. The checkbox NOT moving is half the
    // decision — it is why after-cells is refused rather than shipped.
    expect($cells[0]['hasCheckbox'])->toBeTrue()
        ->and($cells[1]['slot'])->toBe('table-row-actions')
        ->and($cells[2]['text'])->toBe('Backend');

    // And PAINTED, not merely ordered in the DOM: each cell's left edge sits to
    // the left of the next one's, so the reading order and the visual order
    // agree. A CSS reordering would have passed the index assertions above.
    expect($cells[0]['left'])->toBeLessThan($cells[1]['left'])
        ->and($cells[1]['left'])->toBeLessThan($cells[2]['left']);
});

it('refuses the checkbox past the collaborators cap, and says why on the control itself', function () {
    // Three collaborators, a cap of two. Every state the cap has is reachable
    // without touching the fixture.
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $rows = COLLABORATORS.' >> [data-slot="table-select-row"]';

    // The positive control FIRST: below the cap the third row is tickable and
    // named the ordinary way. Without it, every refusal below would pass on a
    // checkbox that was simply broken.
    $page->assertAttribute($rows.' >> nth=2', 'aria-label', 'Select row')
        ->assertEnabled($rows.' >> nth=2');

    $page->click($rows.' >> nth=0')->click($rows.' >> nth=1');

    $page->assertSeeIn(COLLABORATORS, '2 selected')
        // At the cap the third control stops working AND EXPLAINS ITSELF, which
        // is the deliberate divergence: Filament leaves it bare, with no lang
        // string, no title attribute and no tooltip anywhere near it.
        ->assertDisabled($rows.' >> nth=2')
        ->assertAttribute($rows.' >> nth=2', 'aria-label', 'Selection limit reached, 2 maximum')
        ->assertAttribute($rows.' >> nth=2', 'title', 'Selection limit reached, 2 maximum')
        // Untelling is still allowed: a click that only removes cannot exceed a
        // maximum, and refusing it would trap a reader who overshot.
        ->assertEnabled($rows.' >> nth=0')
        // And select-all-on-page is refused ALL OR NOTHING rather than ticking
        // as many as fit, which is Filament's shape: three rows on this page
        // and a cap of two, so the control never becomes usable here. This is
        // where this table's select-page coverage now lives.
        ->assertDisabled(COLLABORATORS.' >> [data-slot="table-select-page"]')
        ->assertAttribute(COLLABORATORS.' >> [data-slot="table-select-page"]', 'aria-label', 'Selection limit reached, 2 maximum')
        ->assertNoJavaScriptErrors();

    // The scan runs on the SETTLED state, after the clicks, because a disabled
    // control is a contrast target of its own.
    $page->assertNoAccessibilityIssues();
});

/**
 * Clicks the Collaborators card's THIRD row checkbox through the DOM. Scoped to
 * that card by its own title, because three tables on the project edit page
 * render a `table-select-row` and the Tasks one navigates on a row click, so a
 * document-wide index sends the page somewhere else entirely.
 */
const COLLABORATORS_THIRD_BOX_CLICK_JS = <<<'JS'
    (function () {
        var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
            .find(function (element) { return /Collaborators/.test(element.querySelector('[data-slot="card-title"]')?.textContent || ''); });

        if (card === undefined) {
            return 'NO CARD';
        }

        var boxes = card.querySelectorAll('[data-slot="table-select-row"]');

        if (boxes.length < 3) {
            return 'TOO FEW ROWS';
        }

        boxes[2].click();

        return boxes[2].disabled ? 'REFUSED' : 'ACCEPTED';
    })()
JS;

it('posts a selection no larger than the cap, which is the property the client is responsible for', function () {
    // RULE 9. What the cap does is refuse a CLICK, and a server that resolved a
    // capped selection correctly would paint an identical table either way, so
    // the property under test is the BODY the client sends. A cap enforced only
    // by disabling a checkbox would still let a stale or scripted selection post
    // three keys, and the DOM would look the same.
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));
    $page->script(RECORD_ATTACH_BODIES_JS);

    $rows = COLLABORATORS.' >> [data-slot="table-select-row"]';

    // THREE attempts, and that is what makes this a cap pin rather than an echo
    // of the clicks: without the cap the third would land and the body below
    // would carry three keys. The third goes through the DOM because Playwright
    // refuses to click a disabled control at all, and it is scoped to THIS card
    // rather than to the document, since three tables on this page render a
    // `table-select-row` and one of them navigates on a row click.
    $page->click($rows.' >> nth=0')->click($rows.' >> nth=1');

    $page->script(COLLABORATORS_THIRD_BOX_CLICK_JS);

    $page->assertSeeIn(COLLABORATORS, '2 selected');

    $page->click(COLLABORATORS.' >> [data-slot="table-bulk-actions"]')
        ->click('text="Detach selected"')
        ->assertVisible('[data-slot="alert-dialog-content"]')
        ->click('[data-slot="alert-dialog-action"]');

    $bodies = $page->script('window.__orielBodies')[0];
    $detach = collect($bodies)->first(fn (string $body): bool => str_contains($body, 'records'));

    expect($detach)->not->toBeNull();

    $payload = json_decode((string) $detach, true);

    expect($payload['mode'])->toBe('explicit')
        ->and($payload['records'])->toHaveCount(2)
        // And the server agreed: one pivot survives, so the two keys the body
        // carried are the two the write acted on.
        ->and($project->fresh()->collaborators()->count())->toBe(1);
});

it('submits a row action from its NEW leading cell, carrying the same row key it always did', function () {
    // SUBMIT NEUTRALITY. Moving a control is chrome, and chrome must not change
    // what the control sends: the row action's url carries {key}, substituted per
    // row, and a relocated cell that lost its row context would post against the
    // wrong record or against none. Rule 9 again, because the server paints the
    // same table either way.
    $project = collaboratorProject();
    $label = $project->labels()->firstOrFail();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));
    $page->script(RECORD_ATTACH_BODIES_JS);

    // Reached through the LEADING cell, which is where this table now puts it.
    $page->click(LABELS_CARD.' >> [data-slot="table-row-actions"] >> text="Edit note"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] [placeholder="Why this label applies"]', 'Rewritten from the leading cell')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]');

    $bodies = $page->script('window.__orielBodies')[0];

    expect(collect($bodies)->contains(fn (string $body): bool => str_contains($body, 'Rewritten from the leading cell')))->toBeTrue();

    // And the write landed on THIS pivot rather than on another row's.
    expect($project->fresh()->labels()->firstOrFail()->pivot->note)->toBe('Rewritten from the leading cell')
        ->and($label->fresh()->name)->toBe($label->name);
});

/**
 * ADR-0071 amendment 2's `recordActionsAlignment()`, and rule 3(c) makes this a
 * GEOMETRY assertion rather than a class one. A class assertion passes on a
 * table whose buttons did not move, which is exactly the failure ADR-0071
 * measured when `text-align` on the cell turned out to be inert against the flex
 * row inside it.
 *
 * The measurement is the buttons' own centre against their CELL's centre, not
 * against the viewport: the cell's width is the thing that varies between
 * tables, and centring is a claim about the cell.
 */
const ACTIONS_GEOMETRY_JS = <<<'JS'
    (function () {
        var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
            .find(function (element) { return /Collaborators/.test(element.querySelector('[data-slot="card-title"]')?.textContent || ''); });

        if (card === undefined) {
            return JSON.stringify(null);
        }

        var cell = card.querySelector('tbody tr [data-slot="table-row-actions"]');

        if (cell === null) {
            return JSON.stringify(null);
        }

        var row = cell.querySelector('div.flex');
        var buttons = Array.from(row.children);

        if (buttons.length === 0) {
            return JSON.stringify(null);
        }

        // The FLEX ROW is not the thing that moves. It is a block-level flex
        // container, so it fills the cell's content box whatever the
        // justification is, and measuring it answers the same numbers for
        // every alignment. The BUTTONS are what move, so the slack is measured
        // between the row's edges and its first and last child.
        var rowBox = row.getBoundingClientRect();
        var first = buttons[0].getBoundingClientRect();
        var last = buttons[buttons.length - 1].getBoundingClientRect();

        return JSON.stringify({
            trackWidth: Math.round(rowBox.width),
            contentWidth: Math.round(last.right - first.left),
            leftGap: Math.round(first.left - rowBox.left),
            rightGap: Math.round(rowBox.right - last.right),
        });
    })()
JS;

it('centres the row actions inside their cell, measured rather than asserted by class', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    // Settle first: the region renders after the page shell, and a probe that
    // runs before it answers null, which reads as a geometry failure.
    $page->assertVisible(COLLABORATORS.' >> tbody tr >> nth=0 >> [data-slot="table-row-actions"]');

    $geometry = json_decode((string) $page->script(ACTIONS_GEOMETRY_JS), true);

    expect($geometry)->not->toBeNull();

    // POSITIVE CONTROL FIRST, and it is what makes the rest meaningful: the
    // track must actually be WIDER than the buttons, or every alignment paints
    // identically and the assertions below are vacuous. This is also the very
    // slack the paired trailing-cell shrink is about, recorded here as a
    // measurement rather than as prose.
    expect($geometry['trackWidth'])->toBeGreaterThan($geometry['contentWidth'] + 20);

    // Centred: the slack is split evenly. Tolerance of 2px absorbs sub-pixel
    // rounding and nothing else — an end-aligned row would put the whole slack
    // on the left, and a start-aligned one the whole of it on the right.
    expect(abs($geometry['leftGap'] - $geometry['rightGap']))->toBeLessThanOrEqual(2);

    // And each gap is a real share of the slack rather than zero, which is the
    // assertion that fails if the class landed on the inert <td> instead of on
    // the flex row.
    expect($geometry['leftGap'])->toBeGreaterThan(10)
        ->and($geometry['rightGap'])->toBeGreaterThan(10);
});

/**
 * The trailing actions cell's SHRINK (the tenth election's bundle 3), and its
 * gate. ADR-0071 shrank the leading cell alone and left the trailing one
 * deliberately, and the shrink's own filing assumed `recordActionsAlignment()`
 * would be the escape hatch for a consumer the repaint reached. Measuring that
 * assumption killed it: a shrunk cell has NO free track, so every `justify-*`
 * value inside it paints identically, and shrinking the trailing branch
 * unconditionally would make the setter inert on the one position that is the
 * default. So the width is gated on whether the author declared an alignment
 * at all, and this test asserts BOTH halves of that gate.
 *
 * The two halves are each other's positive control, which is why they are one
 * test rather than two. They sit on the SAME page, in the same mode, through
 * the same rendering path, and differ in exactly one input: Collaborators
 * declares `recordActionsAlignment(Alignment::Center)` and Tasks declares
 * nothing. A mutant that shrinks unconditionally fails the tracked half; a
 * mutant that shrinks nothing fails the shrunk half. Neither can pass both.
 *
 * Measured against the BUTTONS, never the flex row, for the reason the test
 * above records: the row fills the cell's content box for every alignment
 * alike, so a row measurement cannot fail.
 */
const ACTIONS_WIDTH_GATE_JS = <<<'JS'
    (function () {
        function measure(title) {
            var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
                .find(function (element) {
                    return new RegExp(title).test(element.querySelector('[data-slot="card-title"]')?.textContent || '');
                });

            if (card === undefined) {
                return null;
            }

            var cell = card.querySelector('tbody tr [data-slot="table-row-actions"]');
            var table = card.querySelector('table');

            if (cell === null || table === null) {
                return null;
            }

            var buttons = Array.from(cell.querySelector('div.flex').children);

            if (buttons.length === 0) {
                return null;
            }

            var cellBox = cell.getBoundingClientRect();
            var first = buttons[0].getBoundingClientRect();
            var last = buttons[buttons.length - 1].getBoundingClientRect();
            var padding = parseFloat(getComputedStyle(cell).paddingLeft) + parseFloat(getComputedStyle(cell).paddingRight);

            return {
                cellWidth: Math.round(cellBox.width),
                contentWidth: Math.round(last.right - first.left),
                // What the cell spends on nothing: its own width less the
                // buttons it exists to hold, less its declared padding.
                slack: Math.round(cellBox.width - (last.right - first.left) - padding),
                tableWidth: Math.round(table.getBoundingClientRect().width),
                buttons: buttons.length,
            };
        }

        return JSON.stringify({ shrunk: measure('Tasks'), tracked: measure('Collaborators') });
    })()
JS;

it('shrinks a trailing actions cell that declared no alignment, and keeps the track for one that did', function () {
    $project = collaboratorProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"));

    // Settle both regions before probing: a region that has not rendered
    // answers null, which reads as a geometry failure rather than as a race.
    $page->assertVisible(COLLABORATORS.' >> tbody tr >> nth=0 >> [data-slot="table-row-actions"]')
        ->assertVisible('[data-slot="card"]:has-text("Tasks") >> tbody tr >> nth=0 >> [data-slot="table-row-actions"]');

    $geometry = json_decode((string) $page->script(ACTIONS_WIDTH_GATE_JS), true);

    expect($geometry['shrunk'])->not->toBeNull()
        ->and($geometry['tracked'])->not->toBeNull();

    // Both tables are the same width, so every difference below belongs to the
    // CELL rather than to the table it sits in.
    expect($geometry['shrunk']['tableWidth'])->toBe($geometry['tracked']['tableWidth']);

    // THE SHRINK. Tasks declares no alignment, so its actions cell is worth
    // only the buttons it holds: once its own padding is taken out there is
    // essentially nothing left over. Before this shipped the same cell measured
    // 195px for 103px of buttons, spending 84px on nothing.
    expect($geometry['shrunk']['slack'])->toBeLessThanOrEqual(4);

    // THE GATE, and it is the half a naive shrink breaks. Collaborators asked
    // for centring, which is a claim about a track, so the track survives. This
    // is a real share of the cell rather than a rounding artefact.
    expect($geometry['tracked']['slack'])->toBeGreaterThan(100);

    // And the two together: the gated cell is materially wider than the shrunk
    // one for the same reason, stated as one number so a single-sided mutant
    // cannot slip through on tolerances.
    expect($geometry['tracked']['cellWidth'] - $geometry['shrunk']['cellWidth'])->toBeGreaterThan(100);

    $page->assertNoJavaScriptErrors();
});
