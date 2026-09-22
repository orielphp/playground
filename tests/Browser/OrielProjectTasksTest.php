<?php

declare(strict_types=1);

// ADR-0056: the project form's `description` is a markdown editor, so reading and
// writing it means going through CodeMirror rather than through a textarea
// selector. EasyMDE hides the original textarea, so `fill('textarea >> nth=0')`
// silently targets an element the reader cannot reach and times out.
const MARKDOWN_SET = 'document.querySelector(".CodeMirror").CodeMirror.setValue';
const MARKDOWN_GET = 'document.querySelector(".CodeMirror").CodeMirror.getValue()';

use App\Models\Project;
use App\Models\Task;

// ADR-0009 layer 4 for ADR-0037: the relation manager on the project's edit
// page, and read-only on its view page.

/** The Tasks section, since ADR-0047 added two more tables to the same page. */
const TASKS_CARD = '[data-slot="card"]:has-text("Tasks")';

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

// THE T2 PIN. The contract is that a nested table interaction never costs the
// reader their unsaved edits in the parent form. It TYPES a value rather than
// asserting a flag, because a flag keeps passing through exactly the remount
// that loses the data.

it('keeps the parent form dirty state through a nested table pagination', function () {
    $project = seedProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertSee('Task 01')
        // Type into the parent form WITHOUT saving.
        ->fill('[placeholder="Project name"]', 'Edited but not saved');

    // ADR-0056: `description` is a markdown editor now, so it is typed into
    // through CodeMirror rather than through a textarea selector. This is the
    // same property under test and a STRONGER case for it: a field that mounts a
    // third-party widget is exactly the kind that would lose its state to a
    // remount, which is what this test exists to catch. It is a separate
    // statement because script() returns the VALUE, not the page, so a chained
    // call after it lands on null.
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

it('keeps the parent form dirty state through a nested sort and filter too', function () {
    // Pagination is not a special case; every state change is the same visit.
    $project = seedProjectWithTasks();

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->fill('[placeholder="Project name"]', 'Still unsaved')
        ->click('[data-slot="table-head"] >> text="Title"')
        ->assertValue('[placeholder="Project name"]', 'Still unsaved')
        ->assertNoJavaScriptErrors();
});

// The T1 pin on a real screen: a nested state change writes only its own
// parameters and leaves any other table state on the URL verbatim.

it('writes only its own namespaced parameters on a nested state change', function () {
    $project = seedProjectWithTasks();

    $page = withoutMotion(
        visit("/oriel-projects/{$project->id}/edit?sort=-name&page=4&per_page=50")->inLightMode(),
    )
        ->assertSee('Task 01')
        ->click('[data-slot="pagination-next"]')
        ->assertSee('Task 06');

    $url = $page->script('window.location.search');

    // The nested table wrote its own page...
    expect($url)->toContain('tasks%5Bpage%5D=2')
        // ...and left the bare parameters that were already there untouched,
        // which is what a parent table on the same URL would have depended on.
        ->and($url)->toContain('sort=-name')
        ->and($url)->toContain('page=4')
        ->and($url)->toContain('per_page=50');
});

// The mutation set through the modal machinery (R2).

it('creates a task from the relation toolbar modal and shows the new row', function () {
    $project = seedProjectWithTasks(2);

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->click('New task')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] [placeholder="What needs doing"]', 'Draft the brief')
        ->click('[data-slot="dialog-content"] >> text="Create task"')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSee('Draft the brief')
        ->assertNoJavaScriptErrors();

    expect($project->tasks()->pluck('title'))->toContain('Draft the brief');
});

it('edits a task from its row action', function () {
    $project = seedProjectWithTasks(2);

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child >> text="Edit"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] [placeholder="What needs doing"]', 'Reworded task')
        // Scoped to the dialog: the parent form's submit carries the same
        // "Save changes" label, so a bare text click is ambiguous. Two
        // identically-labelled buttons in different regions is fine for a
        // reader (they sit in different landmarks) but not for a selector.
        ->click('[data-slot="dialog-content"] >> text="Save changes"')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSee('Reworded task')
        ->assertNoJavaScriptErrors();
});

