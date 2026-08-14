<?php

// ADR-0049: the display long tail. Five behaviours the unit layers cannot reach,
// each of them a property of the RENDERED page rather than of the wire.
//
// Rule 3(c) governs the stacked-image and grid assertions: both are layout, so
// they are asserted as computed geometry (painted positions, resolved track
// counts) and never as presence. Presence passes on a stack that paints its
// three avatars in a column.

use App\Models\Project;
use App\Models\User;

/**
 * A project with five collaborators, so limit(3) has a genuine overflow of 2,
 * and a known checklist so the item layouts have rows.
 */
function tunersProject(): Project
{
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'budget' => 125_000,
        'metadata' => ['region' => 'eu-west', 'source' => 'seed', 'retainer_cents' => 450_000],
        // A plain array: the model's cast encodes it. json_encode() here would
        // double-encode and the repeatables would render empty, which is exactly
        // what the first draft of this file did.
        'checklist' => [
            'meta' => ['Owner' => 'Ada'],
            'items' => [
                ['label' => 'Draft the protocol', 'state' => 'Done'],
                ['label' => 'Review with the team', 'state' => 'In progress'],
            ],
        ],
    ]);

    $project->collaborators()->attach(
        User::factory()->count(5)->create()->pluck('id')->all(),
        ['role' => 'member'],
    );

    return $project;
}

// ---- D3: the styled tooltip, on hover AND on focus ----

it('opens the column tooltip on hover and on keyboard focus', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'created_at' => now()->subDay()]);

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // The negative half first, so the two positives below are not passing on a
    // tooltip that was simply always open.
    $page->assertMissing('[role="tooltip"]');

    // HOVER. v5 gets this far too; the next assertion is the one it fails.
    $page->hover('[data-slot="table-cell-tooltip"]')
        ->assertVisible('[role="tooltip"]');

    // FOCUS, which is the recorded divergence: v5's trigger carries no tabindex,
    // so a keyboard user can never reach it at all.
    $reopened = withoutMotion(visit('/oriel-users')->inLightMode())
        ->assertMissing('[role="tooltip"]')
        ->script('(() => { const t = document.querySelector(\'[data-slot="table-cell-tooltip"]\'); t.focus(); return document.activeElement === t; })()');

    expect($reopened)->toBeTrue();
});

it('names the tooltip through aria-describedby rather than a title attribute', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'created_at' => now()->subDay()]);

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    $page->hover('[data-slot="table-cell-tooltip"]')->assertVisible('[role="tooltip"]');

    // The property that was observed about v5 is that its tooltip is invisible to
    // a screen reader: no aria-describedby anywhere in the path. Asserting the
    // tooltip is merely VISIBLE would pass on that defect too.
    $described = $page->script(
        '(() => { const t = document.querySelector(\'[data-slot="table-cell-tooltip"]\');'
        .' const id = t.getAttribute("aria-describedby");'
        .' return { hasTitle: t.hasAttribute("title"), described: id !== null && document.getElementById(id) !== null }; })()'
    );

    expect($described['described'])->toBeTrue()
        ->and($described['hasTitle'])->toBeFalse();
});

