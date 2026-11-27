<?php

declare(strict_types=1);

// The project form's `description` is a markdown editor, so reading and writing it means going
// through CodeMirror rather than through a textarea selector. EasyMDE hides the original textarea,
// so `fill('textarea >> nth=0')` silently targets an element the reader cannot reach and times
// out.
const MARKDOWN_SET = 'document.querySelector(".CodeMirror").CodeMirror.setValue';
const MARKDOWN_GET = 'document.querySelector(".CodeMirror").CodeMirror.getValue()';

use App\Models\Project;
use App\Models\Task;

/** A project with enough tasks to page at the relation table's perPage of 5. */
function seedProjectWithTasks(int $count = 8): Project
{
    $project = Project::factory()->create(['name' => 'Wire protocol v2']);

    foreach (range(1, $count) as $index) {
        Task::factory()->create([
            'project_id' => $project->id,
            'title' => sprintf('Task %02d', $index),
            'done' => false,
            'due_date' => null,
        ]);
    }

    return $project;
}

// The parent form's dirty state. A nested table interaction must never cost the reader their
// unsaved edits in the parent form. It types a value rather than asserting a flag, because a flag
// keeps passing through exactly the remount that loses the data.

it('keeps the parent form dirty state through a nested table pagination', function () {
    $project = seedProjectWithTasks();

    $page = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode()))
        ->assertSee('Task 01')
        // Type into the parent form WITHOUT saving.
        ->fill('[placeholder="Project name"]', 'Edited but not saved')
        // EasyMDE is imported lazily after mount, so the editor is waited for before it is written.
        ->assertPresent('.CodeMirror');

    // `description` is typed into through CodeMirror rather than through a textarea selector. A
    // field that mounts a third-party widget is exactly the kind that would lose its state to a
    // remount. It is a separate statement because script() returns the value, not the page, so a
    // chained call after it lands on null.
    $page->script(MARKDOWN_SET.'("A description in progress")');

    $page
        // Page the relation table, which is a real Inertia visit that
        // re-serializes the whole envelope, form node included.
        ->click('[data-slot="pagination-next"]')
        ->assertSee('Task 06')
        // The typed values are still there. If OrielForm ever re-seeded from
        // props, or the form node acquired a per-request key and remounted,
        // both of these would be back to the record's stored values.
        ->assertValue('[placeholder="Project name"]', 'Edited but not saved')
        ->assertScript(MARKDOWN_GET, 'A description in progress')
        ->assertNoJavaScriptErrors();
});

it('creates a task from the relation toolbar modal and shows the new row', function () {
    $project = seedProjectWithTasks(2);

    showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode()))
        ->click('New task')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] [placeholder="What needs doing"]', 'Draft the brief')
        ->click('[data-slot="dialog-content"] >> text="Create task"')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSee('Draft the brief')
        ->assertNoJavaScriptErrors();

    expect($project->tasks()->pluck('title'))->toContain('Draft the brief');
});

it('suppresses the repeated child labels geometrically, keeping the group label drawn', function () {
    // hiddenLabel() is a visibility change, so this asserts painted geometry rather than presence:
    // a suppressed label is still in the DOM carrying the dt/dd pairing, clipped to a 1px box,
    // which a presence assertion cannot tell apart from a label that renders full size.
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'checklist' => [
            'meta' => ['Owner' => 'Platform team'],
            'items' => [
                ['label' => 'Draft the protocol delta', 'state' => 'Done'],
                ['label' => 'Land the renderer adapters', 'state' => 'In progress'],
            ],
        ],
    ]);

    $page = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode()));

    // Scoped to the table repeatable specifically. The page's two other repeatables over the same
    // items demo grid()/contained(), and their child labels are not suppressed (they have no
    // heading row to defer to), so an unscoped selector counts ten labels and measures the wrong
    // ones.
    $childLabelWidths = $page->script(
        '[...document.querySelectorAll(\'[data-slot="repeatable-entry-table"] [data-slot="repeatable-entry-items"] [data-slot="entry-label"]\')]'
        .'.map((el) => Math.round(el.getBoundingClientRect().width))'
    );

    $groupLabelWidth = $page->script(
        'Math.round([...document.querySelectorAll(\'[data-slot="repeatable-entry"]\')]'
        .'.find((n) => n.querySelector(\'[data-slot="repeatable-entry-table"]\') !== null)'
        .'.querySelector(\'[data-slot="repeatable-entry-label"]\').getBoundingClientRect().width)'
    );

    expect($childLabelWidths)->toHaveCount(4)
        ->and(max($childLabelWidths))->toBeLessThanOrEqual(1)
        ->and($groupLabelWidth)->toBeGreaterThan(1);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('renders the edit page with its relation table cleanly in dark mode', function () {
    $project = seedProjectWithTasks(3);

    showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inDarkMode()))
        ->assertSee('Tasks')
        ->assertSee('Task 01')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the view page with its read-only relation table cleanly in dark mode', function () {
    $project = seedProjectWithTasks(3);

    showManagers(withoutMotion(visit("/oriel-projects/{$project->id}")->inDarkMode()))
        ->assertSee('Task 01')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The refresh effect. An inline edit does not navigate, so without it the Completed summary keeps
