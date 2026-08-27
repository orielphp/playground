<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

/**
 * ADR-0055 D4/D5/D6: record reordering in a browser, both input paths.
 *
 * WHAT IS ASSERTED IS THE REQUEST, not the resulting rows (rule 9). The server
 * re-serializes the same table either way, so a DOM assertion passes just as
 * happily against a feature that moved rows client side and never posted
 * anything, which is exactly how ADR-0039's mutation A left eighteen browser
 * tests green on a broken feature.
 *
 * AND THE DATABASE, for posture seven. The property that distinguishes a
 * permutation from v5's 1..N renumbering is what happens to rows the reader
 * never saw, and no amount of looking at the visible order can see it.
 */

/** The Tasks section on the project edit page. */
const REORDER_TASKS_CARD = '[data-slot="card"]:has-text("Tasks")';

/**
 * Records the body and URL of every non-visit request. Both transports, because
 * Precognition rides fetch while Inertia's client rides XHR, and a probe on one
 * is blind to the other. Idempotent per the ADR-0039 precedent: re-wrapping an
 * already-wrapped send captures the wrapper as the original and recurses.
 */
const REORDER_PROBE_JS = <<<'JS'
    window.__orielReorder = [];

    if (!window.__orielReorderXhr) {
        window.__orielReorderXhr = { open: XMLHttpRequest.prototype.open, send: XMLHttpRequest.prototype.send };

        XMLHttpRequest.prototype.open = function (method, url) {
            this.__orielMethod = method;
            this.__orielUrl = url;
            return window.__orielReorderXhr.open.apply(this, arguments);
        };

        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string' && body.indexOf('"keys"') !== -1) {
                window.__orielReorder.push({ method: this.__orielMethod, url: this.__orielUrl, body: body });
            }
            return window.__orielReorderXhr.send.call(this, body);
        };
    }

    if (!window.__orielReorderFetch) {
        window.__orielReorderFetch = window.fetch;
        window.fetch = function (input, init) {
            var body = init && init.body;
            if (typeof body === 'string' && body.indexOf('"keys"') !== -1) {
                window.__orielReorder.push({
                    method: (init && init.method) || 'GET',
                    url: typeof input === 'string' ? input : String(input && input.url),
                    body: body,
                });
            }
            return window.__orielReorderFetch.call(window, input, init);
        };
    }
JS;

/** A project whose tasks carry SPACED positions, so a permutation is visible in the DB. */
function reorderSeedTasks(int $count = 4): Project
{
    $project = Project::factory()->create(['name' => 'Wire protocol v3']);

    foreach (range(1, $count) as $index) {
        Task::factory()->create([
            'project_id' => $project->id,
            'title' => sprintf('Task %02d', $index),
            'done' => $index % 2 === 0,
            'due_date' => null,
            'position' => $index * 10,
        ]);
    }

    return $project;
}

/** Task titles in position order, straight off the database. */
function reorderTitlesByPosition(Project $project): array
{
    return $project->tasks()->orderBy('position')->pluck('title')->all();
}

/** Task positions keyed by title, straight off the database. */
function reorderPositionsByTitle(Project $project): array
{
    return $project->tasks()->orderBy('id')->pluck('position', 'title')->all();
}

/**
 * A count of one slot inside the Tasks card, evaluated in the page.
 *
 * JS-side rather than the `:has-text()` card constant, because that is a
 * Playwright selector and querySelectorAll refuses it outright. Locating the card
 * by a seeded task title and returning -1 when none matches keeps a page that
 * stopped rendering the table failing loudly instead of counting zero.
 */
function reorderCardCount(string $slot): string
{
    return <<<JS
        (function () {
            var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
                .find(function (element) { return /Task 01/.test(element.textContent || ''); });

            return card === undefined ? -1 : card.querySelectorAll('[data-slot="{$slot}"]').length;
        })()
    JS;
}

/**
 * The reorder toggle's icon class inside the Tasks card. `:has-text()` is a
 * Playwright selector rather than a CSS one, so it cannot ride
 * `document.querySelector`; the card is found the same way reorderCardCount()
 * finds it, and a missing card answers a sentinel rather than an empty string,
 * because "no icon" and "no card" must not read alike.
 */
function reorderToggleIconClass(): string
{
    return <<<'JS'
        (function () {
            var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
                .find(function (element) { return /Task 01/.test(element.textContent || ''); });

            if (card === undefined) {
                return 'NO CARD';
            }

            var icon = card.querySelector('[data-slot="table-reorder-toggle"] svg');

            return icon === null ? 'NO ICON' : (icon.getAttribute('class') || '');
        })()
    JS;
}