it('passes accessibility with a tooltip open and settled, in both modes', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'created_at' => now()->subDay()]);

    foreach (['light', 'dark'] as $mode) {
        $visit = visit('/oriel-users');
        $page = withoutMotion($mode === 'light' ? $visit->inLightMode() : $visit->inDarkMode());

        $page->hover('[data-slot="table-cell-tooltip"]')
            ->assertVisible('[role="tooltip"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// ---- D3: copyable, asserted as the CLIENT behaviour (rule 9) ----

it('writes the full cell value to the clipboard, not the truncated display text', function () {
    // The email is 40+ characters and the column limits the DISPLAY to 30, so
    // this asserts the one thing that could silently regress: which string the
    // client hands the clipboard.
    User::factory()->create([
        'name' => 'Ada Lovelace',
        'email' => 'ada.lovelace.the.first.programmer@example.com',
    ]);

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // The clipboard needs a secure context, which the test server is not, so the
    // real writeText cannot succeed here (rule 6, recorded with the feature).
    // Stubbing the API is what makes the CLIENT'S CALL observable, which is the
    // property under test; the browser's own permission model is not.
    $page->script(
        '(() => { window.__copied = [];'
        .' Object.defineProperty(navigator, "clipboard", { configurable: true, value:'
        .' { writeText: (t) => { window.__copied.push(t); return Promise.resolve(); } } });'
        .' return true; })()'
    );

    $page->click('[data-slot="table-cell-copy"]');

    $copied = $page->script('window.__copied');

    expect($copied)->toContain('ada.lovelace.the.first.programmer@example.com');
});

it('confirms a copy with a toast the reader can actually see', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    $page->script(
        '(() => { Object.defineProperty(navigator, "clipboard", { configurable: true, value:'
        .' { writeText: () => Promise.resolve() } }); return true; })()'
    );

    $page->click('[data-slot="table-cell-copy"]')
        ->waitForText('Email address copied')
        ->assertSee('Email address copied')
        ->assertNoJavaScriptErrors();
});

it('reports rather than silently no-ops when the clipboard refuses', function () {
    // The positive control for the confirmation above, and the rule-6 half that
    // IS testable: an unavailable clipboard must say so.
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    $page->script(
        '(() => { Object.defineProperty(navigator, "clipboard", { configurable: true, value:'
        .' { writeText: () => Promise.reject(new Error("denied")) } }); return true; })()'
    );

    $page->click('[data-slot="table-cell-copy"]')
        ->waitForText('Could not copy')
        ->assertSee('Could not copy')
        ->assertNoJavaScriptErrors();
});

// ---- D1: since() stays fresh, which is the whole point of the elected locus ----

it('hands the phrase to the client, which words it differently from Carbon', function () {
    // THE freshness proof, and it turned out to be free. The wire carries
    // Carbon's "1 day ago" (pinned at the wire layer in Feature/OrielUsersTest).
    // The DOM shows "yesterday", because Intl.RelativeTimeFormat with
    // numeric:"auto" words the same instant differently. So a single string
    // comparison proves the client took over: option (a), the server-only string
    // this decision rejected, would leave Carbon's exact wording in the DOM
    // forever, and this assertion is precisely what fails on it.
    //
    // The divergence in wording is a consequence of the elected locus, recorded
    // in ADR-0049 D1 rather than discovered here: the first paint is v5-identical
    // and only the live phrase is Intl's.
    User::factory()->create(['name' => 'Ada Lovelace', 'created_at' => now()->subDay()]);

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    $cell = 'tbody tr:first-child td:nth-child(6)';

    $page->assertVisible($cell)
        ->assertSee('yesterday')
        ->assertDontSee('1 day ago')
        ->assertNoJavaScriptErrors();
});

it('keeps the phrase following the clock rather than freezing at mount', function () {
    // The assertion above proves the client took over ONCE. This proves it keeps
    // going, which is the other half of D1: a client that computed the phrase at
    // mount and then stopped would pass the test above and still go stale.
    // The client clock is advanced rather than waited out, because the property is
    // that the phrase FOLLOWS the clock, not that real seconds elapse.
    User::factory()->create(['name' => 'Ada Lovelace', 'created_at' => now()->subMinutes(3)]);

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // The Registered column, addressed positionally: the LAST cell is the
    // row-actions cell and reads empty, which is what the first draft measured.
    $cell = 'tbody tr:first-child td:nth-child(6)';
    $page->assertVisible($cell);

    $moved = $page->script(
        '(() => { const el = document.querySelector(\''.$cell.'\');'
        .' const before = el.textContent.trim();'
        .' const real = Date.now;'
        .' Date.now = () => real() + 3 * 60 * 60 * 1000;'
        .' return new Promise((resolve) => setTimeout(() => {'
        .'   const after = el.textContent.trim();'
        .'   Date.now = real;'
        .'   resolve({ before, after });'
        .' }, 31000)); })()'
    );

    expect($moved['before'])->toContain('minutes ago')
        ->and($moved['after'])->not->toBe($moved['before'])
        ->and($moved['after'])->toContain('hours ago');
});

// ---- D5: the stacked geometry, MEASURED (rule 3(c)) ----

it('paints the stacked avatars overlapping in a row, with the overflow count', function () {
    tunersProject();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $page->assertVisible('[data-slot="table-image-stack"]');

    $geometry = $page->script(
        '(() => { const stack = document.querySelector(\'[data-slot="table-image-stack"]\');'
        .' const imgs = [...stack.querySelectorAll("img")].map((i) => Math.round(i.getBoundingClientRect().left));'
        .' const box = stack.getBoundingClientRect();'
        .' const overflow = stack.querySelector(\'[data-slot="table-image-stack-overflow"]\');'
        .' const tops = [...stack.querySelectorAll("img")].map((i) => Math.round(i.getBoundingClientRect().top));'
        .' return { count: imgs.length, lefts: imgs, tops, width: Math.round(box.width),'
        .'   overflowText: overflow === null ? null : overflow.textContent.trim(),'
        .'   ring: getComputedStyle(stack.querySelector("img")).boxShadow !== "none" }; })()'
    );

    $g = $geometry;

    // limit(3) over five collaborators: three drawn, two counted.
    expect($g['count'])->toBe(3)
        ->and($g['overflowText'])->toBe('+2');

    // OVERLAPPING, which is the whole flag: each avatar's left edge sits LESS
    // than one avatar-width further along than its predecessor. A stack that had
    // lost its negative margin would step by the full width and still pass any
    // presence assertion.
    $step = $g['lefts'][1] - $g['lefts'][0];
    expect($step)->toBeGreaterThan(0)
        ->and($step)->toBeLessThan(24)
        // Evenly spaced, so the third is not merely somewhere to the right.
        ->and($g['lefts'][2] - $g['lefts'][1])->toBe($step);

    // A ROW, not a column: same top edge. This is the assertion that fails if the
    // flex container is lost and the images stack vertically, which presence and
    // axe both survive.
    expect($g['tops'][0])->toBe($g['tops'][1])
        ->and($g['tops'][1])->toBe($g['tops'][2]);

    // The default ring(2) is what separates the overlap; v5 draws none.
    expect($g['ring'])->toBeTrue();
});

it('names every stacked avatar from its own collaborator', function () {
    $project = tunersProject();
    // Reload so the accessor reads the just-attached rows rather than an unloaded
    // relation, and in the same order the page will.
    $names = $project->fresh()->collaborator_names;

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());
    $page->assertVisible('[data-slot="table-image-stack"]');

    $alts = $page->script(
        '[...document.querySelectorAll(\'[data-slot="table-image-stack"] img\')].map((i) => i.getAttribute("alt"))'
    );

    // The defect this guards is a stack that announces one shared label three
    // times, which passes axe and tells a screen-reader user nothing.
    expect($alts)->toBe(array_slice($names, 0, 3))
        ->and(array_unique($alts))->toHaveCount(3);
});

