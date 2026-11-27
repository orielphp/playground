<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

/**
 * Record reordering in a browser, both input paths.
 *
 * What is asserted is the request, not the resulting rows. The server re-serializes the same table
 * either way, so a DOM assertion passes just as happily against a feature that moved rows client
 * side and never posted anything.
 *
 * And the database, for the permute: what distinguishes a permutation from v5's 1..N renumbering
 * is what happens to rows the reader never saw, and no amount of looking at the visible order can
 * see it.
 */

/**
 * Records the body and URL of every non-visit request. Both transports, because Precognition rides
 * fetch while Inertia's client rides XHR, and a probe on one is blind to the other. Idempotent:
 * re-wrapping an already-wrapped send captures the wrapper as the original and recurses.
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

/** The live-region text inside the Tasks card, located by a seeded task title. */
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

it('posts the full ordered key list when a POINTER moves a row, and persists it', function () {
    $project = reorderSeedTasks();

    $page = showManagers(withoutMotion(visit(reorderModeUrl($project))->inLightMode()));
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
    // The announcement paints before the PATCH is answered, so the write is waited on itself.
    eventually(fn () => expect(reorderTitlesByPosition($project->fresh()))->toBe(['Task 02', 'Task 01', 'Task 03', 'Task 04']));
    expect(array_values(reorderPositionsByTitle($project->fresh())))->toBe([20, 10, 30, 40]);

    $page->assertNoJavaScriptErrors();
});

it('posts the same claim from a KEYBOARD-ONLY reorder, with no pointer involved at all', function () {
    // The accessibility floor: v5 has no keyboard, switch-control or screen-reader path to
    // reordering a record at all. Everything here is keys on the grip, exactly as the column
    // reorder is driven.
    $project = reorderSeedTasks();

    $page = showManagers(withoutMotion(visit(reorderModeUrl($project))->inLightMode()));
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

    eventually(fn () => expect(reorderTitlesByPosition($project->fresh()))->toBe(['Task 02', 'Task 03', 'Task 01', 'Task 04']));

    $page->assertNoJavaScriptErrors();
});

it('announces each phase into a live region that existed before the text did', function () {
    $project = reorderSeedTasks();

    $page = showManagers(withoutMotion(visit(reorderModeUrl($project))->inLightMode()));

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

it('passes axe in every drag state, in both modes', function () {
    $project = reorderSeedTasks();
    $firstId = $project->tasks()->orderBy('id')->first()->id;

    foreach ([true, false] as $light) {
        $visit = visit(reorderModeUrl($project));
        $page = showManagers(withoutMotion($light ? $visit->inLightMode() : $visit->inDarkMode()));

        $handle = '[data-oriel-row-key="'.$firstId.'"] [data-oriel-row-reorder-handle]';

        $page->assertNoAccessibilityIssues();

        // A row is grabbed and the keyboard owns it. A bg-muted lift indicator takes the
        // destructive row action's contrast to 4.17:1, so the indicator is an outline, which
        // changes no computed contrast at all.
        $page->keys($handle, 'Space')->assertSee('Grabbed');
        $page->assertNoAccessibilityIssues();

        $page->keys($handle, 'ArrowDown')->assertSee('Moved');
        $page->assertNoAccessibilityIssues();

        $page->keys($handle, 'Space')->assertSee('Dropped');
        $page->assertNoAccessibilityIssues();

        $page->assertNoJavaScriptErrors();
    }
});