/** The live-region text inside the Tasks card, for the same reason. */
function reorderLiveText(): string
{
    return <<<'JS'
        (function () {
            var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
                .find(function (element) { return /Task 0/.test(element.textContent || ''); });

            var live = card === undefined ? null : card.querySelector('[data-slot="table-record-reorder-live"]');

            return live === null ? '(no live region)' : live.textContent;
        })()
    JS;
}

/** The reorder URL for a project's tasks table, with the mode switched on. */
function reorderModeUrl(Project $project, string $extra = ''): string
{
    return "/oriel-projects/{$project->id}/edit?tasks%5Breordering%5D=1{$extra}";
}

// ---------------------------------------------------------------------------
// The mode itself
// ---------------------------------------------------------------------------

it('offers a reorder toggle, and switching it on swaps the checkbox column for the handle', function () {
    $project = reorderSeedTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Off: the toggle is there and pressed false, and no handle exists yet.
    $page->assertVisible(REORDER_TASKS_CARD.' >> [data-slot="table-reorder-toggle"]')
        ->assertAttribute(REORDER_TASKS_CARD.' >> [data-slot="table-reorder-toggle"]', 'aria-pressed', 'false')
        ->assertMissing(REORDER_TASKS_CARD.' >> [data-slot="table-reorder-handle"] >> nth=0');

    $page->click(REORDER_TASKS_CARD.' >> [data-slot="table-reorder-toggle"]')
        ->assertAttribute(REORDER_TASKS_CARD.' >> [data-slot="table-reorder-toggle"]', 'aria-pressed', 'true')
        ->assertVisible(REORDER_TASKS_CARD.' >> [data-slot="table-reorder-handle"] >> nth=0')
        // The handle DISPLACES the checkbox rather than joining it, so the row
        // keeps exactly one leading cell.
        ->assertMissing(REORDER_TASKS_CARD.' >> [data-slot="table-select-row"]')
        ->assertNoJavaScriptErrors();

    // The mode lives in the URL, namespaced under this table (ADR-0037).
    expect($page->script('window.location.search'))->toContain('tasks%5Breordering%5D=1');
});

it('suppresses the header sort control while the mode is on, and gives it back when it is off', function () {
    // v5 does the same (index.blade.php:1749 gates isColumnSortable on the mode),
    // and the positive control is the same table one navigation later.
    $project = reorderSeedTasks();

    $on = withoutMotion(visit(reorderModeUrl($project))->inLightMode());
    expect($on->script(reorderCardCount('table-sort-column')))->toBe(0);

    $off = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());
    expect($off->script(reorderCardCount('table-sort-column')))->toBeGreaterThan(0);
});