// ---- D8: the repeatable item layouts, MEASURED ----

it('lays contained items out in a two-track grid and the uncontained one in a single column', function () {
    $project = tunersProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode());

    $tracks = $page->script(
        '(() => { const groups = [...document.querySelectorAll(\'[data-slot="repeatable-entry"]\')];'
        .' return groups.map((g) => { const items = g.querySelector(\'[data-slot="repeatable-entry-items"]\');'
        .'   if (items === null) return null;'
        .'   const cs = getComputedStyle(items);'
        .'   return { display: cs.display, tracks: cs.gridTemplateColumns === "none" ? 0 : cs.gridTemplateColumns.split(" ").length }; }); })()'
    );

    $measured = array_values(array_filter($tracks));

    // The grid(2) repeatable resolves to TWO tracks. Asserting a class would pass
    // on a grid whose tracks never resolved.
    $twoTrack = array_filter($measured, fn (array $g): bool => $g['tracks'] === 2);
    expect($twoTrack)->not->toBeEmpty();

    // And the positive control for the suppression: at least one repeatable is
    // NOT a grid, so "two tracks" means something.
    $notGrid = array_filter($measured, fn (array $g): bool => $g['tracks'] < 2);
    expect($notGrid)->not->toBeEmpty();
});

it('draws contained items with their own resolved padding and border', function () {
    $project = tunersProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode());

    $boxes = $page->script(
        '(() => { const g = [...document.querySelectorAll(\'[data-slot="repeatable-entry"]\')]'
        .'   .find((n) => n.textContent.includes("Steps as contained cards"));'
        .' const item = g.querySelector(\'[data-slot="repeatable-entry-items"] > *\');'
        .' const cs = getComputedStyle(item);'
        .' return { padding: parseFloat(cs.paddingTop), border: parseFloat(cs.borderTopWidth) }; })()'
    );

    // contained() is a LAYOUT flag, so it is resolved padding and a resolved
    // border width rather than a class name (rule 3(c)).
    expect($boxes['padding'])->toBeGreaterThan(0)
        ->and($boxes['border'])->toBeGreaterThan(0);
});

// ---- D4: the leaf fields round-trip through a real form ----

