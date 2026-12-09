<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

// The resource screens (List, Create, Edit) served by the generic shipped pages. The browser
// plugin's in-process server shares this app container and sees the factory rows.

function seedTwoProjects(): void
{
    Project::factory()->create([
        'name' => 'Wire protocol v2',
        'status' => 'active',
        'due_date' => '2026-09-15',
        'tags' => ['sdui', 'wire'],
        'created_at' => now()->subDay(),
    ]);
    Project::factory()->create([
        'name' => 'Renderer audit',
        'status' => 'planned',
        'due_date' => '2026-10-01',
        'tags' => ['vue'],
        'created_at' => now()->subDays(2),
    ]);
}

it('lists the seeded projects with the status badge and the default create action, axe-clean in light', function () {
    seedTwoProjects();

    visit('/oriel-projects')->inLightMode()
        ->assertSee('Projects')
        ->assertSee('Wire protocol v2')
        ->assertSee('Renderer audit')
        // status is an editable SelectColumn, so the cell is a select trigger rather than a badge.
        ->assertVisible('[data-slot="table-edit-select"] >> nth=0')
        // The default Create action, labelled with the v5 literal.
        ->assertSee('New project')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The list loads the collaborators and the reviewer with its page: what the row reads from them still draws.
it('draws each row\'s reviewer label and its collaborator avatars from the eager loaded relations', function () {
    $grace = User::factory()->create(['name' => 'Grace Hopper']);
    $apollo = Project::factory()->create(['name' => 'Apollo', 'status' => 'active', 'reviewer_id' => $grace->id]);
    $apollo->collaborators()->attach([
        User::factory()->create(['name' => 'Ada Lovelace'])->id => ['role' => 'member'],
        User::factory()->create(['name' => 'Alan Turing'])->id => ['role' => 'member'],
    ]);
    Project::factory()->create(['name' => 'Gemini', 'status' => 'planned', 'reviewer_id' => null]);

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $page->assertSee('Apollo')
        ->assertSee('Gemini')
        // The reviewer cell names Grace with no options request: the label came with the row.
        ->assertValue('[data-slot="table-edit-select-search"][aria-label="Reviewer for Apollo"]', 'Grace Hopper')
        ->assertNoJavaScriptErrors();

    // Two avatars in Apollo's row, named for their people; Gemini's row draws none (the positive control).
    $names = $page->script('[...document.querySelectorAll(\'tr:has([aria-label="Reviewer for Apollo"]) [data-testid="collaborator-img"]\')].map((img) => img.getAttribute("alt")).sort()');
    $gemini = $page->script('document.querySelectorAll(\'tr:has([aria-label="Reviewer for Gemini"]) [data-testid="collaborator-img"]\').length');

    expect($names)->toBe(['Ada Lovelace', 'Alan Turing'])->and($gemini)->toBe(0);
});

it('renders the list dark and axe-clean', function () {
    seedTwoProjects();

    visit('/oriel-projects')->inDarkMode()
        ->assertSee('Wire protocol v2')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The table's horizontal scroll container must paint its native scrollbar chrome in the page's
// mode. Headless Chromium hides native scrollbars regardless, so which palette the scrollbar
// paints has to be asserted through the CSS property that decides that paint (color-scheme), never
// through a screenshot or through mere presence of a class, which passes just as happily if the
// property never resolved.
it('gives the table scroll container a light color-scheme in light mode', function () {
    seedTwoProjects();

    $scheme = awaitMounted(visit('/oriel-projects')->inLightMode())->script(
        "getComputedStyle(document.querySelector('[data-slot=\"table-container\"]')).colorScheme"
    );

    expect($scheme)->toBe('light');
});

it('gives the table scroll container a dark color-scheme in dark mode, matching the page', function () {
    seedTwoProjects();

    // The positive control for the assertion above: the same container
    // resolves to the OTHER value under the other mode, which is what proves
    // this reads a real resolved style rather than a value that never changes.
    $scheme = awaitMounted(visit('/oriel-projects')->inDarkMode())->script(
        "getComputedStyle(document.querySelector('[data-slot=\"table-container\"]')).colorScheme"
    );

    expect($scheme)->toBe('dark');
});

it('creates a project: invalid submit shows errors, a valid one toasts Created and lands on its view page', function () {
    visit('/oriel-projects')->inLightMode()
        ->click('text=New project')
        ->assertPathIs('/oriel-projects/create')
        ->assertSee('Create project')
        // Invalid first: empty name (required is a UI hint only, so the submit reaches the
        // FormRequest and comes back with the error bag).
        //
        // The form carries a repeater seeded with one blank row, so an empty submit fails three
        // rules and the bare slot selector matches three elements. Scoping to the name field's own
        // error is what the assertion means.
        ->click('button[type="submit"] >> text="Create"')
        ->assertVisible('[data-slot="field"]:has([placeholder="Project name"]) [data-slot="field-error"]')
        ->assertSee('The name field is required.')
        // Then valid: the redirect lands on the new record's view page (v5's order: view, else
        // edit, else the list), naming the record, with the Created toast riding the flash. The checklist row has to be filled too, or its own rules
        // keep the submit invalid.
        ->fill('[placeholder="Project name"]', 'Fresh initiative')
        ->fill('[data-slot="oriel-repeater-item"] [data-slot="input"]', 'Draft the brief')
        ->click('[data-slot="oriel-repeater-item"] [role="combobox"]')
        ->click('[role="option"] >> text="Todo"')
        ->click('button[type="submit"] >> text="Create"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Created')
        ->assertSee('View Fresh initiative')
        ->assertPathIs('/oriel-projects/'.Project::query()->where('name', 'Fresh initiative')->value('id'))
        ->assertNoJavaScriptErrors();

    // The new row is visible on the index afterwards.
    visit('/oriel-projects')
        ->assertSee('Fresh initiative')
        ->assertNoJavaScriptErrors();
});

it('passes axe on the create screen in both modes, including the open calendar (the non-default DatePicker render)', function () {
    // withoutMotion so the popover opens instantly at full opacity: axe scans the settled
    // calendar, not the fade-in transient.
    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->assertSee('Create project')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-projects/create')->inDarkMode())
        ->click('[data-slot="popover-trigger"]')
        ->assertVisible('[data-slot="calendar"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The falsifier for the needs-review gate's `noRoleSingular` exception on tag
// chips (Tests\Support\AxeIncompleteGate). reka's TagsInputItem renders a roleless
// div carrying `aria-labelledby`, which axe reports as a serious needs-review
// because the attribute is not well supported on a generic element. The
// exception argues it is not a barrier for one specific reason: the id points at
// the chip's OWN visible text, so honoured or ignored, a reader hears the same
// words. That argument is the whole exception, so it is measured here. If the
// attribute ever points somewhere else, the announcement changes and the
// exception falls with this test.
it('names a tag chip with its own visible text, which is what makes the roleless label harmless', function () {
    seedTwoProjects();

    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();

    $page = visit("/oriel-projects/{$project->id}/edit")->assertVisible('[aria-label="Remove sdui"]');

    $chips = $page->script(<<<'JS'
        // Only the ROLELESS chips: axe's aria-prohibited-attr fires on elements
        // with no valid role, which is the div, not the delete button beside it.
        Array.from(document.querySelectorAll('[aria-labelledby]:not([role])'))
            .filter(function (el) { return /^reka-tags-input-item-text/.test(el.getAttribute('aria-labelledby')) && el.tagName === 'DIV'; })
            .map(function (el) {
                const target = document.getElementById(el.getAttribute('aria-labelledby'));

                return {
                    labelText: target === null ? null : target.textContent.trim(),
                    ownText: el.textContent.trim(),
                    describes: target !== null && el.contains(target),
                };
            })
    JS);

    // Vacuity guard: no chips means this proves nothing about the exception.
    expect($chips)->not->toBeEmpty('The edit screen rendered no tag chips, so this test cannot support the exception.');

    foreach ($chips as $chip) {
        expect($chip['describes'])->toBeTrue(
            'A tag chip is labelled by an element outside itself, so the label is no longer its own visible text.',
        );
        expect($chip['ownText'])->toContain((string) $chip['labelText']);
    }
});

it('passes axe on the edit screen in both modes', function () {
    seedTwoProjects();

    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();

    visit("/oriel-projects/{$project->id}/edit")->inLightMode()
        ->assertSee('Edit Wire protocol v2')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    visit("/oriel-projects/{$project->id}/edit")->inDarkMode()
        ->assertVisible('[aria-label="Remove sdui"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The select breadth on the resource screens: the stack multiple() chips, the owner relationship
// search through the resource options route, and the edit-value guarantee with zero option
// fetches.

it('renders the truncated-preload owner label with zero option fetches (ADR-0031 D5)', function () {
    seedTwoProjects();
    User::factory()->count(6)->create();
    $owner = User::factory()->create(['name' => 'Amara Okafor']);

    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();
    $project->update(['owner_id' => $owner->id]);

    visit("/oriel-projects/{$project->id}/edit")->inLightMode()
        // The single combobox input displays the selected pair's label, which
        // rode selectedOptions because the optionsLimit(5) preload missed it.
        ->assertValue('[data-oriel-select="owner_id"] input', 'Amara Okafor')
        // Zero option fetches: the label came from the wire, not the endpoint.
        ->assertScript("window.performance.getEntriesByType('resource').filter(function (e) { return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest') && /options/.test(e.name); }).length", 0)
        ->assertNoJavaScriptErrors();
});

// The assertion above runs before the 1000ms debounce could fire, so it cannot see
// a search for the label; this one waits it out.
it('never searches for the label a prefilled select shows, and still searches what is typed (ADR-0031 D5)', function () {
    seedTwoProjects();
    User::factory()->count(6)->create();
    $owner = User::factory()->create(['name' => 'Amara Okafor']);

    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();
    $project->update(['owner_id' => $owner->id]);

    $labelSearches = <<<'JS'
    String(window.performance.getEntriesByType('resource').filter(function (e) {
        var url = decodeURIComponent(e.name);
        return url.indexOf('/options/owner_id') !== -1 && url.indexOf('search=Amara') !== -1;
    }).length)
    JS;

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode())
        ->assertValue('[data-oriel-select="owner_id"] input', 'Amara Okafor');

    // Bounded on purpose: no search inside the 1000ms debounce IS the behaviour, and typing below
    // resets that same timer, so no later request can stand in for the window.
    $page->wait(2.5);
    $page->assertScript($labelSearches, '0');

    $page->fill('[data-oriel-select="owner_id"] input', 'Amara')
        ->assertVisible('[data-oriel-select-option="'.$owner->id.'"]')
        ->assertScript($labelSearches, '1')
        ->assertNoJavaScriptErrors();
});

// Decision D1: the page is open, so the owner picker offers the demo people only. An account that can
// sign in is found by neither its email nor its name, and its address never reaches the page.
it('finds no account by its email in the owner picker, and still finds a demo person by theirs', function () {
    seedTwoProjects();
    $project = Project::query()->where('name', 'Wire protocol v2')->firstOrFail();
    User::factory()->account()->create(['name' => 'Real Reader', 'email' => 'reader-secret@example.test']);
    $demo = User::factory()->create(['name' => 'Demo Person', 'email' => 'person-demo@example.test']);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());

    // Positive control: the same search by email finds the demo person.
    $page->fill('[data-oriel-select="owner_id"] input', 'person-demo@')
        ->assertVisible('[data-oriel-select-option="'.$demo->id.'"]')
        ->assertSeeIn('[data-oriel-select-option="'.$demo->id.'"]', 'Demo Person');

    $page->fill('[data-oriel-select="owner_id"] input', 'reader-secret@')
        ->assertSee('No results found')
        ->assertMissing('[data-oriel-select-option]')
        ->assertDontSee('Real Reader')
        ->assertDontSee('reader-secret@example.test')
        ->assertNoJavaScriptErrors();
});

it('passes axe with the stack and owner lists open (settled) in both modes (ADR-0031)', function () {
    seedTwoProjects();
    User::factory()->count(3)->create();

    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->click('[data-oriel-select="stack"] input')
        ->assertVisible('[data-oriel-select-listbox]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-projects/create')->inDarkMode())
        ->click('[data-oriel-select="owner_id"] input')
        ->assertVisible('[data-oriel-select-listbox]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

/**
 * Counts the options requests the client actually made, off the performance timeline, across both
 * transports. The rendered list is byte-identical whether the page fetched it once, twice, or on
 * every open, so only the request count can tell a working preload from a broken one.
 *
 * `$field` narrows to one select's endpoint; the two demo selects share a page precisely so a
 * mutant has to choose which one to break.
 */
function optionsRequestCount(string $field): string
{
    $needle = json_encode("/options/{$field}", JSON_THROW_ON_ERROR);

    return <<<JS
    (function () {
        return String(window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
        }).length);
    })()
    JS;
}

// The feature tests pin the serialized shape (options present or absent); this pins the lifecycle,
// which only a real browser can show. The eager control sits beside the lazy subject because
// "fires no request" and "is broken" look identical without one.
it('fetches lazy options once on first open and never again, while the eager control never fetches (ADR-0061 D1)', function () {
    seedTwoProjects();
    User::factory()->count(3)->create();

    $page = withoutMotion(visit('/oriel-projects/create')->inLightMode());

    // The parity floor: v5's options request is not made on mount either.
    $page->assertScript(optionsRequestCount('owner_id'), '0')
        ->assertScript(optionsRequestCount('reviewer_id'), '0');

    // Lazy: the list is empty until it is opened, so opening costs exactly one.
    $page->click('[data-oriel-select="owner_id"] input')
        ->assertVisible('[data-oriel-select-listbox]')
        ->assertScript(optionsRequestCount('owner_id'), '1');

    // Re-open is deduped, which is where Oriel exceeds v5: v5 re-requests the
    // identical list on every open, with no cache keyed by anything.
    $page->click('[data-oriel-select="owner_id"] input')
        ->click('[data-oriel-select="owner_id"] input')
        ->assertVisible('[data-oriel-select-listbox]')
        ->assertScript(optionsRequestCount('owner_id'), '1')
        ->assertNoJavaScriptErrors();
});

it('renders the eager select from the wire with no request at all (ADR-0061 D1, the positive control)', function () {
    seedTwoProjects();
    User::factory()->count(3)->create();

    // The positive half: options really are present, so the zero above is a
    // working preload rather than a select that failed to open.
    withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->click('[data-oriel-select="reviewer_id"] input')
        ->assertVisible('[data-oriel-select-listbox]')
        ->assertVisible('[data-oriel-select-option] >> nth=0')
        ->assertScript(optionsRequestCount('reviewer_id'), '0')
        ->assertNoJavaScriptErrors();
});

/**
 * One project with every editable column in a known state, so an assertion can
 * name the value it expects rather than whatever the factory rolled.
 */
function seedEditableProject(): Project
{
    return Project::factory()->create([
        'name' => 'Wire protocol v2',
        'status' => 'planned',
        'code' => 'AB-123',
        'is_featured' => false,
        'due_date' => '2026-09-15',
        'archived_at' => null,
    ]);
}

it('keeps the row a single line high with inputs in the cells', function () {
    // A control in a cell is a layout change, so this asserts computed geometry rather than
    // presence. A row with a switch, a select, and an input must not grow past a single control's
    // height plus padding; a wrapping or double-height row is exactly what presence would miss.
    seedEditableProject();

    $page = awaitMounted(visit('/oriel-projects')->inLightMode()->resize(1280, 900));

    $height = $page->script(
        "document.querySelector('[data-slot=\"table-body\"] tr').getBoundingClientRect().height"
    );

    // The input is h-8 (32px) plus the cell's vertical padding; anything past
    // ~64px means a cell wrapped onto a second line.
    expect($height)->toBeGreaterThan(32)->toBeLessThan(64);
});

it('renders the editable row axe-clean in both modes with a cell focused', function () {
    seedEditableProject();

    // Focused rather than merely rendered: a control's focus ring is its own
    // contrast surface, and a default-only scan never sees it.
    withoutMotion(visit('/oriel-projects')->inLightMode())
        ->click('[data-slot="table-edit-input"] >> nth=0')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-projects')->inDarkMode())
        ->click('[data-slot="table-edit-input"] >> nth=0')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders an OPEN select cell axe-clean in both modes', function () {
    seedEditableProject();

    // This is the surface that genuinely reproduces the open-listbox axe wall: reka's Select
    // suppresses the rest of the page with `aria-hidden` alone while blocking Tab, so axe's
    // `aria-hidden-focus` fires on chrome no user can reach. `assertOpenOverlayAccessible()`
    // carries the mechanism, the two positive controls that keep the exclusion honest, and the
    // reason it expires by itself when reka-ui #2923 lands.
    assertOpenOverlayAccessible(
        withoutMotion(visit('/oriel-projects')->inLightMode())
            ->click('[data-slot="table-edit-select"] >> nth=0')
            ->assertVisible('[role="listbox"]')
    )->assertNoJavaScriptErrors();

    assertOpenOverlayAccessible(
        withoutMotion(visit('/oriel-projects')->inDarkMode())
            ->click('[data-slot="table-edit-select"] >> nth=0')
            ->assertVisible('[role="listbox"]')
    )->assertNoJavaScriptErrors();
});

/**
 * Seeds a set whose totals are known, so the footer can be asserted against real
 * numbers rather than against whatever the factory happened to roll.
 */
function seedBudgetedProjects(): void
{
    Project::factory()->create(['name' => 'Apollo', 'status' => 'active', 'budget' => 12000, 'colour' => '#ffffff']);
    Project::factory()->create(['name' => 'Borealis', 'status' => 'done', 'budget' => 8400, 'colour' => '#0a0a0a']);
}

it('renders the summary footer with the real totals, axe-clean in light', function () {
    seedBudgetedProjects();

    visit('/oriel-projects')->inLightMode()
        ->assertVisible('[data-slot="table-summary"]')
        ->assertSee('Total')
        ->assertSee('$20,400.00')
        ->assertSee('Average')
        ->assertSee('$10,200.00')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the summary footer axe-clean in dark mode', function () {
    seedBudgetedProjects();

    visit('/oriel-projects')->inDarkMode()
        ->assertVisible('[data-slot="table-summary"]')
        ->assertSee('$20,400.00')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('aligns each summary cell under the column it summarizes', function () {
    // Computed geometry, not presence. A summary that renders but sits one column to the left
    // passes every presence assertion and every axe scan. The footer cell's painted left edge must
    // match its header cell's.
    seedBudgetedProjects();

    $page = awaitMounted(visit('/oriel-projects')->resize(1400, 900));

    $offsets = $page->script(<<<'JS'
        (() => {
            const header = document.querySelector('thead [data-oriel-col-key="budget"]');
            const footer = document.querySelector('[data-oriel-summary-key="budget"]');

            return [
                Math.round(header.getBoundingClientRect().left),
                Math.round(footer.getBoundingClientRect().left),
                Math.round(header.getBoundingClientRect().width),
                Math.round(footer.getBoundingClientRect().width),
            ];
        })()
    JS);

    [$headerLeft, $footerLeft, $headerWidth, $footerWidth] = $offsets;

    expect(abs($headerLeft - $footerLeft))->toBeLessThanOrEqual(1)
        ->and(abs($headerWidth - $footerWidth))->toBeLessThanOrEqual(1);
});

it('spans the summary heading across the leading unsummarized columns', function () {
    // The other half of the geometry: the heading's resolved colspan. Getting it
    // wrong is what shifts every cell sideways.
    seedBudgetedProjects();

    $page = awaitMounted(visit('/oriel-projects')->resize(1400, 900));

    $span = $page->script(
        "document.querySelector('[data-oriel-summary-heading]').getAttribute('colspan')"
    );

    // name, is_featured, status, reviewer_id, code all carry no summary, so the heading owns that
    // leading run of five and budget is the first tail cell.
    expect((int) $span)->toBe(5);
});

it('gives the footer row the same painted width as a body row', function () {
    // A footer whose cells do not sum to the body's width is visibly ragged even
    // when each individual cell looks fine.
    seedBudgetedProjects();

    $page = awaitMounted(visit('/oriel-projects')->resize(1400, 900));

    $widths = $page->script(<<<'JS'
        (() => {
            const body = document.querySelector('[data-slot="table-body"] tr');
            const footer = document.querySelector('[data-oriel-summary-row]');

            return [Math.round(body.getBoundingClientRect().width), Math.round(footer.getBoundingClientRect().width)];
        })()
    JS);

    expect(abs($widths[0] - $widths[1]))->toBeLessThanOrEqual(1);
});

it('paints a ring around a swatch that matches the table background', function () {
    // #ffffff on the light table is the case v5 gets wrong: without the ring the
    // swatch is invisible, and neither axe nor a presence assertion can tell.
    seedBudgetedProjects();

    $page = awaitMounted(visit('/oriel-projects')->inLightMode()->resize(1400, 900));

    $ring = $page->script(<<<'JS'
        (() => {
            const swatch = document.querySelector('[data-slot="table-color-copy"]');
            const styles = getComputedStyle(swatch);

            return [styles.outlineWidth, styles.boxShadow !== 'none', Math.round(swatch.getBoundingClientRect().width)];
        })()
    JS);

    // ring-1 compiles to a box-shadow in Tailwind v4, so the swatch has a painted
    // outline of some kind and keeps v5's 24px size.
    expect($ring[1])->toBeTrue()
        ->and($ring[2])->toBe(24);
});

it('renders the swatch axe-clean in dark mode', function () {
    seedBudgetedProjects();

    visit('/oriel-projects')->inDarkMode()
        ->assertVisible('[data-slot="table-color-copy"] >> nth=0')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('right-aligns an alignEnd column header with its own cells', function () {
    // Computed geometry, not presence. An alignEnd column must not paint a right-aligned number
    // and total under a left-aligned header; presence and axe both pass on that. Filament v5
    // aligns the header cell with the column (fi-align-end sets text-end on the header cell and
    // justify-end on its sort button), so the painted text boxes of header, body, and summary must
    // share a right edge.
    seedBudgetedProjects();

    $page = awaitMounted(visit('/oriel-projects')->resize(1400, 900));

    $edges = $page->script(<<<'JS'
        (() => {
            // The painted text box, not the element box: a Range over the text
            // nodes is what tells alignment apart, since the cell element spans
            // the full column width whichever way its content is aligned.
            const textRight = (element) => {
                const range = document.createRange();
                range.selectNodeContents(element);

                return Math.round(range.getBoundingClientRect().right);
            };

            const header = document.querySelector('thead [data-oriel-col-key="budget"]');
            // Body cells carry no key attribute, so the column is located by the
            // header cell's own index, which survives a hidden column.
            const body = document.querySelector('[data-slot="table-body"] tr').cells[header.cellIndex];
            const summary = document.querySelector('[data-oriel-summary-key="budget"]');

            return [
                textRight(header.querySelector('button') ?? header),
                textRight(body),
                textRight(summary),
                Math.round(header.getBoundingClientRect().right),
                Math.round(parseFloat(getComputedStyle(header).paddingRight)),
            ];
        })()
    JS);

    [$headerText, $bodyText, $summaryText, $cellRight, $paddingRight] = $edges;

    // Header text sits where the body's does, and both sit on the cell's own
    // padding edge rather than somewhere inside it.
    expect(abs($headerText - $bodyText))->toBeLessThanOrEqual(2)
        ->and(abs($headerText - $summaryText))->toBeLessThanOrEqual(2)
        ->and(abs($headerText - ($cellRight - $paddingRight)))->toBeLessThanOrEqual(2);
});

it('centers an alignCenter column header over its own cells', function () {
    // The other direction. A boolean column is narrow, so its header label very
    // nearly fills the cell and a painted-centre comparison alone cannot tell
    // centred from left-aligned; the resolved text-align of the header cell
    // against its body cell is what discriminates here, and the painted centres
    // then confirm the label and the switch really do line up.
    seedBudgetedProjects();

    $page = awaitMounted(visit('/oriel-projects')->resize(1400, 900));

    $centres = $page->script(<<<'JS'
        (() => {
            const centre = (element) => {
                const rect = element.getBoundingClientRect();

                return Math.round(rect.left + rect.width / 2);
            };

            const header = document.querySelector('thead [data-oriel-col-key="is_featured"]');
            const body = document.querySelector('[data-slot="table-body"] tr').cells[header.cellIndex];

            return [
                getComputedStyle(header).textAlign,
                getComputedStyle(body).textAlign,
                centre(header.querySelector('span, button') ?? header),
                centre(body.querySelector('button') ?? body),
            ];
        })()
    JS);

    [$headerAlign, $bodyAlign, $headerLabel, $bodyControl] = $centres;

    expect($headerAlign)->toBe('center')
        ->and($bodyAlign)->toBe('center')
        ->and(abs($headerLabel - $bodyControl))->toBeLessThanOrEqual(2);
});

it('centres an alignCenter checkbox column under its header text', function () {
    // The vendored cell drops its end padding around a checkbox and the box is a block level flex
    // box, so a centred checkbox sat left of its header text. The header's painted text box, not
    // the th box, is what the control must line up with.
    $project = Project::factory()->create(['name' => 'Wire protocol v2']);
    Task::factory()->count(2)->create(['project_id' => $project->id]);

    $page = resizeAndSettle(showManagers(visit("/oriel-projects/{$project->id}/edit")->inLightMode()), 1400)
        ->assertVisible('[data-slot="table-edit-checkbox"] >> nth=0');

    $centres = $page->script(<<<'JS'
        (() => {
            const header = document.querySelector('thead [data-oriel-col-key="done"]');
            const range = document.createRange();
            range.selectNodeContents(header.querySelector('span'));
            const text = range.getBoundingClientRect();

            return [
                text.left + text.width / 2,
                ...[...header.closest('table').querySelectorAll('[data-slot="table-edit-checkbox"]')].map((box) => {
                    const rect = box.getBoundingClientRect();

                    return rect.left + rect.width / 2;
                }),
            ];
        })()
    JS);

    expect($centres)->toHaveCount(3);

    foreach (array_slice($centres, 1) as $box) {
        expect(abs($centres[0] - $box))->toBeLessThanOrEqual(1);
    }

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

/** A project rich enough to feed every entry type the demo infolist declares. */
function seedViewableProject(): Project
{
    $owner = User::factory()->create(['name' => 'Ada Lovelace']);

    return Project::factory()->create([
        'name' => 'Wire protocol v2',
        'status' => 'active',
        'due_date' => '2026-09-15',
        'description' => 'The second cut of the wire protocol.',
        'colour' => '#3b82f6',
        'budget' => 1200,
        'is_featured' => true,
        'owner_id' => $owner->id,
        'tags' => ['sdui', 'protocol', 'vue', 'php'],
        'stack' => ['laravel', 'vue', 'inertia', 'pest'],
    ]);
}

it('renders every entry type on the view page, axe-clean in light', function () {
    $project = seedViewableProject();

    withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode())
        ->assertSee('View Wire protocol v2')
        ->assertSee('Wire protocol v2')
        ->assertSee('active')
        ->assertSee('Sep 15, 2026')
        ->assertSee('1,200')
        ->assertSee('Ada Lovelace')
        ->assertSee('sdui')
        ->assertPresent('[data-slot="entry-list"]')
        ->assertPresent('[data-slot="entry-list-toggle"]')
        ->assertPresent('[data-slot="table-color"]')
        // Scoped rather than a bare `img`: the demo nav has no image, but a
        // bare tag selector resolves oddly through the browser plugin, and the
        // scoped form is what the rest of this suite uses anyway.
        ->assertPresent('[data-slot="entry-value"] img')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// limitList() without expandableLimitedList(): the entry draws the first two and says how many it left out, with no control to show them.
it('counts the stack entry\'s cut list instead of offering to expand it', function (string $mode) {
    $project = seedViewableProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->{$mode}())->assertSee('View Wire protocol v2');

    $entry = '[data-testid="project-stack-entry"]';

    // POSITIVE CONTROL: the tags entry beside it is expandable, so the page does draw a toggle.
    $page->assertPresent('[data-slot="entry-list-toggle"]')
        ->assertPresent($entry.' [data-slot="entry-list-more"]')
        ->assertMissing($entry.' [data-slot="entry-list-toggle"]')
        ->assertSeeIn($entry.' [data-slot="entry-list-more"]', 'and 2 more')
        ->assertNoAccessibilityIssues();

    expect($page->script("document.querySelectorAll('{$entry} [data-slot=\"entry-list\"] li').length"))->toBe(2);
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('renders the view page cleanly in dark mode', function () {
    $project = seedViewableProject();

    withoutMotion(visit("/oriel-projects/{$project->id}")->inDarkMode())
        ->assertSee('Wire protocol v2')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('lays the view page entries out in the declared two-column grid', function () {
    $project = seedViewableProject();

    $page = resizeAndSettle(withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode()), 1280, 900);

    // Resolved track count, not the presence of a grid class. The demo declares Grid::make(2), so
    // two sections sit side by side at desktop.
    $tracks = $page->script(
        "getComputedStyle(document.querySelector('[data-slot=\"infolist\"] .grid')).gridTemplateColumns.split(' ').length"
    );

    expect($tracks)->toBe(2);

    // The positive control for the assertion above: the same grid collapses to
    // one track at a narrow width, which proves the probe reads a real resolved
    // value rather than always reporting two.
    resizeAndSettle($page, 390, 844);

    $narrow = $page->script(
        "getComputedStyle(document.querySelector('[data-slot=\"infolist\"] .grid')).gridTemplateColumns.split(' ').length"
    );

    expect($narrow)->toBe(1);
});

// The projects index toolbar must fit a 390px viewport, or every narrow-width visit arrives with a
// horizontal scrollbar the reader never asked for. The assertion is the document's own resolved
// scroll extent, never the presence of a wrap class, which passes just as happily on a toolbar
// that still overflows. The desktop case beneath it is the positive control, proving the probe can
// observe an overflow-free document rather than always reporting one.
it('keeps the projects toolbar inside the viewport at 390', function () {
    seedTwoProjects();

    $extent = resizeAndSettle(withoutMotion(visit('/oriel-projects')->inLightMode()), 390, 844)
        ->script('(() => { const d = document.documentElement;'
            .' return { scrollWidth: d.scrollWidth, clientWidth: d.clientWidth }; })()');

    expect($extent['scrollWidth'])->toBe($extent['clientWidth']);
});

it('keeps the projects toolbar inside the viewport at desktop width', function () {
    seedTwoProjects();

    $extent = resizeAndSettle(withoutMotion(visit('/oriel-projects')->inLightMode()), 1280, 900)
        ->script('(() => { const d = document.documentElement;'
            .' return { scrollWidth: d.scrollWidth, clientWidth: d.clientWidth }; })()');

    expect($extent['scrollWidth'])->toBe($extent['clientWidth']);
});

/** One row's reviewer create affordance, scoped by the row it sits in. */
function reviewerCreateIn(string $project): string
{
    return '[data-slot="table-body"] tr:has([aria-label="Reviewer for '.$project.'"]) [data-slot="table-edit-select-create"]';
}

/**
 * The reviewer cell's own control. Unscoped the slot matches the status cell too, and nth-based
 * selection would silently follow a column reorder; the accessible name is the stable identity.
 *
 * It is a combobox input rather than a listbox trigger, because the column declares
 * `searchableOptions()`. A combobox input is what takes focus, so the composed name is still the
 * identity and still what a reader hears.
 */
const REVIEWER_CELL = '[data-slot="table-edit-select-search"][aria-label="Reviewer for Apollo"]';

/**
 * The per-row fetch is something the client does, and the rendered listbox would look identical if
 * the server had embedded the list. So the assertion is the request, read off the resource
 * timeline across both transports (the fetch rides Inertia's http client, whose initiatorType is
 * not guaranteed to be one of them), and it returns the request's own path so the substituted row
 * key is the thing asserted rather than merely that something was fetched.
 */
/**
 * The option labels in the OPEN listbox, in order, as one string. Scoped on
 * purpose: `assertDontSee` is page-wide, and the owner's name also appears in the
 * stacked-avatar alt text, so a page-wide absence assertion would be asserting
 * something else entirely. The selectable placeholder is a real option and is
 * included, because leaving it out would hide the difference between a row that
 * offers nothing and a row that cannot be cleared.
 */
function openListboxOptions(): string
{
    return <<<'JS'
    Array.from(document.querySelectorAll('[role="listbox"] [role="option"]'))
        .map(function (el) { return el.textContent.trim(); })
        .join(' | ')
    JS;
}

function reviewerOptionRequests(): string
{
    return <<<'JS'
(function () {
    var hits = window.performance.getEntriesByType('resource').filter(function (e) {
        return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
            && e.name.indexOf('/reviewer-options') !== -1;
    });

    return hits.length + '|' + hits.map(function (e) {
        var url = new URL(e.name);

        return url.pathname + url.search;
    }).join(',');
})()
JS;
}

function seedApolloWithOwner(): array
{
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $grace = User::factory()->create(['name' => 'Grace Hopper']);

    return [
        Project::factory()->create([
            'name' => 'Apollo',
            'status' => 'planned',
            'code' => 'AB-123',
            'owner_id' => $ada->id,
            'reviewer_id' => null,
        ]),
        $ada,
        $grace,
    ];
}

// A click on the chevron icon itself must open the select: an element outside every element the
// row's navigation guard skips would navigate the row instead.
it('opens both editable selects from their chevrons and never leaves the table', function () {
    [$apollo] = seedApolloWithOwner();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $reviewerChevron = '[data-slot="table-edit-select-combobox"]:has('.REVIEWER_CELL.') svg >> nth=0';
    $iconIsHit = <<<'JS'
    (function () {
        var input = document.querySelector('[data-slot="table-edit-select-search"][aria-label="Reviewer for Apollo"]');
        var icon = input.closest('[data-slot="table-edit-select-combobox"]').querySelector('svg');
        var r = icon.getBoundingClientRect();
        var hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
        return r.width > 0 && (hit === icon || icon.contains(hit));
    })()
    JS;
    expect($page->script($iconIsHit))->toBeTrue();

    $page->click($reviewerChevron)
        ->assertVisible('[role="listbox"]')
        ->assertPathIs('/oriel-projects');
    eventually(fn () => expect($page->script(openListboxOptions()))->toBe('Unassigned | Grace Hopper'));

    $page->keys('[role="listbox"]', ['Escape'])
        ->click('[data-slot="table-edit-select"][aria-label="Status for Apollo"] svg')
        ->assertVisible('[role="listbox"]')
        ->assertPathIs('/oriel-projects')
        ->assertNoJavaScriptErrors();
    expect($page->script(openListboxOptions()))->toBe('Planned | Active');
});

it('navigates from a display cell but from no part of an editable one', function () {
    [$apollo] = seedApolloWithOwner();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $clickCellItself = fn (string $key): string => <<<JS
    (function () {
        var head = document.querySelector('[data-slot="table-head"][data-oriel-col-key="{$key}"]');
        var cell = document.querySelector('[data-slot="table-body"] tr').children[head.cellIndex];
        cell.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        return head.cellIndex;
    })()
    JS;

    // Every navigation the router starts is counted, cancelled or not, so the budget cell's one
    // below is the settled signal that the four clicks before it started none. The partial reloads
    // the destination's lazy managers ask for once painted are not navigations.
    $page->script('window.__visits = 0; document.addEventListener("inertia:start", (event) => { if (event.detail.visit.only.length === 0) window.__visits++; })');

    foreach (['is_featured', 'status', 'reviewer_id', 'code'] as $key) {
        expect($page->script($clickCellItself($key)))->toBeGreaterThanOrEqual(0);
        $page->assertPathIs('/oriel-projects');
    }

    $page->script($clickCellItself('budget'));
    $page->assertPathIs("/oriel-projects/{$apollo->id}");

    expect($page->script('window.__visits'))->toBe(1);
});

// v5 floors an editable text input at 12rem (`.fi-ta-text-input`, `min-w-48`); without a floor the
// column shrinks to its header and clips the value.
it('paints the editable code input wide enough to show its whole value, in both modes', function () {
    Project::factory()->create(['name' => 'Apollo', 'code' => 'ABCD-123']);

    $geometry = <<<'JS'
    (function () {
        var input = document.querySelector('[data-slot="table-edit-input"][aria-label="Code for Apollo"]');
        return JSON.stringify({
            width: Math.round(input.getBoundingClientRect().width),
            clipped: input.scrollWidth > input.clientWidth,
            value: input.value,
        });
    })()
    JS;

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = withoutMotion(visit('/oriel-projects')->{$mode}());
        $painted = json_decode($page->script($geometry), true);

        expect($painted['value'])->toBe('ABCD-123')
            ->and($painted['width'])->toBeGreaterThanOrEqual(192)
            ->and($painted['clipped'])->toBeFalse();
        $page->assertNoAccessibilityIssues();
    }
});

it('fetches a reviewer list once, on open, for that row only', function () {
    [$apollo, $ada, $grace] = seedApolloWithOwner();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    // Nothing on mount: a table of lazy cells costs no requests to render.
    expect($page->script(reviewerOptionRequests()))->toBe('0|');

    $page->click(REVIEWER_CELL)
        ->assertVisible('[role="listbox"]')
        ->assertNoJavaScriptErrors();

    // Ada owns Apollo, so the row does not offer her; Grace is offered. This is
    // the row's own declaration answering, not a table-wide list.
    eventually(fn () => expect($page->script(openListboxOptions()))->toBe('Unassigned | Grace Hopper'));

    // Exactly one request, carrying THIS row's key and the empty term the lazy
    // mode asks for.
    expect($page->script(reviewerOptionRequests()))
        ->toBe("1|/oriel-projects/{$apollo->id}/reviewer-options?search=");

    // Closing and reopening asks nothing further: one list per cell. Escape goes
    // to the LISTBOX, not the body: the open portal is a dismissable layer, so a
    // key sent elsewhere leaves it open and the next click lands on the overlay.
    $page->keys('[role="listbox"]', ['Escape'])
        ->click(REVIEWER_CELL)
        ->assertVisible('[role="listbox"]');

    expect($page->script(reviewerOptionRequests()))
        ->toBe("1|/oriel-projects/{$apollo->id}/reviewer-options?search=");
});

it('sends what a reader types to the row own options route', function () {
    // A combobox that filtered only in the client would look identical on this page, so the
    // request is the assertion: the term must reach the endpoint, carrying this row's key.
    [$apollo, $ada, $grace] = seedApolloWithOwner();
    $katherine = User::factory()->create(['name' => 'Katherine Johnson']);

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $page->click(REVIEWER_CELL)
        ->assertVisible('[role="listbox"]')
        ->assertNoJavaScriptErrors();

    // Opening browses everything the row offers: Ada owns Apollo and so is not
    // among them, which is the row's own declaration answering.
    eventually(fn () => expect($page->script(openListboxOptions()))
        ->toBe('Unassigned | Grace Hopper | Katherine Johnson'));

    // Waiting on the NARROWING rather than on Katherine, who was already listed
    // before a single character was typed: an assertion that she is visible would
    // pass without the term ever leaving the browser. Grace disappearing is a
    // thing only the server's answer can do.
    $page->fill(REVIEWER_CELL, 'kath')
        ->assertDontSee('Grace Hopper')
        ->assertVisible('[role="option"]:has-text("Katherine Johnson")');

    // TWO requests now: the unsearched page on open, then the term. The second
    // carries both the row key and the term, which is the whole of the member.
    expect($page->script(reviewerOptionRequests()))
        ->toBe("2|/oriel-projects/{$apollo->id}/reviewer-options?search=,/oriel-projects/{$apollo->id}/reviewer-options?search=kath");

    // The list narrowed to what the server returned, and the clear affordance
    // stayed: emptying a value is not a search result.
    expect($page->script(openListboxOptions()))->toBe('Unassigned | Katherine Johnson');
});

it('scans clean while the searchable cell is open, in both modes', function () {
    // The ORDINARY assertion on purpose. reka's ComboboxContentImpl calls
    // useHideOthers(parentElement) rather than useHideOthers(content), so unlike
    // the Select beside it a combobox suppresses nothing and there is nothing for
    // assertOpenOverlayAccessible() to exclude; that helper refuses to run here.
    seedApolloWithOwner();

    foreach ([true, false] as $light) {
        $page = withoutMotion($light
            ? visit('/oriel-projects')->inLightMode()
            : visit('/oriel-projects')->inDarkMode());

        $page->click(REVIEWER_CELL)
            ->assertVisible('[role="listbox"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// Past v5: a cell that mints its own option.

it('keeps the create affordance in the cell without growing the row', function () {
    // The affordance is a control in a cell, so this asserts computed geometry. It sits outside
    // the listbox, which also means no scroll past fifty options to reach it: the vendored
    // SelectContent renders its slot inside reka's scroll viewport.
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    User::factory()->count(40)->create();
    Project::factory()->create(['name' => 'Apollo', 'status' => 'planned', 'owner_id' => $ada->id]);

    $page = resizeAndSettle(withoutMotion(visit('/oriel-projects')->inLightMode()), 1280, 900);

    // Visible with nothing opened at all.
    $page->assertVisible('[data-slot="table-edit-select-create"]');

    $geometry = $page->script(<<<'JS'
    (function () {
        var trigger = document.querySelector('[data-slot="table-edit-select-search"][aria-label^="Reviewer"]');
        var cell = trigger.closest('td');
        var create = cell.querySelector('[data-slot="table-edit-select-create"]');
        var box = cell.getBoundingClientRect();
        var button = create.getBoundingClientRect();
        var triggerBox = trigger.getBoundingClientRect();

        return [
            create !== null,
            button.right <= box.right + 1,
            Math.round((button.top + button.height / 2) - (triggerBox.top + triggerBox.height / 2)),
            Math.round(trigger.closest('tr').getBoundingClientRect().height) < 64,
        ].join(',');
    })()
    JS);

    // In its own cell, inside the cell's box, optically centred against the
    // trigger, and the row still a single line high.
    expect($geometry)->toBe('true,true,0,true');
});

it('routes a created pair to the cell that opened the modal, not its neighbour', function () {
    // The two-candidate staging at cell scale: two reviewer cells, both able to create. The pair
    // must reach the one that minted the token, and the other must not move.
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $apollo = Project::factory()->create(['name' => 'Apollo', 'status' => 'planned', 'owner_id' => $ada->id]);
    $borealis = Project::factory()->create(['name' => 'Borealis', 'status' => 'planned', 'owner_id' => $ada->id]);

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    // Records every cell write, so the negative read below waits on all of them having answered.
    $page->script(<<<'JS'
        window.__cellWrites = [];
        if (!window.__cellWriteProbe) {
            window.__cellWriteProbe = true;
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) {
                if (/\/cell$/.test(String(url))) {
                    const entry = { url: String(url), done: false };
                    window.__cellWrites.push(entry);
                    this.addEventListener('loadend', () => setTimeout(() => { entry.done = true; }));
                }
                return open.apply(this, arguments);
            };
        }
    JS);

    // Scoped to Borealis's own row, so the token under test is that cell's.
    $page->click(reviewerCreateIn('Borealis'))
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Grace Hopper')
        ->fill('[data-slot="dialog-content"] input >> nth=1', 'grace@example.com')
        ->click('[data-slot="dialog-content"] button:has-text("Create")')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertNoJavaScriptErrors();

    $grace = User::query()->where('email', 'grace@example.com')->firstOrFail();

    // Borealis took it; Apollo, whose cell holds no token, did not.
    eventually(fn () => expect($borealis->fresh()->reviewer_id)->toBe($grace->id));
    // Settled: exactly one cell write was sent, Borealis's, and it has answered.
    eventually(fn () => expect($page->script('JSON.stringify(window.__cellWrites.map((w) => ({ url: new URL(w.url, location.href).pathname, done: w.done })))'))
        ->toBe(json_encode([['url' => "/oriel-projects/{$borealis->id}/cell", 'done' => true]], JSON_UNESCAPED_SLASHES)));
    expect($apollo->fresh()->reviewer_id)->toBeNull();
});

// The cross axis on a table column. Asserted as the resolved style rather than the class, because
// a class that tailwind-merge fails to win with is still present on the element while the cell
// keeps the vendored middle.
it('puts a cross-axis column at the top of its cell and leaves its neighbours alone', function () {
    $owner = User::factory()->create(['name' => 'Ada Lovelace']);
    Project::factory()->count(2)->create(['owner_id' => $owner->id]);

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $axis = $page->script(
        '(() => {'
        .' const heads = [...document.querySelectorAll(\'[data-slot="table-head"][data-oriel-col]\')];'
        .' const row = document.querySelector(\'[data-slot="table-body"] tr\');'
        .' const cells = [...row.querySelectorAll("td")];'
        // A cell is paired with its heading by PAINTED POSITION rather than by
        // index: the row carries leading and trailing control cells that the
        // header row does not, so an index offset is wrong at one end or the
        // other and silently measures a neighbour.
        .' const at = (k) => {'
        .'  const head = heads.find((h) => h.getAttribute("data-oriel-col-key") === k);'
        .'  const left = Math.round(head.getBoundingClientRect().left);'
        .'  return cells.find((c) => Math.round(c.getBoundingClientRect().left) === left);'
        .' };'
        .' return {'
        .'  region: getComputedStyle(at("metadata.region")).verticalAlign,'
        .'  code: getComputedStyle(at("code")).verticalAlign,'
        .'  regionHead: getComputedStyle(heads.find((h) => h.getAttribute("data-oriel-col-key") === "metadata.region")).verticalAlign,'
        .'  topCells: document.querySelectorAll("td.align-top").length,'
        .'  rows: document.querySelectorAll(\'[data-slot="table-body"] tr\').length,'
        .' };'
        .' })()',
    );

    expect($axis['region'])->toBe('top')
        // POSITIVE CONTROL: a sibling column that set nothing keeps the
        // vendored middle, so this cannot pass on a table aligned top wholesale.
        ->and($axis['code'])->toBe('middle')
        // The heading never takes it: v5 applies the axis to the cell alone.
        ->and($axis['regionHead'])->toBe('middle')
        // One per row, so the flag reached every row rather than only the first.
        ->and($axis['topCells'])->toBe($axis['rows']);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// wrapHeader() is the heading's own opt-out. The assertion is the heading's painted height in line
// boxes, not the class: a heading that carries whitespace-normal and still fits on one line proves
// nothing.
it('wraps a long heading onto a second line without wrapping the cells below it', function () {
    $owner = User::factory()->create(['name' => 'Ada Lovelace']);
    Project::factory()->count(2)->create(['owner_id' => $owner->id]);

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $wrap = $page->script(
        '(() => {'
        .' const heads = [...document.querySelectorAll(\'[data-slot="table-head"][data-oriel-col]\')];'
        .' const byKey = (k) => heads.find((h) => h.getAttribute("data-oriel-col-key") === k);'
        // The HEADING CELL is as tall as the tallest heading in the row, so its
        // own height says nothing about whether THIS heading wrapped. The inner
        // content box is what grows with the text, and that is what is counted.
        .' const lines = (el) => Math.round(el.getBoundingClientRect().height / parseFloat(getComputedStyle(el).lineHeight));'
        .' const content = (el) => el.querySelector("div") || el;'
        .' const retainer = byKey("metadata.retainer_cents");'
        .' const budget = byKey("budget");'
        .' const row = document.querySelector(\'[data-slot="table-body"] tr\');'
        .' const cells = [...row.querySelectorAll("td")];'
        .' const at = (k) => {'
        .'  const head = byKey(k);'
        .'  const left = Math.round(head.getBoundingClientRect().left);'
        .'  return cells.find((c) => Math.round(c.getBoundingClientRect().left) === left);'
        .' };'
        .' return {'
        .'  retainerLines: lines(content(retainer)),'
        .'  budgetLines: lines(content(budget)),'
        .'  retainerHeadWhiteSpace: getComputedStyle(retainer).whiteSpace,'
        .'  retainerCellWhiteSpace: getComputedStyle(at("metadata.retainer_cents")).whiteSpace,'
        .' };'
        .' })()',
    );

    expect($wrap['retainerLines'])->toBe(2)
        // POSITIVE CONTROL: the sibling money column beside it, which set no
        // wrapHeader, stays on one line at the same viewport.
        ->and($wrap['budgetLines'])->toBe(1)
        ->and($wrap['retainerHeadWhiteSpace'])->toBe('normal')
        // The cells below it keep their single line, which is the split v5 draws.
        ->and($wrap['retainerCellWhiteSpace'])->toBe('nowrap');

    $page->assertNoJavaScriptErrors();
});

// The column manager's chrome. The modal layout, the two-column list, the footer reset (a modal
// always puts it there, after Apply, as v5's does) and a relabelled trigger, all on one table.
it('opens the column manager as a modal, stages its toggles, and applies them together', function () {
    tunersProject();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    // The relabelled trigger. The label replaces the localized string in place,
    // so it is the accessible name rather than a second attribute.
    $trigger = $page->script(
        '(() => { const t = document.querySelector(\'[data-slot="table-column-manager-trigger"]\');'
        .' return { label: t.getAttribute("aria-label"), title: t.getAttribute("title") }; })()',
    );

    expect($trigger['label'])->toBe('Choose columns')
        ->and($trigger['title'])->toBe('Choose columns');

    $page->click('[data-slot="table-column-manager-trigger"]');

    // Read once the modal is drawn, not after a fixed pause: null until it is.
    $panel = static fn (): ?array => $page->script(
        '(() => {'
        .' const surface = document.querySelector(\'[data-slot="table-column-manager"]\');'
        .' if (surface === null) return null;'
        .' const list = surface.querySelector(".grid");'
        .' const toggles = [...surface.querySelectorAll(\'[data-slot="table-column-toggle"]\')];'
        .' const lefts = new Set(toggles.map((t) => Math.round(t.getBoundingClientRect().left)));'
        .' return {'
        .'  isDialog: surface.getAttribute("role") === "dialog",'
        .'  tracks: lefts.size,'
        .'  resets: surface.querySelectorAll(\'[data-slot="table-column-manager-reset"]\').length,'
        .'  resetBelowToggles: surface.querySelector(\'[data-slot="table-column-manager-reset"]\').getBoundingClientRect().top > toggles[toggles.length - 1].getBoundingClientRect().bottom,'
        .'  resetOnApplyRow: (() => { const a = surface.querySelector(\'[data-slot="table-column-manager-apply"]\').getBoundingClientRect(); const b = surface.querySelector(\'[data-slot="table-column-manager-reset"]\').getBoundingClientRect(); return Math.round((a.top + a.height / 2) - (b.top + b.height / 2)); })(),'
        .'  resetAfterApply: surface.querySelector(\'[data-slot="table-column-manager-reset"]\').getBoundingClientRect().left > surface.querySelector(\'[data-slot="table-column-manager-apply"]\').getBoundingClientRect().right,'
        .'  hasApply: !!surface.querySelector(\'[data-slot="table-column-manager-apply"]\'),'
        .'  listGrid: list ? getComputedStyle(list).gridTemplateColumns.split(" ").length : null,'
        .' }; })()',
    );

    // A dialog rather than a popover, which is the layout member.
    eventually(fn () => expect($panel())->not->toBeNull()
        ->and($panel()['isDialog'])->toBeTrue()
        // TWO PAINTED TRACKS, not a class: a grid class that loses to the
        // vendored one still reads as present while the list stays single file.
        ->and($panel()['listGrid'])->toBe(2)
        ->and($panel()['tracks'])->toBe(2)
        // The modal paints one reset, beneath the last toggle and on the Apply row, centre to
        // centre, although Header is the default.
        ->and($panel()['resets'])->toBe(1)
        ->and($panel()['resetBelowToggles'])->toBeTrue()
        ->and($panel()['resetOnApplyRow'])->toBe(0)
        ->and($panel()['resetAfterApply'])->toBeTrue()
        ->and($panel()['hasApply'])->toBeTrue());

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// This table asks for the filter form's reset in the footer, the non-default. Where it paints is
// the claim, so it is measured: below the last control, on the Apply row.
it('paints the footer filter reset beneath the controls, beside Apply', function () {
    $owner = User::factory()->create(['name' => 'Ada Lovelace']);
    Project::factory()->create(['name' => 'Apollo', 'status' => 'active', 'owner_id' => $owner->id]);

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = withoutMotion(visit('/oriel-projects?filter[status][value]=active')->{$mode}());

        $page->click('[data-slot="table-filters-trigger"]');

        // Read once the dropdown is drawn, not after a fixed pause: null until it is.
        $geometry = static fn (): ?string => $page->script(<<<'JS'
        (() => {
            const form = document.querySelector('[data-oriel-table-filters]');
            if (form === null) return null;
            const resets = form.querySelectorAll('[data-slot="table-filters-reset"]');
            const reset = resets[0].getBoundingClientRect();
            const apply = form.querySelector('[data-slot="table-filters-apply"]').getBoundingClientRect();
            const grid = form.querySelector('[data-oriel-table-filters-grid]').getBoundingClientRect();

            return [
                resets.length,
                resets[0].textContent.trim(),
                form.querySelector('[data-slot="table-filters-header"]') === null,
                reset.top >= grid.bottom,
                Math.round((reset.top + reset.height / 2) - (apply.top + apply.height / 2)),
                reset.left > apply.right,
            ].join(',');
        })()
        JS);

        // One reset under filtersResetAction()'s word, no header row left to hold it, beneath the
        // controls, on Apply's row, and after Apply.
        eventually(fn () => expect($geometry())->toBe('1,Clear the form,true,true,0,true'));

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    }
});

// A relationship aggregate column. The column is toggled hidden by default for the demo's width,
// so the reveal is part of the assertion and not setup noise: what it pins is that the sub-select
// ran for a column the reader had put away, which is this port's one deliberate divergence from
// v5's visible-columns gate (the browser keeps that choice, where the server cannot see it).
it('shows a relationship count in its cell and its footer, for a column the reader reveals', function () {
    $busy = Project::factory()->create(['name' => 'Wire protocol v2', 'archived_at' => null]);
    $quiet = Project::factory()->create(['name' => 'Renderer audit', 'archived_at' => null]);

    Task::factory()->count(3)->for($busy)->create();
    Task::factory()->for($quiet)->create();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode())
        ->click('[data-slot="table-column-manager-trigger"]')
        ->click('[data-column-key="tasks_count"]')
        ->click('[data-slot="table-column-manager-apply"]');

    // The cell carries the count Laravel wrote, and the footer carries their total: the summary
    // reads the same builder through a sub-select and sees the alias for free.
    // Apply is a request, so the read waits on the redrawn table rather than a fixed pause.
    $cells = static fn (): array => $page->script(
        '(() => {'
        .' const index = [...document.querySelectorAll("thead th")]'
        .'  .findIndex((th) => th.innerText.trim() === "Tasks");'
        .' const cellText = (row) => row.children[index] ? row.children[index].innerText.trim() : null;'
        .' const summary = document.querySelector(\'[data-slot="table-summary"]\');'
        .' return {'
        .'  index,'
        .'  rows: [...document.querySelectorAll("tbody tr")].map(cellText),'
        .'  footer: summary === null ? null : summary.innerText,'
        .' }; })()',
    );

    eventually(fn () => expect($cells()['index'])->toBeGreaterThan(-1)
        ->and($cells()['rows'])->toContain('3')
        ->and($cells()['rows'])->toContain('1')
        // The footer's own total over the two seeded projects. The summary row is indexed
        // differently from the header row, so this reads the footer's text rather than a
        // positional cell, and it asserts the number, because a presence assertion passes on an
        // empty footer cell.
        ->and($cells()['footer'])->toContain('Total4'));

    // A summary row is not interactive, so the pointer resting on it must not tint it into a
    // contrast failure for its muted labels.
    $page->hover('[data-slot="table-summary"] [data-oriel-summary-row="Total"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('draws a refused cell edit\'s toast exactly once when the lazy stats\' read lands behind the edit', function () {
    [$apollo] = seedApolloWithOwner();

    // The probe is in place before the list's first request: the list is opened from another page.
    $page = withoutMotion(visit('/oriel-check'))->assertSee('Oriel link check');
    $page->script(holdBackgroundReads('/oriel-projects/'.$apollo->id.'/cell$'));
    $page->click('[aria-label="Main"] a[href$="/oriel-projects"]')->assertPresent('[data-testid="code-control"]');
    // Both widget bands' reads are held in the browser.
    eventually(fn () => expect(collect(backgroundReadRequests($page))->filter(fn (array $request): bool => $request['held'] && ! $request['aborted'])->pluck('partial')->sort()->values()->all())
        ->toBe(['regions.widgets-footer-0', 'regions.widgets-header-0,regions.widgets-header-1,regions.widgets-header-2']));

    $page->fill('[data-testid="code-control"]', 'TOO-LONG-CODE')->keys('[data-testid="code-control"]', 'Enter');

    // Every request has ended, the held read included, which reached the server behind the edit.
    eventually(fn () => expect(collect(backgroundReadRequests($page))->every(fn (array $request): bool => $request['done'] && (! $request['held'] || $request['status'] !== null)))->toBeTrue());
    $requests = collect(backgroundReadRequests($page));
    $edit = $requests->sole(fn (array $request): bool => $request['method'] === 'PATCH');
    $late = $requests->filter(fn (array $request): bool => $request['held']);

    expect($edit['status'])->toBe(422)
        ->and($late)->not->toBeEmpty()
        ->and($late->every(fn (array $request): bool => $request['status'] === 200 && $request['sentAt'] > $edit['sentAt']))->toBeTrue();

    // The stats the late read carried are drawn, so its answer has been applied by now.
    $page->assertSee('Projects in view');
    expect($page->script('document.querySelectorAll(\'[data-sonner-toast]\').length'))->toBe(1)
        ->and($page->script('document.querySelector(\'[data-sonner-toast]\').textContent'))->toContain('Could not save');
    $page->assertNoJavaScriptErrors();
});

it('loads the header band at once and the footer band, below the fold, only once scrolled near, each in one background request', function () {
    Project::factory()->count(12)->create();

    // The recorder is in place before the list's first request: the list is opened from another
    // page. Released at once, so it records every request and holds none.
    $page = withoutMotion(visit('/oriel-check'))->assertSee('Oriel link check');
    resizeAndSettle($page, 1280, 600);
    $page->script(holdBackgroundReads('^$'));
    $page->script('window.__bgRelease(); true');
    $page->click('[aria-label="Main"] a[href$="/oriel-projects"]');

    $bands = fn (): array => collect(backgroundReadRequests($page))->filter(fn (array $request): bool => str_contains((string) $request['partial'], 'widgets-'))->values()->all();

    // In view at paint: the header band's three regions in one request, with no scroll.
    eventually(fn () => expect(array_column($bands(), 'partial'))->toBe(['regions.widgets-header-0,regions.widgets-header-1,regions.widgets-header-2']));
    $page->assertSee('Projects in view');
    eventually(fn () => expect(collect($bands())->every(fn (array $request): bool => $request['done']))->toBeTrue());

    // Settled, the footer below the fold has asked for nothing.
    expect($page->script('document.scrollingElement.scrollTop'))->toBe(0)
        ->and($page->script('document.scrollingElement.scrollHeight > window.innerHeight + 200'))->toBeTrue()
        ->and(array_column($bands(), 'partial'))->toHaveCount(1);

    $page->script('window.scrollTo(0, document.scrollingElement.scrollHeight); true');
    $page->assertSee('In the bin');

    $requests = $bands();

    expect(array_column($requests, 'partial'))->toBe(['regions.widgets-header-0,regions.widgets-header-1,regions.widgets-header-2', 'regions.widgets-footer-0'])
        ->and(array_column($requests, 'background'))->toBe([true, true])
        ->and(collect($requests[1]['headers'])->first(fn (array $header): bool => strtolower($header[0]) === 'x-oriel-background'))->toBe(['X-Oriel-Background', '1']);
});

/** Records every POST the page sends: its path, its query and its decoded JSON body. */
const PROJECT_VIEW_POSTS = <<<'JS'
    (() => {
        window.__posts = [];
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) { this.__call = { method: String(method).toUpperCase(), url: new URL(String(url), location.href) }; return open.apply(this, arguments); };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__call && this.__call.method === 'POST') {
                window.__posts.push({ path: this.__call.url.pathname, search: this.__call.url.search });
            }
            return send.apply(this, arguments);
        };
    })()
JS;

// D35: the budget entry carries an action that runs a closure on the view page's call route with the project as its record. The click sends that address, and the toast the closure sent arrives.
it('runs the budget entry\'s action: the call is posted to the view page\'s call route and the closure\'s toast arrives', function (string $mode) {
    $project = seedViewableProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->{$mode}())->assertSee('View Wire protocol v2')->assertPresent('[data-slot="entry-action"]');
    $page->assertNoAccessibilityIssues();
    $page->script(PROJECT_VIEW_POSTS);

    $page->click('[data-slot="entry-action"] button')
        ->assertSeeIn('[data-sonner-toast]', 'Reviewed the budget of Wire protocol v2');

    expect($page->script('window.__posts'))->toBe([['path' => "/oriel-projects/{$project->id}/_oriel/call/review-budget", 'search' => '']]);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);