// the count it had before the flip.
it('recomputes the region summary after an inline toggle, without navigating', function () {
    $project = Project::factory()->create(['name' => 'Wire protocol v2']);

    foreach (range(1, 4) as $index) {
        Task::factory()->create([
            'project_id' => $project->id,
            'title' => sprintf('Task %02d', $index),
            'done' => false,
            'due_date' => null,
        ]);
    }

    $page = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode()))
        // Nothing is done yet. The label and value share a cell with no
        // separating whitespace, so the expected text has none either.
        ->assertSeeIn('[data-oriel-summary-key="done"] >> nth=0', 'Completed0')
        // The parent form is dirty before the edit, so the refresh has something
        // to preserve.
        ->fill('[placeholder="Project name"]', 'Dirty while toggling');

    $before = $page->script('window.location.href');

    $page->click('[data-slot="table-edit-checkbox"] >> nth=0')
        ->assertAttribute('[data-slot="table-edit-checkbox"] >> nth=0', 'aria-checked', 'true')
        // The summary recomputes: the effect reloaded this region alone. The
        // footer cell is targeted rather than the page text, so a stray "1"
        // anywhere else cannot make this pass.
        ->assertSeeIn('[data-oriel-summary-key="done"] >> nth=0', 'Completed1')
        // The parent form's unsaved text is still there...
        ->assertValue('[placeholder="Project name"]', 'Dirty while toggling')
        ->assertNoJavaScriptErrors();

    // ...and nothing navigated: same URL, no history entry, no page transition.
    expect($page->script('window.location.href'))->toBe($before);

    expect($project->tasks()->where('done', true)->count())->toBe(1);
});

it('renders the region and its summary cleanly in dark mode', function () {
    $project = seedProjectWithTasks(4);

    showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inDarkMode()))
        ->assertSee('Tasks')
        ->assertSee('Completed')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The browser-layer guard for the client half of the scoping. Inertia patches rather than remounts
// whenever preserveState is true, so a full reload preserves a dirty form exactly as a scoped one
// does, and dropping only:['regions.tasks'] from the region's visit would leave every other
// browser pin green. The request header is the one place the difference is observable.
it('sends the region partial header and nothing wider when the region reloads', function () {
    $project = seedProjectWithTasks();

    $page = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode()))
        ->assertSee('Task 01');

    // Record what Inertia asks for, before anything asks for it.
    $page->script(<<<'JS'
        window.__orielPartials = [];
        // Idempotent: script() may be evaluated more than once, and re-wrapping
        // an already-wrapped setter captures the wrapper as the original and
        // recurses until the stack gives out.
        if (!window.__orielHeaderProbe) {
            window.__orielHeaderProbe = XMLHttpRequest.prototype.setRequestHeader;
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                if (String(name).toLowerCase() === 'x-inertia-partial-data') {
                    window.__orielPartials.push(value);
                }
                return window.__orielHeaderProbe.call(this, name, value);
            };
        }
    JS);

    $page->click('[data-slot="pagination-next"]')->assertSee('Task 06');

    expect($page->script('window.__orielPartials'))->toBe(['regions.tasks']);
});

// The highlighting is the server's, so what these assert is that the markup arrives live (real
// elements with real colours, not escaped text), that both themes work off the one payload, and
// that the surface passes axe in each.

function projectWithPayload(): Project
{
    return Project::factory()->create([
        'name' => 'Wire protocol v2',
        'content' => "# Notes\n\nA *markdown* body.",
        'checklist' => [
            'meta' => ['Owner' => 'Platform team'],
            'items' => [['label' => 'Draft the protocol delta', 'state' => 'Done']],
        ],
    ]);
}