it('deletes a task through its confirmation', function () {
    $project = seedProjectWithTasks(2);

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertSee('Task 01')
        ->click('[data-slot="table-body"] tr:first-child >> text="Delete"')
        ->assertVisible('[role="alertdialog"]')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertDontSee('Task 01')
        ->assertNoJavaScriptErrors();

    expect($project->tasks()->count())->toBe(1);
});

it('bulk deletes the selected tasks', function () {
    $project = seedProjectWithTasks(3);

    // Scoped to the Tasks card: ADR-0047 put two more selectable tables on this
    // page, so a bare selection selector now matches three checkboxes.
    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->click(TASKS_CARD.' >> [data-slot="table-select-page"]')
        ->click(TASKS_CARD.' >> [data-slot="table-bulk-actions"]')
        ->click('Delete selected')
        ->assertVisible('[role="alertdialog"]')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertNoJavaScriptErrors();

    expect($project->tasks()->count())->toBe(0);
});

// R4: read-only on the view page, with the positive control beside it.

it('renders the relation table read-only on the view page', function () {
    $project = seedProjectWithTasks(3);

    withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode())
        // It renders and it reads...
        ->assertSee('Tasks')
        ->assertSee('Task 01')
        // ...and offers nothing that mutates.
        ->assertMissing('[data-slot="table-row-actions"]')
        ->assertDontSee('New task')
        ->assertDontSee('Delete selected')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    // The positive control: the SAME manager on the edit page does offer them,
    // so the absence above cannot be passing because the actions are broken.
    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertSee('Edit')
        ->assertSee('New task');
});

it('still paginates the read-only table under its own namespace', function () {
    // Read-only suppresses mutation, not reading (ADR-0037 R4).
    $project = seedProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode())
        ->assertSee('Task 01')
        ->click('[data-slot="pagination-next"]')
        ->assertSee('Task 06');

    expect($page->script('window.location.search'))->toContain('tasks%5Bpage%5D=2');
});

// Part 0d: the two entry types ADR-0036 shipped with nothing to read.

it('renders the key-value and repeatable entries on the view page', function () {
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'checklist' => [
            'meta' => ['Owner' => 'Platform team', 'Review' => 'Fortnightly'],
            'items' => [
                ['label' => 'Draft the protocol delta', 'state' => 'Done'],
                ['label' => 'Land the renderer adapters', 'state' => 'In progress'],
            ],
        ],
    ]);

    withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode())
        ->assertSee('At a glance')
        // The KeyValueEntry pairs.
        ->assertSee('Owner')
        ->assertSee('Platform team')
        ->assertSee('Fortnightly')
        // The RepeatableEntry rows, each carrying its own badged child entry.
        ->assertSee('Steps')
        ->assertSee('Draft the protocol delta')
        ->assertSee('Land the renderer adapters')
        ->assertSee('In progress')
        // The positive control for the placeholder test below: with items
        // present the empty state must be gone, or that assertion would pass
        // just as happily against a placeholder that never renders at all.
        ->assertDontSee('No steps yet')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('suppresses the repeated child labels geometrically, keeping the group label drawn', function () {
    // hiddenLabel() is a VISIBILITY change, so this asserts painted geometry
    // rather than presence (rule 3(c)): a suppressed label is still in the DOM
    // carrying the dt/dd pairing, clipped to a 1px box, which a presence
    // assertion cannot tell apart from a label that renders full size.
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

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode());

    // Scoped to the TABLE repeatable specifically. ADR-0049 added two more
    // repeatables over the same items to demo grid()/contained(), and their child
    // labels are NOT suppressed (they have no heading row to defer to), so an
    // unscoped selector now counts ten labels and measures the wrong ones.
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

it('shows both structured placeholders when the checklist is empty', function () {
    // The counterpart to the render test above: with data the entries render,
    // without it each shows its own placeholder rather than a blank gap. The
    // repeatable half closes the gap filed in the parity report, where the
    // builder accepted placeholder() and the renderer never read it.
    $project = Project::factory()->create(['name' => 'Bare', 'checklist' => null]);

    withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode())
        ->assertSee('Nothing recorded')
        ->assertSee('No steps yet')
        ->assertNoJavaScriptErrors();
});