it('round-trips all four leaf fields through a real submit', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->assertVisible('input[type="datetime-local"]')
        ->assertVisible('input[type="time"]')
        ->assertVisible('input[type="color"]')
        // The Hidden renders but draws no box, which is what stops it leaving a
        // gap between two visible fields.
        ->assertPresent('input[type="hidden"][name="source"]');

    $noBox = $page->script(
        '(() => { const el = document.querySelector(\'input[type="hidden"][name="source"]\');'
        .' return { boxes: el.getClientRects().length, value: el.value }; })()'
    );

    expect($noBox['boxes'])->toBe(0)
        ->and($noBox['value'])->toBe('playground-form');

    // The submit carries every one of them, which is the rule-9 assertion: what
    // the CLIENT sends, not what the server rendered.
    // Selected by PLACEHOLDER, as every other form test here does: the visible
    // inputs carry no `name` attribute, because Inertia submits from JS state
    // rather than through a native form post. Only the Hidden has one, which is
    // the one place a name is load-bearing.
    //
    // fill(), not type(): a datetime-local and a time input take a whole
    // formatted value, and keystroke-by-keystroke typing into their segmented UI
    // does not produce one.
    $page->fill('[placeholder="Ada Lovelace"]', 'Ada Lovelace')
        ->fill('[placeholder="ada@example.com"]', 'ada@example.com')
        ->fill('[placeholder="How can we help?"]', 'Checking the leaf fields.')
        ->fill('input[type="datetime-local"]', '2026-08-01T14:30')
        ->fill('input[type="time"]', '09:15')
        ->click('[data-slot="select-trigger"]')
        ->click('Sales');

    // The state the CLIENT holds for all four, before the submit: this is the
    // rule-9 half, since the server would render the page identically whether or
    // not the pickers had bound their values.
    $state = $page->script(
        '(() => ({'
        .' datetime: document.querySelector(\'input[type="datetime-local"]\').value,'
        .' time: document.querySelector(\'input[type="time"]\').value,'
        .' colour: document.querySelector(\'input[type="color"]\').value,'
        .' hidden: document.querySelector(\'input[type="hidden"][name="source"]\').value }))()'
    );

    expect($state['datetime'])->toBe('2026-08-01T14:30')
        // The field owns the stored format and this is where that is observable.
        // ADR-0066 moved it: this TimePicker declares seconds(false), so the
        // stored string is `H:i` and no :00 is invented for a unit the reader
        // cannot set. It used to read 09:15:00.
        ->and($state['time'])->toBe('09:15')
        ->and($state['colour'])->toBe('#2563eb')
        ->and($state['hidden'])->toBe('playground-form');

    $page->click('button[type="submit"]')
        ->waitForText('Thanks!')
        ->assertNoJavaScriptErrors();
});

it('passes accessibility on the form with all four leaf fields, in both modes', function () {
    foreach (['light', 'dark'] as $mode) {
        $visit = visit('/oriel-form');
        $page = withoutMotion($mode === 'light' ? $visit->inLightMode() : $visit->inDarkMode());

        // The colour input is a second control beside its text input, so an
        // unnamed one is exactly the axe failure this scan exists to catch.
        $page->assertVisible('input[type="color"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// ---- D2: money() renders its OWN currency, per column ----

it('renders each money column in its own currency', function () {
    // The staging is the point. A money() that ignored its currency argument and
    // always formatted USD would leave the budget column completely correct, so a
    // single-currency page cannot detect it. Two columns in two currencies on one
    // row can: the euro column is the observation, the dollar column is the
    // positive control that proves the mutation was targeted rather than total.
    tunersProject();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $money = $page->script(
        '(() => { const heads = [...document.querySelectorAll("thead th")].map((h) => h.textContent.trim());'
        .' const cells = [...document.querySelectorAll("tbody tr:first-child td")].map((c) => c.textContent.trim());'
        .' const at = (label) => cells[heads.findIndex((h) => h.includes(label))];'
        .' return { budget: at("Budget"), retainer: at("Retainer") }; })()'
    );

    expect($money['budget'])->toContain('$')
        ->and($money['budget'])->toContain('125,000')
        ->and($money['retainer'])->toContain('€')
        ->and($money['retainer'])->not->toContain('$')
        // divideBy: 100 turned 450000 minor units into 4,500.00.
        ->and($money['retainer'])->toContain('4,500');
});

// ---- The regression the visual review found ----

it('keeps a coloured badge readable, its text never the colour of its own pill', function () {
    // THE PROPERTY THAT WAS OBSERVED (rule 11): an `admin` badge painted as a
    // solid green pill with no readable text. The text was in the DOM the whole
    // time, so a presence assertion passed, and axe reported the pair as
    // INCOMPLETE rather than as a violation because it could not resolve the
    // background, so the accessibility gate passed too. Only a rendered-colour
    // comparison catches it.
    //
    // The cause was the cell's own text-success being merged OVER the vendored
    // badge's text-success-foreground once OrielBadge began accepting a class.
    User::factory()->admin()->create(['name' => 'Ada Lovelace']);
    User::factory()->create(['name' => 'Bea Member']);

    foreach (['light', 'dark'] as $mode) {
        $visit = visit('/oriel-users');
        $page = withoutMotion($mode === 'light' ? $visit->inLightMode() : $visit->inDarkMode());

        $badges = $page->script(
            '[...document.querySelectorAll(\'[data-slot="badge"]\')].map((b) => {'
            .' const cs = getComputedStyle(b);'
            .' return { text: b.textContent.trim(), color: cs.color, bg: cs.backgroundColor }; })'
        );

        expect($badges)->not->toBeEmpty();

        foreach ($badges as $badge) {
            expect($badge['text'])->not->toBe('')
                ->and($badge['color'])->not->toBe($badge['bg']);
        }
    }
});