it('renders highlighted code on the view page, as elements rather than escaped text', function () {
    $project = projectWithPayload();

    showManagers(withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode()))
        ->assertSee('Checklist payload')
        ->assertSee('Notes as Markdown')
        // The reader sees the CODE, and never the highlighter's tags: a renderer
        // printing the prop as text would show "<pre" on the page, which is the
        // visible symptom of getting this wrong.
        ->assertSee('Platform team')
        ->assertDontSee('<pre class=')
        ->assertScript("document.querySelectorAll('.oriel-code pre.phiki').length", 2)
        ->assertScript("document.querySelectorAll('.oriel-code pre.phiki span.token').length > 5", true)
        // The JSON column defaults to the JSON grammar because its state was
        // encoded as JSON; the markdown column names its own.
        ->assertScript("document.querySelectorAll('.oriel-code pre.language-json').length", 1)
        ->assertScript("document.querySelectorAll('.oriel-code pre.language-markdown').length", 1)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('paints the code from the LIGHT theme in light mode and the DARK theme in dark mode', function () {
    // Both themes ride the one payload: the light one as inline styles and the dark one as
    // --phiki-dark-* custom properties. So this asserts computed colour in each mode, which is the
    // only way to tell a working swap from a stylesheet that never applied (presence would pass
    // either way).
    $project = projectWithPayload();

    $probe = <<<'JS'
        (function () {
            var token = document.querySelector('.oriel-code pre.phiki span.token[style*="color"]');
            var pre = document.querySelector('.oriel-code pre.phiki');

            return JSON.stringify({
                token: getComputedStyle(token).color,
                background: getComputedStyle(pre).backgroundColor,
                hasDarkVar: (pre.getAttribute('style') || '').indexOf('--phiki-dark-color') !== -1,
            });
        })()
    JS;

    // script() returns the raw JS value rather than a list of them, so it is used
    // directly: indexing it is the documented way to get null here.
    $light = json_decode((string) showManagers(withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode()))->script($probe), true);
    $dark = json_decode((string) showManagers(withoutMotion(visit("/oriel-projects/{$project->id}")->inDarkMode()))->script($probe), true);

    expect($light['hasDarkVar'])->toBeTrue()
        ->and($dark['hasDarkVar'])->toBeTrue()
        // The same element, the same payload, different painted colours.
        ->and($light['token'])->not->toBe($dark['token'])
        ->and($light['background'])->not->toBe($dark['background']);
});

it('passes accessibility over the highlighted code in dark mode too', function () {
    $project = projectWithPayload();

    showManagers(withoutMotion(visit("/oriel-projects/{$project->id}")->inDarkMode()))
        ->assertSee('Checklist payload')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('copies the raw code, and names the trigger after the entry', function () {
    // navigator.clipboard needs a secure context, so the copy itself cannot be proven by either
    // Pest layer over plain http. What is provable is the affordance and what it is pointed at, so
    // the clipboard is stubbed and the value it receives is the assertion.
    $project = projectWithPayload();

    $page = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode()));
    $page->script(<<<'JS'
        window.__copied = null;
        Object.defineProperty(navigator, 'clipboard', {
            configurable: true,
            value: { writeText: function (value) { window.__copied = value; return Promise.resolve(); } },
        });
    JS);

    $page->assertScript("document.querySelector('[data-oriel-code-copy]').getAttribute('aria-label')", 'Copy Checklist payload')
        ->click('[data-oriel-code-copy]')
        // The RAW code, not the markup the reader is looking at.
        ->assertScript("window.__copied.indexOf('<span') === -1 && window.__copied.indexOf('Platform team') !== -1", true)
        ->assertNoJavaScriptErrors();
});

it('scrolls a long line inside the code block rather than widening the page', function () {
    // Overflow is a layout claim, so it is asserted as scroll extents on the block plus the
    // absence of page-level horizontal scroll, never as presence of a class.
    $project = Project::factory()->create([
        'name' => 'Wide payload',
        'checklist' => ['meta' => ['Note' => str_repeat('a very long unbroken value ', 20)]],
    ]);

    showManagers(withoutMotion(visit("/oriel-projects/{$project->id}")->resize(390, 844)))
        ->assertScript(<<<'JS'
            (function () {
                var block = document.querySelector('.oriel-code');

                // The WRAPPER scrolls, not the highlighter's <pre>: axe fails a
                // scrollable region with no keyboard access, and generated markup
                // cannot be given a tabindex from here. So both halves are asserted,
                // the scroll extent and the focusability that makes it reachable.
                return block.scrollWidth > block.clientWidth && block.tabIndex === 0;
            })()
        JS, true)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