it('renders the edit page with its relation table cleanly in dark mode', function () {
    $project = seedProjectWithTasks(3);

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inDarkMode())
        ->assertSee('Tasks')
        ->assertSee('Task 01')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the view page with its read-only relation table cleanly in dark mode', function () {
    $project = seedProjectWithTasks(3);

    withoutMotion(visit("/oriel-projects/{$project->id}")->inDarkMode())
        ->assertSee('Task 01')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------------------
// ADR-0039: the tasks relation manager as a region, in a real browser.
// ---------------------------------------------------------------------------

// THE NO-REMOUNT PIN, one layer stronger than the T2 pin above. That one proves
// the typed VALUE survives; this one proves the parent's DOM was not rebuilt at
// all, by stamping a property no re-render could reproduce and looking for it
// afterwards. A remount passes the value assertion whenever the form happens to
// re-seed from the same props, and fails this one always.
it('patches rather than remounts the parent form when the region reloads', function () {
    $project = seedProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertSee('Task 01')
        ->fill('[placeholder="Project name"]', 'Edited but not saved');

    // A marker that lives on the DOM node itself, not in any prop or attribute
    // the server could send back.
    $page->script('document.querySelector(\'[placeholder="Project name"]\').orielProbe = "same-node"');

    $page->click('[data-slot="pagination-next"]')->assertSee('Task 06');

    expect($page->script('document.querySelector(\'[placeholder="Project name"]\').orielProbe'))
        ->toBe('same-node');

    $page->assertValue('[placeholder="Project name"]', 'Edited but not saved')
        ->assertNoJavaScriptErrors();
});

it('leaves the parent form untouched while the region pages, sorts, and filters', function () {
    $project = seedProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->fill('[placeholder="Project name"]', 'Still unsaved');

    // Separate statement: script() returns the value rather than the page.
    $page->script(MARKDOWN_SET.'("A description in progress")');

    $page->click('[data-slot="pagination-next"]')
        ->assertSee('Task 06')
        ->click('[data-slot="table-head"] >> text="Title"')
        ->assertValue('[placeholder="Project name"]', 'Still unsaved')
        ->assertScript(MARKDOWN_GET, 'A description in progress')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// THE R5 DEMO. An inline edit does not navigate, so without the refresh effect
// the Completed summary keeps the count it had before the flip.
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

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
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

    withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inDarkMode())
        ->assertSee('Tasks')
        ->assertSee('Completed')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The browser-layer guard for the CLIENT half of the scoping, added after a
// mutation check found nothing here could see it. Dropping only:['regions.tasks']
// from the region's visit left every other browser pin green, because Inertia
// patches rather than remounts whenever preserveState is true, so a full reload
// preserves a dirty form exactly as a scoped one does (which is ADR-0037 T2's
// mechanism, and means the scoping buys cost rather than correctness on that
// path). The request header is the one place the difference is observable.
it('sends the region partial header and nothing wider when the region reloads', function () {
    $project = seedProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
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

// ---------------------------------------------------------------------------
// ADR-0053 D1: the code entry on the same view page. The highlighting is the
// SERVER's, so what these assert is that the markup arrives LIVE (real elements
// with real colours, not escaped text), that both themes work off the one payload,
// and that the surface passes axe in each.
// ---------------------------------------------------------------------------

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

    withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode())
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
    // Both themes ride the one payload: the light one as inline styles and the dark
    // one as --phiki-dark-* custom properties. So this asserts computed COLOUR in
    // each mode, which is the only way to tell a working swap from a stylesheet
    // that never applied (presence would pass either way).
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
    $light = json_decode((string) withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode())->script($probe), true);
    $dark = json_decode((string) withoutMotion(visit("/oriel-projects/{$project->id}")->inDarkMode())->script($probe), true);

    expect($light['hasDarkVar'])->toBeTrue()
        ->and($dark['hasDarkVar'])->toBeTrue()
        // The same element, the same payload, different painted colours.
        ->and($light['token'])->not->toBe($dark['token'])
        ->and($light['background'])->not->toBe($dark['background']);
});