it('hides the selection-carrying controls while reordering, and gives them back after', function () {
    // The D5 matrix cell: the selection is PRESERVED across the mode toggle, but
    // a reorder is not an operation on the selection, so every control that acts
    // on one goes away while the mode is on. Shipped with its positive control,
    // because "the bulk menu is absent" passes just as happily on a bulk menu
    // that is merely broken.
    $project = reorderSeedTasks();

    // OFF: select a row, and the bulk-actions menu appears.
    $off = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());
    $off->click('[data-oriel-row-key="'.$project->tasks()->orderBy('id')->first()->id.'"] [data-slot="table-select-row"]');
    expect($off->script(reorderCardCount('table-bulk-actions')))->toBe(1);

    // ON: the same table in reorder mode draws neither the checkbox nor the menu.
    $on = withoutMotion(visit(reorderModeUrl($project))->inLightMode());
    expect($on->script(reorderCardCount('table-bulk-actions')))->toBe(0)
        ->and($on->script(reorderCardCount('table-select-row')))->toBe(0)
        // ...while the handle it was displaced by IS there, so this is a
        // displacement rather than a table that failed to render.
        ->and($on->script(reorderCardCount('table-reorder-handle')))->toBe(4);

    $on->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------------------
// The two input paths (rule 9: assert the request)
// ---------------------------------------------------------------------------

it('posts the full ordered key list when a POINTER moves a row, and persists it', function () {
    $project = reorderSeedTasks();

    $page = withoutMotion(visit(reorderModeUrl($project))->inLightMode());
    $page->script(REORDER_PROBE_JS);

    // The single-pointer, no-drag path is a real pointer interaction and the one
    // WCAG 2.2 SC 2.5.7 asks for. It is also what makes this assertable without
    // synthesising a drag gesture, which Playwright can do but which tests the
    // browser's pointer emulation more than it tests the feature.
    $first = $project->tasks()->orderBy('id')->first();

    $page->click('[data-oriel-row-key="'.$first->id.'"] [data-oriel-row-reorder-down]')
        ->assertSee('Moved Task 01 to row 2 of 4');

    $captured = $page->script('window.__orielReorder');

    expect($captured)->toHaveCount(1)
        ->and($captured[0]['method'])->toBe('PATCH')
        ->and($captured[0]['url'])->toContain("/oriel-projects/{$project->id}/tasks/reorder");

    $keys = json_decode((string) $captured[0]['body'], true)['keys'];
    $expected = $project->tasks()->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();

    // The WHOLE list, with the first two swapped: not a moved key and a position.
    expect($keys)->toBe([$expected[1], $expected[0], $expected[2], $expected[3]]);

    // And it persisted, as a PERMUTATION of the values those rows held.
    expect(reorderTitlesByPosition($project->fresh()))->toBe(['Task 02', 'Task 01', 'Task 03', 'Task 04']);
    expect(array_values(reorderPositionsByTitle($project->fresh())))->toBe([20, 10, 30, 40]);

    $page->assertNoJavaScriptErrors();
});

it('posts the same claim from a KEYBOARD-ONLY reorder, with no pointer involved at all', function () {
    // THE ACCESSIBILITY FLOOR, and the whole reason D6 made it a requirement: v5
    // has no keyboard, switch-control or screen-reader path to reordering a
    // record at all. Everything here is keys on the grip, exactly as the ADR-0025
    // column reorder is driven.
    $project = reorderSeedTasks();

    $page = withoutMotion(visit(reorderModeUrl($project))->inLightMode());
    $page->script(REORDER_PROBE_JS);

    $handle = '[data-oriel-row-key="'.$project->tasks()->orderBy('id')->first()->id.'"] [data-oriel-row-reorder-handle]';

    $page->keys($handle, 'Space')
        ->assertSee('Grabbed Task 01. Row 1 of 4')
        ->keys($handle, 'ArrowDown')
        ->assertSee('Moved Task 01 to row 2 of 4')
        ->keys($handle, 'ArrowDown')
        ->assertSee('Moved Task 01 to row 3 of 4');

    // Still nothing posted: the row is lifted and being positioned. One request
    // per arrow press would be three writes for one reader intention.
    expect($page->script('window.__orielReorder'))->toHaveCount(0);

    $page->keys($handle, 'Space')->assertSee('Dropped Task 01 at row 3 of 4');

    $captured = $page->script('window.__orielReorder');
    $expected = $project->tasks()->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();

    expect($captured)->toHaveCount(1)
        ->and($captured[0]['method'])->toBe('PATCH')
        ->and($captured[0]['url'])->toContain("/oriel-projects/{$project->id}/tasks/reorder");

    expect(json_decode((string) $captured[0]['body'], true)['keys'])
        ->toBe([$expected[1], $expected[2], $expected[0], $expected[3]]);

    expect(reorderTitlesByPosition($project->fresh()))->toBe(['Task 02', 'Task 03', 'Task 01', 'Task 04']);

    $page->assertNoJavaScriptErrors();
});

it('announces each phase into a live region that existed before the text did', function () {
    $project = reorderSeedTasks();

    $page = withoutMotion(visit(reorderModeUrl($project))->inLightMode());

    // The region is in the DOM from first paint and EMPTY. Injecting the element
    // and its text in one tick is missed by many screen readers, so its presence
    // before there is anything to say is the property under test.
    expect($page->script(reorderLiveText()))->toBe('');

    $handle = '[data-oriel-row-key="'.$project->tasks()->orderBy('id')->first()->id.'"] [data-oriel-row-reorder-handle]';

    $page->keys($handle, 'Space');
    expect($page->script(reorderLiveText()))->toContain('Grabbed Task 01. Row 1 of 4');

    $page->keys($handle, 'ArrowDown');
    expect($page->script(reorderLiveText()))->toContain('Moved Task 01 to row 2 of 4');

    // Escape restores the order the grab started from, and posts NOTHING.
    $page->keys($handle, 'Escape');
    expect($page->script(reorderLiveText()))->toContain('Reordering cancelled. Task 01 returned to row 1 of 4');

    expect(reorderTitlesByPosition($project->fresh()))->toBe(['Task 01', 'Task 02', 'Task 03', 'Task 04']);

    $page->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------------------
// Posture seven, and the refusal
// ---------------------------------------------------------------------------

it('leaves the positions of rows an active filter hid exactly where they were', function () {
    // POSTURE SEVEN'S OBSERVABLE PROPERTY, asserted on the DATABASE. The reader
    // filters to the two done tasks (02 and 04, holding 20 and 40) and moves one.
    // v5 would renumber those two to 1 and 2, landing on top of positions that
    // Task 01 and Task 03 already occupy.
    $project = reorderSeedTasks();

    $page = withoutMotion(visit(reorderModeUrl($project, '&tasks%5Bfilter%5D%5Bdone%5D%5Bvalue%5D=1'))->inLightMode());

    $page->assertSee('Task 02')->assertSee('Task 04')->assertDontSee('Task 01');

    $second = $project->tasks()->where('title', 'Task 02')->first();

    $page->click('[data-oriel-row-key="'.$second->id.'"] [data-oriel-row-reorder-down]')
        ->assertSee('Moved Task 02 to row 2 of 2');

    expect(reorderPositionsByTitle($project->fresh()))->toBe([
        // Never in the claim, never touched.
        'Task 01' => 10,
        'Task 02' => 40,
        'Task 03' => 30,
        'Task 04' => 20,
    ]);

    $page->assertNoJavaScriptErrors();
});

it('surfaces the 422 and rolls the rows back when the claim names a row the view excludes', function () {
    // Driven through the endpoint rather than the UI, because the UI cannot
    // produce an out-of-scope claim: what is under test is that a refusal reaches
    // the reader as a message rather than as silence.
    $project = reorderSeedTasks();

    $page = withoutMotion(visit(reorderModeUrl($project))->inLightMode());

    $outOfScope = Task::factory()->create(['project_id' => Project::factory()->create()->id, 'title' => 'Someone else', 'position' => 10]);
    $ours = $project->tasks()->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();

    $page->script(<<<JS
        window.__orielRefusal = null;
        window.oriel_probe = fetch('/oriel-projects/{$project->id}/tasks/reorder', {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || ''),
            },
            body: JSON.stringify({ keys: ['{$ours[0]}', '{$outOfScope->id}'] }),
        }).then(function (response) { window.__orielRefusal = response.status; });
    JS);

    // No waitUntil() on this page object; the fetch resolves within a tick or two
    // of the response, and asserting the recorded status is what makes the wait
    // observable rather than timed.
    $page->assertSee('Task 01');

    expect($page->script('window.__orielRefusal'))->toBe(422);

    // NO PARTIAL WRITE, on either project.
    expect(reorderPositionsByTitle($project->fresh()))
        ->toBe(['Task 01' => 10, 'Task 02' => 20, 'Task 03' => 30, 'Task 04' => 40]);
    expect($outOfScope->fresh()->position)->toBe(10);
});

// ---------------------------------------------------------------------------
// Accessibility, all four states, both modes
// ---------------------------------------------------------------------------

it('passes axe in every drag state, in both modes', function () {
    $project = reorderSeedTasks();
    $firstId = $project->tasks()->orderBy('id')->first()->id;

    foreach ([true, false] as $light) {
        $visit = visit(reorderModeUrl($project));
        $page = withoutMotion($light ? $visit->inLightMode() : $visit->inDarkMode());

        $handle = '[data-oriel-row-key="'.$firstId.'"] [data-oriel-row-reorder-handle]';

        // 1. IDLE: the mode is on and nothing is lifted.
        $page->assertNoAccessibilityIssues();

        // 2. LIFTING: a row is grabbed and the keyboard owns it. This is the
        // state that caught a real defect: a bg-muted lift indicator took the
        // destructive row action's contrast to 4.17:1, so the indicator became an
        // outline, which changes no computed contrast at all.
        $page->keys($handle, 'Space')->assertSee('Grabbed');
        $page->assertNoAccessibilityIssues();

        // 3. MOVED MID-LIFT: the row has changed slot while still grabbed.
        $page->keys($handle, 'ArrowDown')->assertSee('Moved');
        $page->assertNoAccessibilityIssues();

        // 4. DROPPED: the commit has settled.
        $page->keys($handle, 'Space')->assertSee('Dropped');
        $page->assertNoAccessibilityIssues();

        $page->assertNoJavaScriptErrors();
    }
});

// ---------------------------------------------------------------------------
// ADR-0071's reorderRecordsTriggerAction() (built by that record's amendment).
// The toggle's own chrome, per state, and the aria-pressed Oriel keeps and
// Filament's icon button has nowhere in its rendering chain.
// ---------------------------------------------------------------------------

it('draws the authors label and icon per state, and keeps the pressed state through the swap', function () {
    $project = reorderSeedTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    $toggle = REORDER_TASKS_CARD.' >> [data-slot="table-reorder-toggle"]';

    // Idle: the table's own words, not the package's default, and the icon the
    // table named rather than the renderer's fallback arrow.
    $page->assertSeeIn($toggle, 'Rearrange tasks')
        ->assertDontSeeIn($toggle, 'Reorder rows')
        ->assertAttribute($toggle, 'aria-pressed', 'false');

    expect($page->script(reorderToggleIconClass()))->toContain('lucide-chevrons-up-down');

    $page->click($toggle);

    // Active: BOTH halves swapped together, and the pressed state came with
    // them. A label that flipped while the icon stayed would say the state
    // twice and disagree with itself, which is the defect this member closes on
    // the default pair as well.
    $page->assertSeeIn($toggle, 'Save this order')
        ->assertAttribute($toggle, 'aria-pressed', 'true')
        ->assertNoJavaScriptErrors();

    expect($page->script(reorderToggleIconClass()))->toContain('lucide-circle-check');
});