it('passes accessibility over the highlighted code in dark mode too', function () {
    $project = projectWithPayload();

    withoutMotion(visit("/oriel-projects/{$project->id}")->inDarkMode())
        ->assertSee('Checklist payload')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('copies the raw code, and names the trigger after the entry', function () {
    // Rule 6 rides along: navigator.clipboard needs a secure context, so the copy
    // itself cannot be proven by either Pest layer over plain http. What IS
    // provable is the affordance and what it is pointed at, so the clipboard is
    // stubbed and the VALUE it receives is the assertion.
    $project = projectWithPayload();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode());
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
    // Rule 3(c): overflow is a LAYOUT claim, so it is asserted as scroll extents on
    // the block plus the absence of page-level horizontal scroll, never as presence
    // of a class.
    $project = Project::factory()->create([
        'name' => 'Wide payload',
        'checklist' => ['meta' => ['Note' => str_repeat('a very long unbroken value ', 20)]],
    ]);

    withoutMotion(visit("/oriel-projects/{$project->id}")->resize(390, 844))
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

// ADR-0055 D2's "the bar" claim, made a pin rather than a sentence. The record
// asserts that at one page the numbered pager and the previous/next controls
// "have nothing to draw and disappear, while the per-page control stays — which
// is the way back out". v5 gates exactly that way: `@if ((! $isSimple) &&
// $paginator->hasPages())` wraps the whole <ol> of numbered items, and the
// per-page select sits OUTSIDE that gate, on `count($pageOptions) > 1`
// (v5.7.6, packages/support/resources/views/components/pagination/index.blade.php
// :118 and :60). Oriel mounted the whole bar on `total > 0`, so a one-page table
// drew a solitary "1" beside a previous and a next that could not go anywhere.
//
// Both halves ship together per the positive-control doctrine: an assertion that
// the pager is absent passes just as happily when the pager is broken, so the
// two-page case asserts it IS drawn under the conditions that should produce it.
//
// The scoping is JS-side rather than TASKS_CARD, because `:has-text()` is a
// Playwright selector and querySelectorAll refuses it. Locating the card by a
// seeded task title and returning -1 when no card matches keeps a page that
// stopped rendering the tasks table failing loudly instead of counting zero.
function tasksCardCount(string $slot): string
{
    return <<<JS
        (function () {
            var card = Array.from(document.querySelectorAll('[data-slot="card"]'))
                .find(function (element) { return /Task 01/.test(element.textContent || ''); });

            return card === undefined ? -1 : card.querySelectorAll('[data-slot="{$slot}"]').length;
        })()
    JS;
}

it('draws no numbered pager when every matching row fits one page, and keeps the per-page control as the way back', function () {
    // 'all' is the natural staging: it is the one option that collapses any
    // table to a single page by construction (ADR-0055 D2).
    $project = seedProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit?tasks%5Bper_page%5D=all")->inLightMode())
        ->assertSee('Task 01')
        // Every seeded task is on the one page, so 'all' really did resolve.
        ->assertSee('Task 08');

    expect($page->script(tasksCardCount('pagination-item')))->toBe(0)
        ->and($page->script(tasksCardCount('pagination-previous')))->toBe(0)
        ->and($page->script(tasksCardCount('pagination-next')))->toBe(0)
        // The escape hatch survives the collapse: without it a reader who chose
        // "All" would have no control left to choose anything else with.
        ->and($page->script(tasksCardCount('table-per-page')))->toBe(1);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('draws the numbered pager as soon as there is a second page, with the per-page control still beside it', function () {
    // The positive control for the pin above. Eight tasks at the relation
    // table's perPage of 5 is two pages.
    $project = seedProjectWithTasks();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertSee('Task 01');

    expect($page->script(tasksCardCount('pagination-item')))->toBe(2)
        ->and($page->script(tasksCardCount('pagination-next')))->toBe(1)
        ->and($page->script(tasksCardCount('table-per-page')))->toBe(1);

    $page->assertNoJavaScriptErrors();
});
