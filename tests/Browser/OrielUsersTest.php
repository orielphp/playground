<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;

// ADR-0009 layer 4. Factory-seeds a deterministic dataset per scenario; the
// whole Browser suite runs under RefreshDatabase (see tests/Pest.php). The
// first body cell selector pins row order.

// The selection checkbox column (ADR-0019) is the first cell and avatar is fixed()
// so it pins to the second (ADR-0025 table-level amendment); the name is the third.
// Row navigation and the name assertions target it.
const FIRST_NAME_CELL = '[data-slot="table-body"] tr:first-child td:nth-child(3)';

function seedThreeBrowserUsers(): void
{
    User::factory()->create(['name' => 'Alice Adams', 'email' => 'alice@example.com', 'created_at' => now()->subDays(3)]);
    User::factory()->create(['name' => 'Bob Brown', 'email' => 'bob@example.com', 'created_at' => now()->subDays(2)]);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'created_at' => now()->subDay()]);
}

it('renders the users table with headers and the default descending order', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users')->inLightMode()
        ->assertSee('Users')
        ->assertSee('Name')
        ->assertSee('Email')
        ->assertSee('Registered')
        // email declares no label() (ADR-0024 amendment): its header is the
        // server-derived sentence-case headline of the key.
        ->assertSeeIn('[data-slot="table-head"]:nth-child(4)', 'Email')
        ->assertSeeIn(FIRST_NAME_CELL, 'Carol Clark') // created_at descending
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ADR-0024 column display breadth. With the leading selection checkbox and avatar
// pinned to the start (fixed(), ADR-0025 table-level amendment), and subscribed
// revealed, the cell columns are avatar=2, name=3, email=4, role=5, subscribed=6.

it('renders the display columns: a role badge, a boolean icon per row, and an avatar with alt', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin', 'email' => 'ada@example.com', 'subscribed' => true, 'created_at' => now()]);
    User::factory()->create(['name' => 'Mel Member', 'email' => 'mel@example.com', 'subscribed' => false, 'created_at' => now()->subDay()]);

    // withoutMotion since ADR-0082, and the reason is the record's own lesson
    // rather than a preference. Applying CLOSES the manager, so the axe scan
    // below would sample the dismissal's fade-out, whose partial opacity reads
    // as a washed-out #f3f3f3 on white and fails contrast. Before that record
    // the manager stayed open through the scan and there was no transient to
    // race; zeroing the durations is what keeps that true now it closes.
    withoutMotion(visit('/oriel-users')->inLightMode())
        // subscribed is toggledHiddenByDefault (ADR-0025); reveal it through the
        // column manager so the boolean IconColumn renders for this ADR-0024
        // display-column check, restoring the full declared column order.
        ->click(COLUMN_MANAGER_TRIGGER)
        ->click('[data-column-key="subscribed"]')
        // ADR-0082: the manager STAGES since that record, so a toggle is an
        // intention until Apply replays it. This was a one-click reveal before.
        ->click(COLUMN_MANAGER_APPLY)
        ->assertSee('Subscribed')
        ->assertSee('Avatar')
        // role renders as a badge pill carrying the role text
        ->assertSeeIn('[data-slot="table-body"] tr:first-child td:nth-child(5) [data-slot="badge"]', 'admin')
        // subscribed renders the true icon on the subscribed row and the false
        // icon on the unsubscribed one (ADR-0024 boolean IconColumn)
        ->assertVisible('[data-slot="table-body"] tr:first-child td:nth-child(6) .lucide-circle-check')
        ->assertVisible('[data-slot="table-body"] tr:nth-child(2) td:nth-child(6) .lucide-circle-x')
        // avatar is pinned to the start (fixed()), so its image cell is column 2
        ->assertAttribute('[data-slot="table-body"] tr:first-child td:nth-child(2) img', 'alt', 'Ada Admin')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('truncates a long email to the column limit with an ellipsis', function () {
    User::factory()->create([
        'name' => 'Longmail User',
        'email' => 'an.extremely.long.address@really-long-domain.example.com',
        'created_at' => now(),
    ]);

    // limit(30) truncates the displayed value in the renderer; the first 30
    // characters plus an ellipsis show in the email cell.
    visit('/oriel-users')->inLightMode()
        ->assertSeeIn('[data-slot="table-body"] tr:first-child td:nth-child(4)', 'an.extremely.long.address@real…')
        ->assertNoJavaScriptErrors();
});

it('renders the display columns in dark mode without accessibility issues', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin', 'subscribed' => true]);
    User::factory()->create(['name' => 'Mel Member', 'subscribed' => false]);

    visit('/oriel-users')->inDarkMode()
        // avatar is fixed(), so it pins to column 2 (checkbox, avatar, name, email,
        // role), with subscribed hidden by default (ADR-0025 table-level amendment).
        ->assertVisible('[data-slot="table-body"] tr:first-child td:nth-child(2) img')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('cycles a sortable header between ascending and descending and updates the URL', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users')
        ->click('Name')
        ->assertQueryStringHas('sort', 'name')
        ->assertSeeIn(FIRST_NAME_CELL, 'Alice Adams')
        ->click('Name')
        ->assertQueryStringHas('sort', '-name')
        ->assertSeeIn(FIRST_NAME_CELL, 'Carol Clark')
        ->assertNoJavaScriptErrors();
});

// ADR-0021 D5 regression: the users page's URL-state visits (sort/search/
// filter/paginate) now scope themselves to `only: ['envelope']` through the
// envelope prop name OrielPage provides, instead of reloading every Inertia
// prop. The Name column above already pins the sort round trip; this exercises
// the other sortable column (Registered/created_at) through the same
// envelope-scoped partial path so a regression there fails loudly here too.
it('sorts by the Registered column through the envelope-scoped partial reload after the OrielPage migration', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users')
        ->click('Registered')
        ->assertQueryStringHas('sort', 'created_at')
        ->assertSeeIn(FIRST_NAME_CELL, 'Alice Adams') // ascending: oldest first
        ->assertNoJavaScriptErrors();
});

it('paginates to the next page and reflects it in the URL', function () {
    User::factory()->count(15)->create();

    visit('/oriel-users')
        ->click('[data-slot="pagination-next"]')
        ->assertQueryStringHas('page', '2')
        ->assertNoJavaScriptErrors();
});

it('renders the shared state from URL params on a direct visit', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users?sort=name')
        ->assertSeeIn(FIRST_NAME_CELL, 'Alice Adams')
        ->assertNoJavaScriptErrors();
});

it('shows the empty state when there are no users', function () {
    visit('/oriel-users')->inLightMode()
        ->assertSee('No users yet')
        ->assertSee('Seed the database to see the table in action.')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the users table in dark mode', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users')->inDarkMode()
        ->assertSee('Users')
        ->assertVisible('[data-slot="table"]')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('narrows the table as the search is typed and resets the page in the URL', function () {
    seedThreeBrowserUsers();

    // The DOM assertion auto-waits for the debounced reload, so the URL checks
    // that follow run after the navigation has settled.
    visit('/oriel-users')
        ->type('[data-slot="table-search"] input', 'Alice')
        ->assertSeeIn(FIRST_NAME_CELL, 'Alice Adams')
        ->assertDontSee('Bob Brown')
        ->assertQueryStringHas('search', 'Alice')
        ->assertQueryStringHas('page', '1')
        ->assertNoJavaScriptErrors();
});

it('shows a distinct no-results state whose reset restores the table', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users')->inLightMode()
        ->type('[data-slot="table-search"] input', 'zzznomatch')
        ->assertSee('No records match')
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="table-reset-filters"]')
        ->assertSeeIn(FIRST_NAME_CELL, 'Carol Clark')
        ->assertQueryStringMissing('search')
        ->assertNoJavaScriptErrors();
});

it('reproduces a shared search and sort from the URL on a direct visit', function () {
    seedThreeBrowserUsers();

    // every seeded email shares the example.com domain, so this term matches all
    // three; the name-ascending sort then puts Alice Adams first.
    visit('/oriel-users?search=example.com&sort=name')
        ->assertSeeIn(FIRST_NAME_CELL, 'Alice Adams')
        ->assertQueryStringHas('search', 'example.com')
        ->assertQueryStringHas('sort', 'name')
        ->assertNoJavaScriptErrors();
});

it('buffers the role filter until Apply, then narrows in one navigation (ADR-0030 D5)', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    // Deferred by default: ticking the checkbox changes nothing until Apply.
    visit('/oriel-users')
        ->click('[data-slot="table-filters-trigger"]')
        ->click('Admin')
        ->assertSee('Mel Member')
        ->assertQueryStringMissing('filter')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSeeIn(FIRST_NAME_CELL, 'Ada Admin')
        ->assertDontSee('Mel Member')
        ->assertQueryStringHas('page', '1')
        ->assertNoJavaScriptErrors();
});

it('applies two role members as ONE v5 chip, and clears the filter on its removal (ADR-0097 D2)', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);
    User::factory()->create(['name' => 'Edna Editor', 'role' => 'editor']);

    $page = visit('/oriel-users')
        ->click('[data-slot="table-filters-trigger"]')
        ->click('Admin')
        ->click('Member')
        ->click('[data-slot="table-filters-apply"]')
        // BREAKING since ADR-0097 D2: the server writes v5's combined chip,
        // replacing ADR-0030 D4's chip per value.
        ->assertSeeIn('[data-slot="table-active-filters"]', 'Role: Admin & Member')
        ->assertDontSee('Edna Editor');

    expect($page->script('document.querySelectorAll(\'[data-slot="table-filter-chip"]\').length'))->toBe(1);

    $page->click('[aria-label="Remove Role: Admin & Member filter"]')
        ->assertSee('Edna Editor')
        ->assertQueryStringMissing('filter')
        ->assertQueryStringHas('page', '1')
        ->assertNoJavaScriptErrors();
});

it('cycles the nullable ternary through its three states (ADR-0030 D3)', function () {
    User::factory()->create(['name' => 'Vera Verified']);
    User::factory()->unverified()->create(['name' => 'Ursula Unverified']);

    // True: verified users only.
    visit('/oriel-users')
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[aria-label="Verified"]')
        ->click('Verified users')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSeeIn(FIRST_NAME_CELL, 'Vera Verified')
        ->assertDontSee('Ursula Unverified')
        // False: the whereNull branch.
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[aria-label="Verified"]')
        ->click('Not verified users')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSeeIn(FIRST_NAME_CELL, 'Ursula Unverified')
        ->assertDontSee('Vera Verified')
        // Blank: back to every row.
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[aria-label="Verified"]')
        ->click('All users')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSee('Vera Verified')
        ->assertSee('Ursula Unverified')
        ->assertNoJavaScriptErrors();
});

it('applies the base filter from its switch and shows a label-only chip (ADR-0030 D1)', function () {
    User::factory()->create(['name' => 'Rita Recent', 'created_at' => now()->subDays(2)]);
    User::factory()->create(['name' => 'Olga Old', 'created_at' => now()->subMonths(4)]);

    visit('/oriel-users')
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[data-slot="table-filter-toggle"]')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSeeIn(FIRST_NAME_CELL, 'Rita Recent')
        ->assertDontSee('Olga Old')
        ->assertSeeIn('[data-slot="table-active-filters"]', 'Recent signups')
        // The bracket parameter defeats assertQueryStringHas's parsing; the
        // raw URL check pins the '1' activation token instead.
        ->assertScript("window.location.search.includes('filter%5Brecent%5D%5BisActive%5D=1')", true)
        ->assertNoJavaScriptErrors();
});

/**
 * One searchable filter's own region. Since ADR-0061 V5 the demo carries two of
 * them in one popover (a lazy `team` and a preloaded `team_eager`), so an
 * unscoped `[data-oriel-filter-option]` matches both lists and cannot say which
 * one it read.
 */
function filterRegion(string $name): string
{
    return '[data-oriel-filter-searchable-for="'.$name.'"]';
}

it('narrows through the team relationship filter (ADR-0030 D4)', function () {
    $platform = Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Pat Platform', 'team_id' => $platform->id]);
    User::factory()->create(['name' => 'Nia Nowhere']);

    // The team filter is searchable (ADR-0031 D7), so its control is the
    // popover combobox: a filter input over press-button option rows. Since
    // ADR-0061 V5 it is also LAZY, so the option row below arrives from the
    // endpoint after the popover opens rather than off the page.
    visit('/oriel-users')
        ->click('[data-slot="table-filters-trigger"]')
        ->click(filterRegion('team').' [data-oriel-filter-option="'.$platform->id.'"]')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSeeIn(FIRST_NAME_CELL, 'Pat Platform')
        ->assertDontSee('Nia Nowhere')
        ->assertSeeIn('[data-slot="table-active-filters"]', 'Team: Platform')
        ->assertNoJavaScriptErrors();
});

it('narrows the searchable team filter options by the typed query before applying (ADR-0031 D7)', function () {
    $platform = Team::create(['name' => 'Platform']);
    $design = Team::create(['name' => 'Design']);
    User::factory()->create(['name' => 'Pat Platform', 'team_id' => $platform->id]);
    User::factory()->create(['name' => 'Des Designer', 'team_id' => $design->id]);

    // The PRELOADED twin, whose narrowing is still client-side over the options
    // that rode the node — which is what this test was always about. The lazy
    // one's narrowing is a server round trip and is covered separately below.
    visit('/oriel-users')
        ->click('[data-slot="table-filters-trigger"]')
        ->assertVisible(filterRegion('team_eager').' [data-oriel-filter-option="'.$design->id.'"]')
        ->fill(filterRegion('team_eager').' [data-oriel-filter-search-input]', 'plat')
        ->assertMissing(filterRegion('team_eager').' [data-oriel-filter-option="'.$design->id.'"]')
        ->click(filterRegion('team_eager').' [data-oriel-filter-option="'.$platform->id.'"]')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSeeIn(FIRST_NAME_CELL, 'Pat Platform')
        ->assertDontSee('Des Designer')
        ->assertNoJavaScriptErrors();
});

/**
 * Counts the filter options requests the CLIENT actually made, off the
 * performance timeline and across BOTH transports — the same rule-9 instrument
 * ADR-0061 D1 used for the field, pointed at a filter's route.
 */
function filterOptionsRequestCount(string $name): string
{
    $needle = json_encode("/options/{$name}", JSON_THROW_ON_ERROR);

    return <<<JS
    (function () {
        return String(window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
        }).length);
    })()
    JS;
}

// ADR-0061 V5 rule-9 evidence. The feature tests pin the SERIALIZED shape
// (options present for eager, absent for lazy); only the browser can show the
// LIFECYCLE, because the painted list is identical either way.
it('fetches the lazy filters first page when the filters open, while the preloaded twin fetches nothing (ADR-0061 V5)', function () {
    $platform = Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Pat Platform', 'team_id' => $platform->id]);

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // Nothing on mount: the filters popover has not been opened.
    $page->assertScript(filterOptionsRequestCount('team'), '0')
        ->assertScript(filterOptionsRequestCount('team_eager'), '0');

    $page->click('[data-slot="table-filters-trigger"]')
        // The lazy list is painted from the endpoint's answer...
        ->assertVisible(filterRegion('team').' [data-oriel-filter-option="'.$platform->id.'"]')
        ->assertScript(filterOptionsRequestCount('team'), '1')
        // ...and the preloaded twin paints the SAME option having asked nothing.
        // The positive control beside the zero: "fired no request" and "failed to
        // render" are one reading without it.
        ->assertVisible(filterRegion('team_eager').' [data-oriel-filter-option="'.$platform->id.'"]')
        ->assertScript(filterOptionsRequestCount('team_eager'), '0')
        ->assertNoJavaScriptErrors();
});

// Rule 3(c): a panel whose height grows with its content is geometry, so this
// asserts resolved extents rather than presence. Found by measuring during
// ADR-0061 V5 — adding a fifth filter pushed the panel 69px past a 900px
// viewport with max-height:none and overflow-y:visible, so the last filter's
// option rows were painted, focusable and unreachable. Presence and axe both
// passed on it.
it('bounds the filters panel to the space it has and scrolls inside it (ADR-0061 V5)', function () {
    seedThreeBrowserUsers();
    Team::create(['name' => 'Platform']);

    $page = withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-filters-trigger"]')
        ->assertVisible('[data-slot="table-filters"]');

    // It ends at or above the viewport's bottom edge, whatever it holds.
    $page->assertScript(<<<'JS'
    (function () {
        var p = document.querySelector('[data-slot="table-filters"]');
        var b = p.getBoundingClientRect();
        return String(b.top >= 0 && Math.round(b.bottom) <= window.innerHeight);
    })()
    JS, 'true')
        // And the overflow is reachable rather than clipped: a bounded panel that
        // does not scroll hides the same rows a tall one did.
        ->assertScript("getComputedStyle(document.querySelector('[data-slot=\"table-filters\"]')).overflowY", 'auto')
        ->assertScript(<<<'JS'
    (function () {
        var p = document.querySelector('[data-slot="table-filters"]');
        return String(getComputedStyle(p).maxHeight !== 'none');
    })()
    JS, 'true')
        ->assertNoJavaScriptErrors();
});

it('keeps the open filters popover accessible in both modes (ADR-0030 D6)', function () {
    seedThreeBrowserUsers();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-filters-trigger"]')
        ->assertVisible('[data-slot="table-filters-apply"]')
        ->assertNoAccessibilityIssues();

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click('[data-slot="table-filters-trigger"]')
        ->assertVisible('[data-slot="table-filters-apply"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('reproduces a shared filter from the URL and clears it with a reset', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    visit('/oriel-users?filter[role][values][]=admin')
        ->assertSeeIn(FIRST_NAME_CELL, 'Ada Admin')
        ->assertDontSee('Mel Member')
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[data-slot="table-filters-reset"]')
        ->assertSee('Mel Member')
        ->assertQueryStringMissing('filter')
        ->assertNoJavaScriptErrors();
});

// ADR-0097: both resets default to v5's HEADER. The users table sets neither,
// so it is where the default is measured, in both surfaces, in both modes.
it('paints both resets in their headers by default, above what they reset', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = withoutMotion(visit('/oriel-users?filter[role][values][]=admin')->{$mode}());

        $page->click('[data-slot="table-filters-trigger"]');

        $filters = $page->script(<<<'JS'
        (() => new Promise((resolve) => setTimeout(() => {
            const form = document.querySelector('[data-oriel-table-filters]');
            const resets = form.querySelectorAll('[data-slot="table-filters-reset"]');
            const reset = resets[0].getBoundingClientRect();
            const grid = form.querySelector('[data-oriel-table-filters-grid]').getBoundingClientRect();
            const footer = form.querySelector('[data-slot="table-filters-footer"]');

            resolve([
                resets.length,
                resets[0].closest('[data-slot="table-filters-header"]') !== null,
                reset.bottom <= grid.top,
                Math.abs(Math.round(reset.right - grid.right)) <= 1,
                footer !== null && footer.querySelector('[data-slot="table-filters-reset"]') === null,
            ].join(','));
        }, 120)))()
        JS);

        // One reset, in the header row, above the controls, flush with their
        // end edge, and gone from the footer that still holds Apply.
        expect($filters)->toBe('1,true,true,true,true');

        $page->assertNoAccessibilityIssues();

        $page->click('[data-slot="table-filters-trigger"]')
            ->click(COLUMN_MANAGER_TRIGGER);

        $manager = $page->script(<<<'JS'
        (() => new Promise((resolve) => setTimeout(() => {
            const surface = document.querySelector('[data-slot="table-column-manager"]');
            const resets = surface.querySelectorAll('[data-slot="table-column-manager-reset"]');
            const toggles = [...surface.querySelectorAll('[data-slot="table-column-toggle"]')];
            const apply = surface.querySelector('[data-slot="table-column-manager-apply"]');

            resolve([
                resets.length,
                resets[0].getBoundingClientRect().bottom <= toggles[0].getBoundingClientRect().top,
                apply.getBoundingClientRect().top >= toggles[toggles.length - 1].getBoundingClientRect().bottom,
            ].join(','));
        }, 120)))()
        JS);

        // One reset, above the first toggle; Apply stays beneath the last.
        expect($manager)->toBe('1,true,true');

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    }
});

it('shows the no-results state when a filter matches nothing', function () {
    User::factory()->count(2)->create();

    visit('/oriel-users?filter[role][values][]=admin')->inLightMode()
        ->assertSee('No records match')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ADR-0017 D5: the inline "View" row action is gone; the row itself
// navigates instead, via recordUrl(). These pin the row/kebab interplay so a
// future click-guard regression (accidentally treating the row-actions kebab
// or a menu item as plain row content) fails loudly here first.

it('navigates to the right user detail page when clicking the row', function () {
    $user = User::factory()->create(['name' => 'Zed Zephyr', 'email' => 'zed@example.com']);

    visit('/oriel-users')->inLightMode()
        ->click(FIRST_NAME_CELL)
        ->assertRoute('oriel-users.show', [$user])
        ->assertSee('Zed Zephyr')
        ->assertSee('Email: zed@example.com')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('does not navigate the row when clicking the row-actions kebab trigger', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->assertSee('Send reminder')
        ->assertPathIs('/oriel-users')
        ->assertNoJavaScriptErrors();
});

it('fires a menu item\'s own action without navigating the row it lives in', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);
    User::factory()->create(['name' => 'Other User']);

    visit('/oriel-users')
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Send reminder')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        // Still on the listing, not routed to a user detail page: both rows
        // are still visible, proof the row's own navigation never fired.
        ->assertPathIs('/oriel-users')
        ->assertSee('Zed Zephyr')
        ->assertSee('Other User')
        ->assertNoJavaScriptErrors();
});

it('renders relative registration dates, worded by the client rather than by Carbon', function () {
    // This asserted the literal substring "ago", which was Carbon's wording from
    // the hand-rolled formatStateUsing() this column carried until ADR-0049.
    // since() now hands the phrase to the client after mount, and
    // Intl.RelativeTimeFormat with numeric:"auto" says "yesterday" where Carbon
    // says "1 day ago". The old assertion was therefore pinning the SERVER's
    // wording through a rendered-DOM read, which is precisely the thing D1
    // changed; the wire-level pin lives in Feature/OrielUsersTest.
    seedThreeBrowserUsers();

    visit('/oriel-users')
        ->assertSeeIn('[data-slot="table-body"] tr:first-child', 'yesterday')
        ->assertNoJavaScriptErrors();
});

it('anchors the row link on a text cell, not the pinned avatar, and passes axe in dark mode', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users')->inDarkMode()
        // The row's real <a> link rides the first ELIGIBLE TEXT column, not the
        // pinned avatar image at cell two: a text link is announced and reached
        // far better by assistive tech (ADR-0017 D5 amendment 2026-07-19). A
        // click anywhere in the row still navigates.
        //
        // The cell it lands on moved from Name (cell three) to Role (cell five)
        // when ADR-0082 gave Name a disabledClick(), and this pin's SUBJECT is
        // unchanged by that: what it protects is that an image column never takes
        // the anchor, and Role is text exactly as Name was. The neighbouring
        // per-column-chrome test asserts the move itself.
        ->assertVisible('[data-slot="table-body"] tr:first-child td:nth-child(5) a')
        ->assertNotPresent('[data-slot="table-body"] tr:first-child td:nth-child(2) a')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ADR-0050 D3: "Danger zone" is a SUBMENU entry now, not a section heading, so
// "Deactivate" is behind it rather than beside it and there is no separator. The
// two inverted assertions are what prove the section reading is gone: both
// passed on it.
it('opens the row action group, revealing the danger submenu only when entered (ADR-0050 D3)', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->assertSee('Send reminder')
        ->assertSee('Danger zone')
        ->assertDontSee('Deactivate')
        ->assertNotPresent('[data-slot="dropdown-menu-separator"]')
        ->assertNoAccessibilityIssues()
        ->hover('[data-slot="dropdown-menu-sub-trigger"]')
        ->assertSee('Deactivate')
        // axe on the open submenu here too, since a row-action menu is aligned
        // and sized differently from the toolbar's.
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('sends a reminder from the group and shows a success toast', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    visit('/oriel-users')
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Send reminder')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Reminder sent to Zed Zephyr')
        ->assertNoJavaScriptErrors();
});

it('cancels the grouped deactivate confirmation without making a request', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    visit('/oriel-users')
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        // ADR-0050 D3: Deactivate lives in the "Danger zone" submenu now.
        ->hover('[data-slot="dropdown-menu-sub-trigger"]')
        ->click('Deactivate')
        ->assertSee('Deactivate this user?')
        ->click('[data-slot="alert-dialog-cancel"]')
        ->assertDontSee('was deactivated')
        ->assertNoJavaScriptErrors();
});

it('deactivates from the group after confirming and shows a warning toast', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    visit('/oriel-users')
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        // ADR-0050 D3: Deactivate lives in the "Danger zone" submenu now.
        ->hover('[data-slot="dropdown-menu-sub-trigger"]')
        ->click('Deactivate')
        ->assertSee('Deactivate this user?')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertSee('Zed Zephyr was deactivated')
        ->assertNoJavaScriptErrors();
});

it('closes the row action menu with Escape', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    visit('/oriel-users')
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->assertSee('Send reminder')
        ->keys('[data-slot="dropdown-menu-content"]', 'Escape')
        ->assertMissing('[data-slot="dropdown-menu-content"]')
        ->assertNoJavaScriptErrors();
});

it('renders the open row action menu in dark mode', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->assertSee('Send reminder')
        ->assertSee('Danger zone')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('selects a grouped action with the keyboard from the portalled menu', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    // UNSKIPPED 2026-08-17 by the depth-coverage sweep's skips half. The skip
    // blamed the plugin's element-scoped key presses, and OrielBuilderTest's
    // "adds a block of a chosen type by keyboard alone" was already green doing
    // the identical portalled ArrowDown+Enter through the same keys() API — the
    // one difference being that it wraps withoutMotion. So the wall was a
    // transition race, not a routing limitation.
    withoutMotion(visit('/oriel-users'))
        ->keys('[aria-label="Open menu"]', 'Enter')
        ->keys('[data-slot="dropdown-menu-content"]', 'ArrowDown')
        ->keys('[data-slot="dropdown-menu-content"]', 'Enter')
        ->assertVisible('[data-sonner-toast][data-type="success"]');
});

it('shows an active-filter chip and removes only that filter from its chip control', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    // withoutMotion so applying the filter dismisses the popover instantly: axe
    // must scan the settled page, not the popover's fade-out frame, whose
    // transient opacity reads as a contrast failure on content that is leaving.
    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-filters-trigger"]')
        ->click('Admin')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSeeIn('[data-slot="table-active-filters"]', 'Role: Admin')
        ->assertDontSee('Mel Member')
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="table-filter-chip-remove"]')
        ->assertSee('Mel Member')
        ->assertQueryStringMissing('filter')
        ->assertQueryStringHas('page', '1')
        ->assertNoJavaScriptErrors();
});

it('clears every filter from the chip row clear-all affordance', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    visit('/oriel-users?filter[role][values][]=admin')
        ->assertSeeIn('[data-slot="table-active-filters"]', 'Role: Admin')
        ->assertDontSee('Mel Member')
        ->click('[data-slot="table-clear-filters"]')
        ->assertSee('Mel Member')
        ->assertQueryStringMissing('filter')
        ->assertNoJavaScriptErrors();
});

it('lays out the toolbar with search on the left and the filters group on the right', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users')
        ->assertVisible('[data-slot="table-search"]')
        ->assertVisible('[data-slot="table-toolbar-actions"] [data-slot="table-filters-trigger"]')
        ->assertNoJavaScriptErrors();
});

it('offers the globally configured page-size options in the selector', function () {
    User::factory()->count(3)->create();

    visit('/oriel-users')
        ->click('[aria-label="Rows per page"]')
        ->assertSee('100') // the non-default option from the configureUsing demo
        ->assertNoJavaScriptErrors();
});

it('renders active-filter chips in dark mode without accessibility issues', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    visit('/oriel-users?filter[role][values][]=admin')->inDarkMode()
        ->assertSeeIn('[data-slot="table-active-filters"]', 'Role: Admin')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// Part 1 regression net (ADR-0016 brief): before this, the action tests above
// asserted the dialog and the toast but never the URL or rows the action lands
// on, so a row action silently dropping the table's query string shipped
// undetected. These pin the post-action state. Twelve members all match the
// search on their example.com email, spanning two pages at the default page
// size of 10; one admin on another domain proves the role filter and the search
// stay applied, because a dropped query string brings the admin back on page 1.

it('preserves the filtered, searched, paginated state after a plain grouped row action', function () {
    User::factory()->count(12)->sequence(fn ($sequence) => [
        'name' => 'Team Member '.($sequence->index + 1),
        'email' => 'member'.($sequence->index + 1).'@example.com',
    ])->create();
    User::factory()->admin()->create(['name' => 'Zoe Admin', 'email' => 'zoe@corp.test']);

    visit('/oriel-users?filter[role][values][]=member&search=example.com&page=2')
        // Arrival sanity: the scenario is genuinely filtered, searched, on page 2.
        ->assertQueryStringHas('search', 'example.com')
        ->assertQueryStringHas('page', '2')
        ->assertSee('Team Member')
        ->assertDontSee('Zoe Admin')
        // Fire the plain "Send reminder" action from the row action group.
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Send reminder')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Reminder sent to Team Member')
        // The regression: the action must land back on the same table state.
        ->assertQueryStringHas('search', 'example.com')
        ->assertQueryStringHas('page', '2')
        ->assertDontSee('Zoe Admin')
        ->assertNoJavaScriptErrors();
});

it('preserves the filtered, searched, paginated state after a confirmed row action', function () {
    User::factory()->count(12)->sequence(fn ($sequence) => [
        'name' => 'Team Member '.($sequence->index + 1),
        'email' => 'member'.($sequence->index + 1).'@example.com',
    ])->create();
    User::factory()->admin()->create(['name' => 'Zoe Admin', 'email' => 'zoe@corp.test']);

    visit('/oriel-users?filter[role][values][]=member&search=example.com&page=2')
        ->assertQueryStringHas('search', 'example.com')
        ->assertQueryStringHas('page', '2')
        ->assertSee('Team Member')
        ->assertDontSee('Zoe Admin')
        // Fire the confirmed "Deactivate" action and confirm the dialog.
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        // ADR-0050 D3: Deactivate lives in the "Danger zone" submenu now.
        ->hover('[data-slot="dropdown-menu-sub-trigger"]')
        ->click('Deactivate')
        ->assertSee('Deactivate this user?')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast]')
        ->assertSee('was deactivated')
        // The regression: the confirmed action must also preserve the state.
        ->assertQueryStringHas('search', 'example.com')
        ->assertQueryStringHas('page', '2')
        ->assertDontSee('Zoe Admin')
        ->assertNoJavaScriptErrors();
});

// ADR-0018 modal action mode. The kebab's "Edit" item opens a form modal
// prefilled by a read-only fetch; a valid save closes it through a server
// closeModal effect, toasts, and refreshes the row behind it by construction,
// while an invalid save keeps it open with its errors.

it('opens the prefilled edit modal from the kebab without navigating the row', function () {
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member']);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('Edit user')
        ->assertPathIs('/oriel-users')
        ->assertValue('[data-slot="dialog-content"] input >> nth=0', 'Carol Clark')
        // The declared prefill fired a GET to the row's own url (ADR-0018
        // amendment A2): the resource timing log carries a fetch to /oriel-users/<id>.
        ->assertScript("window.performance.getEntriesByType('resource').filter(function (e) { return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest') && /\/oriel-users\/[0-9]+/.test(e.name); }).length >= 1", true)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('keeps the edit modal open with an error when the name is cleared', function () {
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member']);

    visit('/oriel-users')
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        ->clear('[data-slot="dialog-content"] input >> nth=0')
        ->click('Save changes')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('The name field is required.')
        ->assertNoJavaScriptErrors();
});

it('saves the edit, closes the modal, toasts, and shows the fresh name in the row', function () {
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member']);

    visit('/oriel-users')
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Carol Renamed')
        ->click('Save changes')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Carol Renamed was updated')
        ->assertSeeIn(FIRST_NAME_CELL, 'Carol Renamed')
        ->assertNoJavaScriptErrors();
});

it('closes the edit modal with Escape without saving or toasting', function () {
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member']);

    visit('/oriel-users')
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        ->keys('[data-slot="dialog-content"]', 'Escape')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertDontSee('was updated')
        ->assertSeeIn(FIRST_NAME_CELL, 'Carol Clark')
        ->assertNoJavaScriptErrors();
});

it('renders the open edit modal in dark mode without accessibility issues', function () {
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member']);

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('Edit user')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ADR-0019 bulk actions.

const SELECT_PAGE = '[data-slot="table-select-page"]';
const SELECTION_COUNT = '[data-slot="table-selection-count"]';
const FIRST_ROW_CHECKBOX = '[data-slot="table-body"] tr:first-child [data-slot="table-select-row"]';

it('persists the selection across pages: a pick on page 1 and one on page 2 counts as two', function () {
    User::factory()->count(15)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(FIRST_ROW_CHECKBOX)
        ->assertSeeIn(SELECTION_COUNT, '1 selected')
        ->click('[data-slot="pagination-next"]')
        ->click(FIRST_ROW_CHECKBOX)
        ->assertSeeIn(SELECTION_COUNT, '2 selected')
        ->assertNoJavaScriptErrors();
});

it('selects the whole page from the header and shows indeterminate for a partial selection', function () {
    User::factory()->count(3)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(FIRST_ROW_CHECKBOX)
        ->assertAttribute(SELECT_PAGE, 'data-state', 'indeterminate')
        ->click(SELECT_PAGE)
        ->assertSeeIn(SELECTION_COUNT, '3 selected')
        ->assertNoJavaScriptErrors();
});

it('opens the bulk confirm and cancels without firing a request', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Deactivate selected')
        ->assertVisible('[role="alertdialog"]')
        ->click('[data-slot="alert-dialog-cancel"]')
        ->assertMissing('[role="alertdialog"]')
        ->assertNotPresent('[data-sonner-toast]')
        ->assertNoJavaScriptErrors();
});

it('deactivates after confirming, toasts the count, and keeps the selection (ADR-0019 D2)', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->assertSeeIn(SELECTION_COUNT, '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Deactivate selected')
        ->assertVisible('[role="alertdialog"]')
        // The :count token is interpolated client side into the confirm copy.
        ->assertSee('deactivate the 2 selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="warning"]')
        ->assertSee('2 users deactivated')
        // The selection persists across the redirect back (Filament-default parity).
        ->assertSeeIn(SELECTION_COUNT, '2 selected')
        ->assertNoJavaScriptErrors();
});

// v5's `fi-selected` (tables/resources/css/row.css, the `.fi-selected` block):
// a ticked record row carries a fill and a 2px start edge on its first cell.
// Read off the RESOLVED paint, because a `data-state` attribute passes on a
// utility Tailwind never generated (rule 11). The pointer is moved off the row
// first, since a clickable row's hover fill would otherwise stand in for it.
//
// `mutedContrast` is the muted-foreground pair against the row's fill composited
// over the surface beneath it, because a gray column is exactly that token
// (`lib/colorVariant.ts`) and the vendored `bg-muted` takes it to 4.31:1.
function selectedRowPaint(object $page): array
{
    return json_decode((string) $page->script(<<<'JS'
        (() => {
            const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            const paint = (...layers) => {
                canvas.clearRect(0, 0, 1, 1);
                layers.forEach((layer) => { canvas.fillStyle = layer; canvas.fillRect(0, 0, 1, 1); });
                return [...canvas.getImageData(0, 0, 1, 1).data.slice(0, 3)];
            };
            const luminance = (rgb) => rgb.reduce((sum, channel, i) => {
                const c = channel / 255;
                return sum + [0.2126, 0.7152, 0.0722][i] * (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
            }, 0);
            const surface = (element) => {
                for (let node = element.parentElement; node; node = node.parentElement) {
                    const background = getComputedStyle(node).backgroundColor;
                    if (background !== 'rgba(0, 0, 0, 0)') return background;
                }
                return 'rgb(255, 255, 255)';
            };
            const rows = [...document.querySelectorAll('[data-slot="table-body"] tr[data-oriel-row-key]')];
            const muted = getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground');
            return JSON.stringify(rows.slice(0, 2).map((row) => {
                const fill = luminance(paint(surface(row), getComputedStyle(row).backgroundColor));
                const text = luminance(paint(muted));
                return {
                    state: row.getAttribute('data-state'),
                    background: getComputedStyle(row).backgroundColor,
                    edge: getComputedStyle(row.querySelector('td')).boxShadow,
                    mutedContrast: (Math.max(fill, text) + 0.05) / (Math.min(fill, text) + 0.05),
                };
            }));
        })()
    JS), true);
}

it('paints a ticked row with a fill and a start edge, and leaves its neighbour bare', function () {
    User::factory()->count(2)->create();

    $page = withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(FIRST_ROW_CHECKBOX)
        ->assertSeeIn(SELECTION_COUNT, '1 selected')
        ->hover(SELECTION_COUNT);

    [$selected, $neighbour] = selectedRowPaint($page);

    expect($selected['state'])->toBe('selected')
        ->and($neighbour['state'])->toBeNull()
        ->and($selected['background'])->not->toBe($neighbour['background'])
        ->and($selected['background'])->not->toBe('rgba(0, 0, 0, 0)')
        ->and($selected['edge'])->toContain('2px 0px 0px 0px inset')
        ->and($neighbour['edge'])->not->toContain('2px 0px 0px 0px inset')
        ->and($selected['mutedContrast'])->toBeGreaterThanOrEqual(4.5);

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('keeps a ticked row readable in dark mode', function () {
    User::factory()->count(2)->create();

    $page = withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click(FIRST_ROW_CHECKBOX)
        ->assertSeeIn(SELECTION_COUNT, '1 selected')
        ->hover(SELECTION_COUNT);

    [$selected, $neighbour] = selectedRowPaint($page);

    expect($selected['background'])->not->toBe($neighbour['background'])
        ->and($selected['edge'])->toContain('2px 0px 0px 0px inset')
        ->and($selected['mutedContrast'])->toBeGreaterThanOrEqual(4.5);

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ADR-0050 D3: the grouped bulk actions are a SUBMENU now, not a labelled
// section, so "Deactivate permanently" is no longer in the DOM until the submenu
// opens. Its absence before the hover is the assertion that the section reading
// is really gone: it would have been visible immediately.
const SUB_TRIGGER = '[data-slot="dropdown-menu-sub-trigger"]';

it('reveals the grouped bulk actions only once the submenu opens, then fires one (ADR-0050 D3)', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->assertSeeIn(SELECTION_COUNT, '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->assertSee('More bulk actions')
        // Everything inside the submenu is behind it, so not yet drawn.
        ->assertDontSee('Deactivate now')
        ->assertDontSee('Danger zone')
        ->assertDontSee('Deactivate permanently')
        ->hover(SUB_TRIGGER)
        ->assertSee('Deactivate now')
        // Flattened by dropdown(false), so it sits at the submenu's own level with
        // no entry of its own: the positive control for the "behind an entry"
        // assertions around it, since it is a group that is NOT one.
        ->assertSee('Export selected')
        ->assertSee('Danger zone')
        // A second submenu level, so this one is still behind another entry.
        ->assertDontSee('Deactivate permanently')
        ->hover('Danger zone')
        ->click('Deactivate permanently')
        ->assertVisible('[role="alertdialog"]')
        ->assertSee('deactivate the 2 selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="warning"]')
        ->assertSee('2 users deactivated')
        ->assertNoJavaScriptErrors();
});

// D4: reka's keyboard model, which v5 has no equivalent for at all. Right Arrow
// enters the submenu and Left Arrow leaves it, and leaving must return focus to
// the entry that opened it rather than dropping it to the document.
it('opens and closes a submenu from the keyboard, returning focus to its entry (ADR-0050 D4)', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->keys(SUB_TRIGGER, ['ArrowRight'])
        ->assertSee('Danger zone')
        ->keys('[data-slot="dropdown-menu-sub-content"]', ['ArrowLeft'])
        ->assertDontSee('Danger zone')
        ->assertScript(
            'document.activeElement?.getAttribute("data-slot")',
            'dropdown-menu-sub-trigger',
        )
        ->assertNoJavaScriptErrors();
});

// ADR-0050 D1/D2: the bulk prefill, pinned at the REQUEST level per rule 9,
// because what this feature does is issue one particular GET and the resulting
// modal would look identical if the server had guessed.
//
// The query reads the performance timeline for BOTH transports, since a prefill
// rides Inertia's http client and the initiatorType is not guaranteed to be one
// of them. It returns the decoded query string of the prefill request so the
// envelope itself is the assertion, not merely that something was fetched.
// The Select inside the open modal. Unscoped, `[data-slot="select-trigger"]`
// also matches the pagination's rows-per-page control, which is a strict-mode
// violation rather than a wrong answer, and would have been a wrong answer if
// the pagination control had happened to be first.
const MODAL_SELECT = '[data-slot="dialog-content"] [data-slot="select-trigger"]';

const PREFILL_QUERY = <<<'JS'
(function () {
    var hit = window.performance.getEntriesByType('resource').filter(function (e) {
        return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
            && e.name.indexOf('/oriel-users/bulk-change-role/prefill') !== -1;
    });

    if (hit.length !== 1) {
        return 'requests=' + hit.length;
    }

    return decodeURIComponent(new URL(hit[0].name).search);
})()
JS;

it('prefills the bulk form from an explicit selection, and the GET carries the record list (ADR-0050 D1)', function () {
    User::factory()->count(2)->create(['role' => 'admin']);

    $page = withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]');

    // The URL and the payload, both modes' shared half: mode plus the claimed keys.
    $query = $page->script(PREFILL_QUERY);

    expect($query)->toContain('mode=explicit')
        ->and($query)->toContain('records[]=');

    // D2: the two share a role, so the endpoint returned it and the Select opens
    // on that value rather than blank. Scoped to the dialog, because "Admin" also
    // appears in the table's own role column behind it.
    $page->assertSeeIn(MODAL_SELECT, 'Admin')
        ->assertNoJavaScriptErrors();
});

// The pin that distinguishes this feature. Except-mode is the reason a GET can
// carry a selection at all, and it is the case a list-only implementation would
// silently get wrong, so it is asserted on the request rather than on the modal.
it('prefills in except-mode, and the GET carries mode=all with the except-list (ADR-0050 D1)', function () {
    seedFiftyUsersForBulk();

    $page = withoutMotion(visit('/oriel-users?filter[role][values][]=member')->inLightMode())
        ->click(SELECT_PAGE)
        ->click(SELECT_ALL_MATCHING)
        ->assertSeeIn(SELECTION_COUNT, 'All 38 selected')
        // Untick one row, which keeps all mode and grows the except-list. The
        // banner drops "All" at that point, because allSelected means "all mode
        // with nothing excluded"; the count is what stays honest.
        ->click(FIRST_ROW_CHECKBOX)
        ->assertSeeIn(SELECTION_COUNT, '37 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]');

    $query = $page->script(PREFILL_QUERY);

    expect($query)->toContain('mode=all')
        ->and($query)->toContain('deselected[]=')
        // The table's own state rides along, so the server resolves against the
        // filter the reader is looking at rather than the whole table.
        ->and($query)->toContain('filter[role][values][0]=member')
        // And it does NOT smuggle the 37 keys, which is the property that makes
        // this mode viable: a selection of any size stays a handful of parameters.
        ->and($query)->not->toContain('records[]=');

    $page->assertNoJavaScriptErrors();
});

// The except-list observed by its OUTCOME rather than by its presence in the
// query string. Twelve admins and one member match; select all 13, untick the
// member, and the remaining 12 agree, so the modal opens on "Admin". Ignore the
// except-list anywhere along the chain -- in the url the client builds or in the
// server's re-resolution of it -- and the resolved set becomes all 13, which
// disagree, so the modal opens BLANK instead. The two readings therefore differ
// in what the reader sees, not merely in what the request contains.
it('opens on the shared role of the selection MINUS the except-list (ADR-0050 D1)', function () {
    User::factory()->admin()->count(12)->create(['name' => 'Zz Admin']);
    // Named to sort FIRST under ?sort=name, so the row to untick is row one on
    // page one deterministically. Locating it by text instead was flaky: 13 rows
    // over a 10-row page means the odd member sometimes sorted onto page two and
    // the selector waited 5s for a row that was not there.
    User::factory()->create(['role' => 'member', 'name' => 'Aa Odd One']);

    withoutMotion(visit('/oriel-users?sort=name')->inLightMode())
        ->click(SELECT_PAGE)
        ->click(SELECT_ALL_MATCHING)
        ->assertSeeIn(SELECTION_COUNT, 'All 13 selected')
        ->assertSeeIn('[data-slot="table-body"] tr:first-child', 'Aa Odd One')
        ->click(FIRST_ROW_CHECKBOX)
        ->assertSeeIn(SELECTION_COUNT, '12 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSeeIn(MODAL_SELECT, 'Admin')
        ->assertNoJavaScriptErrors();
});

// D2 observed in the modal rather than at the endpoint: a selection that
// disagrees opens blank. The positive control is the explicit-selection test
// above, which sees "Admin" under the same machinery.
it('opens the prefilled bulk form blank when the selected roles disagree (ADR-0050 D2)', function () {
    User::factory()->create(['role' => 'admin']);
    User::factory()->create(['role' => 'member']);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        // The Select shows its placeholder, not a role: no shared value exists and
        // Oriel invents none. Scoped to the Select, since both role names appear in
        // the table behind the modal and a page-wide assertion would be reading
        // the wrong element entirely (rule 11).
        ->assertDontSeeIn(MODAL_SELECT, 'Admin')
        ->assertDontSeeIn(MODAL_SELECT, 'Member')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// D5's error-bag pin, observed rather than simulated. The blank Select above is
// the prefill contract's own output for a disagreeing selection, and blank fails
// the route's `required` rule, so this is the one path where a prefilled form
// meets a verdict. What it pins is that the modal survives it and the error is
// attached to the field: a prefill is applied ONCE into the form's initial data,
// so it is not a live source that could overwrite the verdict on re-render.
it('keeps a prefilled bulk modal open with its field error after a rejected submit (ADR-0050 D5)', function () {
    User::factory()->create(['role' => 'admin']);
    User::factory()->create(['role' => 'member']);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertDontSeeIn(MODAL_SELECT, 'Admin')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        // The modal stays, and the Select carries the invalid verdict rather than
        // the page navigating or the dialog closing on the failure.
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertAttribute(MODAL_SELECT, 'aria-invalid', 'true')
        ->assertNotPresent('[data-sonner-toast][data-type="success"]')
        // And it recovers: choosing a value clears the verdict and submits.
        ->click(MODAL_SELECT)
        ->click('[role="option"]:has-text("Member")')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();
});

// D5: the full chain. A prefilled bulk form submits, the handler reconciles
// (ADR-0026 amendment 2), and the survivors come back on the table-scoped prop.
// Changing the role while filtered to admins moves every selected row OUT of the
// filter, so the honest survivor set is empty and the banner must clear.
it('reconciles the selection after a prefilled bulk form completes (ADR-0050 D5, ADR-0026 amendment 2)', function () {
    User::factory()->count(2)->create(['role' => 'admin']);

    withoutMotion(visit('/oriel-users?filter[role][values][]=admin')->inLightMode())
        ->click(SELECT_PAGE)
        ->assertSeeIn(SELECTION_COUNT, '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        // Opens on the shared "Admin", then the reader changes it.
        ->assertSeeIn(MODAL_SELECT, 'Admin')
        ->click(MODAL_SELECT)
        ->click('[role="option"]:has-text("Member")')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('2 users updated to member')
        // Both rows left the admin filter, so nothing survives and the banner goes.
        ->assertNotPresent(SELECTION_COUNT)
        ->assertNoJavaScriptErrors();
});

// Rule 3(c) plus the axe gate on a SETTLED state: the open submenu is one, and it
// is the state the whole feature adds, so it is checked in both modes rather than
// only on the closed menu the other tests leave behind.
it('has no accessibility issues with a submenu open, in both modes (ADR-0050 D4)', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->hover(SUB_TRIGGER)
        ->assertSee('Danger zone')
        ->assertNoAccessibilityIssues();

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->hover(SUB_TRIGGER)
        ->assertSee('Danger zone')
        ->assertNoAccessibilityIssues();
});

// ADR-0022 select all matching.

const SELECT_ALL_MATCHING = '[data-slot="table-select-all-matching"]';

/** 38 members and 12 admins, so a member filter resolves a real 38 across pages. */
function seedFiftyUsersForBulk(): void
{
    User::factory()->count(38)->create();
    User::factory()->admin()->count(12)->create();
}

it('offers select-all-matching, enters all mode, and the confirm cancels without a request (ADR-0022)', function () {
    seedFiftyUsersForBulk();

    withoutMotion(visit('/oriel-users?filter[role][values][]=member')->inLightMode())
        ->click(SELECT_PAGE)
        // Filament-eager: the offer names the full filtered total, not the page.
        ->assertSeeIn(SELECT_ALL_MATCHING, 'Select all 38')
        ->click(SELECT_ALL_MATCHING)
        ->assertSeeIn(SELECTION_COUNT, 'All 38 selected')
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Deactivate selected')
        ->assertVisible('[role="alertdialog"]')
        // The confirm interpolates the effective count, client shown (ADR-0022 D4).
        ->assertSee('deactivate the 38 selected')
        ->click('[data-slot="alert-dialog-cancel"]')
        ->assertNotPresent('[data-sonner-toast]')
        ->assertNoJavaScriptErrors();
});

it('deactivates the full matching set and toasts the server-derived count (ADR-0022 D4)', function () {
    seedFiftyUsersForBulk();

    withoutMotion(visit('/oriel-users?filter[role][values][]=member')->inLightMode())
        ->click(SELECT_PAGE)
        ->click(SELECT_ALL_MATCHING)
        ->assertSeeIn(SELECTION_COUNT, 'All 38 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Deactivate selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="warning"]')
        // The server re-resolved 38 from the ride-along filter, not the page total.
        ->assertSee('38 users deactivated')
        ->assertNoJavaScriptErrors();
});

it('keeps all mode and decrements the count when a row is unticked (except-list, ADR-0022 D3)', function () {
    seedFiftyUsersForBulk();

    withoutMotion(visit('/oriel-users?filter[role][values][]=member')->inLightMode())
        ->click(SELECT_PAGE)
        ->click(SELECT_ALL_MATCHING)
        ->assertSeeIn(SELECTION_COUNT, 'All 38 selected')
        // Unticking one row stays in all mode (the exclude list) and drops to 37,
        // and the offer returns because not everything is selected.
        ->click(FIRST_ROW_CHECKBOX)
        ->assertSeeIn(SELECTION_COUNT, '37 selected')
        ->assertVisible(SELECT_ALL_MATCHING)
        ->assertNoJavaScriptErrors();
});

it('clears all mode when the filter changes (ADR-0022 D3)', function () {
    seedFiftyUsersForBulk();

    withoutMotion(visit('/oriel-users?filter[role][values][]=member')->inLightMode())
        ->click(SELECT_PAGE)
        ->click(SELECT_ALL_MATCHING)
        ->assertSeeIn(SELECTION_COUNT, 'All 38 selected')
        // Resetting the filter is a query change, which clears the selection in
        // either mode, so the banner leaves entirely.
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[data-slot="table-filters-reset"]')
        ->assertMissing('[data-slot="table-selection"]')
        ->assertNoJavaScriptErrors();
});

it('renders the all-selected banner in dark mode without accessibility issues (ADR-0022)', function () {
    seedFiftyUsersForBulk();

    withoutMotion(visit('/oriel-users?filter[role][values][]=member')->inDarkMode())
        ->click(SELECT_PAGE)
        ->click(SELECT_ALL_MATCHING)
        ->assertSeeIn(SELECTION_COUNT, 'All 38 selected')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('opens the create modal instantly with no prefill request (ADR-0018 amendment A2)', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('New user')
        ->assertVisible('[data-slot="dialog-content"]')
        // The create action declares no prefill, so opening it fires no fetch:
        // the resource timing log shows no XHR/fetch to a user record url, and
        // the form is immediately editable on its schema defaults (name empty).
        ->assertScript("window.performance.getEntriesByType('resource').filter(function (e) { return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest') && /\/oriel-users\/[0-9]+/.test(e.name); }).length", 0)
        ->assertValue('[data-slot="dialog-content"] input >> nth=0', '')
        ->assertNoJavaScriptErrors();
});

it('creates a user from the New user toolbar modal, closing it and showing the new row', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('New user')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Zora Newcomer')
        ->fill('[data-slot="dialog-content"] input >> nth=1', 'zora@example.com')
        ->click('Create user')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Zora Newcomer was created')
        ->assertSee('zora@example.com')
        ->assertNoJavaScriptErrors();
});

// The Quick add action demos keepOpen (ADR-0021 Part 0b): a successful submit
// resets the form for the next entry instead of closing the modal, and the
// dismiss closes through the unified animated path (ADR-0018 unified close
// amendment; assertMissing polls, so it absorbs the deferred removal).
it('keeps the Quick add modal open across two saves and closes it on Escape (ADR-0021 keepOpen demo)', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('Quick add')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'First Newcomer')
        ->fill('[data-slot="dialog-content"] input >> nth=1', 'first@example.com')
        ->click('Create another')
        // keepOpen holds the modal open and the form resets to blank for the next.
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertValue('[data-slot="dialog-content"] input >> nth=0', '')
        ->assertSee('First Newcomer')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Second Newcomer')
        ->fill('[data-slot="dialog-content"] input >> nth=1', 'second@example.com')
        ->click('Create another')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('Second Newcomer')
        // Escape dismisses the still-open modal through the animated close path.
        ->keys('[data-slot="dialog-content"]', 'Escape')
        ->assertMissing('[data-slot="dialog-content"]')
        // Both created users remain in the table behind the dismissed modal.
        ->assertSee('First Newcomer')
        ->assertSee('Second Newcomer')
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with an active selection in light mode', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->assertSeeIn(SELECTION_COUNT, '2 selected')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the selection affordances in dark mode without accessibility issues', function () {
    User::factory()->count(2)->create();

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click(SELECT_PAGE)
        ->assertSeeIn(SELECTION_COUNT, '2 selected')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ADR-0025 column manager.

const COLUMN_MANAGER_TRIGGER = '[data-slot="table-column-manager-trigger"]';
// ADR-0082: the manager stages its toggles behind this control by default,
// which is v5's shape and a deliberate break with what Oriel shipped before.
const COLUMN_MANAGER_APPLY = '[data-slot="table-column-manager-apply"]';
const ROLE_HEADER = '[data-oriel-col-key="role"]';
const SUBSCRIBED_HEADER = '[data-oriel-col-key="subscribed"]';
const REORDER_LIVE = '[data-slot="table-reorder-live"]';

it('reorders a column with the keyboard and announces each phase (ADR-0025 D5)', function () {
    seedThreeBrowserUsers();

    $nameHandle = '[data-oriel-col-key="name"] [data-oriel-reorder-handle]';

    withoutMotion(visit('/oriel-users')->inLightMode())
        // avatar is fixed(), so it pins to the start edge (col 2, after the
        // checkbox); name leads the contiguous reorderable run at col 3. The run
        // is the four visible non-fixed columns: name, email, role, Registered.
        ->assertSeeIn('[data-slot="table-head"]:nth-child(2)', 'Avatar')
        ->assertSeeIn('[data-slot="table-head"]:nth-child(3)', 'Name')
        ->keys($nameHandle, 'Space')
        ->assertSee('Grabbed Name. Position 1 of 4')
        ->keys($nameHandle, 'ArrowRight')
        ->assertSee('Moved Name to position 2 of 4')
        ->keys($nameHandle, 'Space')
        ->assertSee('Dropped Name at position 2 of 4')
        // email now leads the run, name follows; avatar still pinned at col 2.
        ->assertSeeIn('[data-slot="table-head"]:nth-child(2)', 'Avatar')
        ->assertSeeIn('[data-slot="table-head"]:nth-child(3)', 'Email')
        ->assertSeeIn('[data-slot="table-head"]:nth-child(4)', 'Name')
        ->assertNoJavaScriptErrors();
});

it('cancels a keyboard reorder with Escape, restoring the original order (ADR-0025 D5)', function () {
    seedThreeBrowserUsers();

    $nameHandle = '[data-oriel-col-key="name"] [data-oriel-reorder-handle]';

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->keys($nameHandle, 'Space')
        ->keys($nameHandle, 'ArrowRight')
        ->keys($nameHandle, 'Escape')
        ->assertSee('Reordering cancelled. Name returned to position 1 of 4')
        // name is back leading the run, at col 3 behind the pinned avatar.
        ->assertSeeIn('[data-slot="table-head"]:nth-child(3)', 'Name')
        ->assertNoJavaScriptErrors();
});

it('moves a column into a position the old per-column model forbade, keeping focus on the grip (ADR-0025 table-level amendment)', function () {
    seedThreeBrowserUsers();

    $nameHandle = '[data-oriel-col-key="name"] [data-oriel-reorder-handle]';

    // Reads the column key of the currently focused reorder handle, or a marker
    // when focus has left a handle entirely. The grabbed grip must keep focus
    // after every arrow press, or a keyboard user is stranded mid-reorder.
    $focusedHandleColumn = <<<'JS'
        (function () {
            var active = document.activeElement;
            if (!active) return 'none';
            if (!active.closest('[data-oriel-reorder-handle]')) return 'not-a-handle';
            var col = active.closest('[data-oriel-col-key]');
            return col ? col.getAttribute('data-oriel-col-key') : 'no-column';
        })()
    JS;

    withoutMotion(visit('/oriel-users')->inLightMode())
        // Grab name and step it right twice through the contiguous run. role is
        // reorderable now (table-level model), so name lands BETWEEN role and
        // Registered: a slot the old per-column model forbade, where role was a
        // fixed anchor name could only hop over. The run total is 4, not 3.
        ->keys($nameHandle, 'Space')
        ->assertScript($focusedHandleColumn, 'name')
        ->keys($nameHandle, 'ArrowRight')
        ->assertScript($focusedHandleColumn, 'name')
        ->keys($nameHandle, 'ArrowRight')
        // Focus must still ride the grabbed grip after the contiguous move.
        ->assertScript($focusedHandleColumn, 'name')
        // Landed order: avatar pinned (col 2), then Email, Role, Name, Registered.
        // name sits immediately after role, which shifted left as it was displaced.
        ->assertSeeIn('[data-slot="table-head"]:nth-child(2)', 'Avatar')
        ->assertSeeIn('[data-slot="table-head"]:nth-child(3)', 'Email')
        ->assertSeeIn('[data-slot="table-head"]:nth-child(4)', 'Role')
        ->assertSeeIn('[data-slot="table-head"]:nth-child(5)', 'Name')
        ->assertSeeIn('[data-slot="table-head"]:nth-child(6)', 'Registered')
        ->assertSee('Moved Name to position 3 of 4')
        // Escape restores the declared order and returns focus to name's grip.
        ->keys($nameHandle, 'Escape')
        ->assertScript($focusedHandleColumn, 'name')
        ->assertSeeIn('[data-slot="table-head"]:nth-child(3)', 'Name')
        ->assertSee('Reordering cancelled. Name returned to position 1 of 4')
        ->assertNoJavaScriptErrors();
});

it('hides a column from the manager, persists it across a reload, and resets (ADR-0025 D1/D4)', function () {
    seedThreeBrowserUsers();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->assertVisible(ROLE_HEADER)
        ->click(COLUMN_MANAGER_TRIGGER)
        ->click('[data-column-key="role"]')
        // ADR-0082: staged, so the column is still there until Apply. This
        // assertion is the BREAKING change made visible rather than a wait.
        ->assertVisible(ROLE_HEADER)
        ->click(COLUMN_MANAGER_APPLY)
        ->assertMissing(ROLE_HEADER)
        // reload: the localStorage preference rehydrates, so role stays hidden.
        ->refresh()
        ->assertMissing(ROLE_HEADER)
        // reset restores the declared defaults.
        ->click(COLUMN_MANAGER_TRIGGER)
        ->click('[data-slot="table-column-manager-reset"]')
        ->assertVisible(ROLE_HEADER)
        ->assertNoJavaScriptErrors();
});

it('reveals a hidden-by-default column through the manager (ADR-0025 D1)', function () {
    seedThreeBrowserUsers();

    withoutMotion(visit('/oriel-users')->inLightMode())
        // subscribed is toggledHiddenByDefault, so it starts absent.
        ->assertMissing(SUBSCRIBED_HEADER)
        ->click(COLUMN_MANAGER_TRIGGER)
        ->click('[data-column-key="subscribed"]')
        ->click(COLUMN_MANAGER_APPLY)
        ->assertVisible(SUBSCRIBED_HEADER)
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the column manager open, in light and dark modes (ADR-0009/0025)', function () {
    seedThreeBrowserUsers();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(COLUMN_MANAGER_TRIGGER)
        ->assertVisible('[data-slot="table-column-manager"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click(COLUMN_MANAGER_TRIGGER)
        ->assertVisible('[data-slot="table-column-manager"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('reorders a column by real pointer drag', function () {
    seedThreeBrowserUsers();

    withoutMotion(visit('/oriel-users')->inLightMode())
        // Drag name to created_at's slot in the contiguous run; avatar stays
        // pinned at col 2, so email leads the run at col 3 afterwards.
        ->drag('[data-oriel-col-key="name"] [data-oriel-reorder-handle]', '[data-oriel-col-key="created_at"]')
        ->assertSeeIn('[data-slot="table-head"]:nth-child(3)', 'Email')
        ->assertNoJavaScriptErrors();
})->skip('Playwright dragTo is unreliable against custom JS/pointer reorder widgets (research 2026-07-18); the keyboard reorder tests above are the deterministic ADR-0025 D5 coverage.');

// ADR-0026 bulk form modals.

const CHANGE_ROLE_SUBMIT = '[data-slot="dialog-content"] button[type="submit"]';

// ADR-0050 changed this test's premise, so the seed changed with it rather than
// the assertions. The form used to open blank always; now it prefills from the
// selection, so a set that AGREES opens on a value and the "blank submit" step
// would be submitting a valid form. Two members and one admin disagree, so the
// prefill omits the key, the modal opens blank, and the ADR-0018 blank-submit
// contract this test exists for is still the thing being exercised.
it('opens the Change role form modal, keeps it open on a blank submit, then changes the role and toasts the count (ADR-0026)', function () {
    User::factory()->count(2)->create(['role' => 'member']);
    User::factory()->create(['role' => 'admin']);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->assertSeeIn(SELECTION_COUNT, '3 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        // :count interpolates against the live selection (ADR-0026 D1).
        ->assertSee('Set the role of the 3 selected users')
        // a blank submit fails validation and keeps the modal open (ADR-0018).
        ->click(CHANGE_ROLE_SUBMIT)
        ->assertVisible('[data-slot="dialog-content"]')
        // choosing a role and submitting closes the modal and toasts the count.
        ->click('[data-slot="dialog-content"] [data-slot="select-trigger"]')
        ->click('Admin')
        ->click(CHANGE_ROLE_SUBMIT)
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('3 users updated to admin')
        // the rows behind the closed modal now show the new role (role is column 5:
        // checkbox, avatar, name, email, role).
        ->assertSeeIn('[data-slot="table-body"] tr:first-child td:nth-child(5)', 'admin')
        ->assertNoJavaScriptErrors();
});

it('changes the role of the full matching set in all mode and toasts the server count (ADR-0022/0026)', function () {
    seedFiftyUsersForBulk();

    withoutMotion(visit('/oriel-users?filter[role][values][]=member')->inLightMode())
        ->click(SELECT_PAGE)
        ->click(SELECT_ALL_MATCHING)
        ->assertSeeIn(SELECTION_COUNT, 'All 38 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('Set the role of the 38 selected users')
        ->click('[data-slot="dialog-content"] [data-slot="select-trigger"]')
        ->click('Admin')
        ->click(CHANGE_ROLE_SUBMIT)
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        // the server re-resolved 38 from the ride-along filter, not the page total.
        ->assertSee('38 users updated to admin')
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the Change role form modal open, in light and dark modes (ADR-0009/0026)', function () {
    User::factory()->count(3)->create(['role' => 'member']);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ADR-0031 D6: the Team relationship select inside the edit modal template.
// The options rode the serialized template (preload through the table model),
// so the prefilled team renders its label with zero option-route fetches.

it('shows the prefilled team label in the edit modal with zero option fetches (ADR-0031 D6)', function () {
    $platform = Team::create(['name' => 'Platform']);
    Team::create(['name' => 'Design']);
    User::factory()->create(['name' => 'Carol Clark', 'team_id' => $platform->id]);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        // The team select trigger shows the prefilled team's label, mapped
        // client-side from the preloaded options.
        ->assertSeeIn('[data-slot="dialog-content"]', 'Platform')
        // The prefill GET hit the record url, but nothing fetched options.
        ->assertScript("window.performance.getEntriesByType('resource').filter(function (e) { return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest') && /options/.test(e.name); }).length", 0)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('changes the team through the modal, saves, and shows the new team on reopen (ADR-0031 D6)', function () {
    $platform = Team::create(['name' => 'Platform']);
    Team::create(['name' => 'Design']);
    $user = User::factory()->create(['name' => 'Carol Clark', 'team_id' => $platform->id]);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        // The plain listbox select: open the team trigger and pick Design.
        ->click('[data-slot="dialog-content"] [data-slot="select-trigger"] >> nth=1')
        ->click('[data-slot="select-content"] >> text=Design')
        ->click('Save changes')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    expect($user->refresh()->team->name)->toBe('Design');

    // Reopen: the fresh prefill carries the new team and its label renders.
    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSeeIn('[data-slot="dialog-content"]', 'Design')
        ->assertNoJavaScriptErrors();
});

// ADR-0082, the per-column chrome, asserted as GEOMETRY and resolved attributes
// rather than as prop presence (rule 3(c)): a width that reaches no style and a
// wrapHeader that reaches no class both pass a presence check on an unchanged
// header. Each assertion ships beside the positive control that would fail if
// the flag were merely inert.
it('draws the per-column chrome and moves the row anchor off the unclickable column', function () {
    seedThreeBrowserUsers();

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // The row's recordUrl anchor is a real <a>. disabledClick() on `name` takes
    // it off that column; `email` is copyable and `avatar` is not text, so it
    // lands on `role`. POSITIVE CONTROL in the same read: the anchor EXISTS
    // somewhere, so this cannot pass on a table that lost its row link entirely.
    $anchor = $page->script(
        '(() => {'
        .' const links = Array.from(document.querySelectorAll(\'[data-slot="table-body"] tr:first-child [data-slot="table-row-link"]\'));'
        .' const cells = Array.from(document.querySelectorAll(\'[data-slot="table-body"] tr:first-child td\'));'
        .' return {'
        .'  count: links.length,'
        .'  href: links[0] ? links[0].getAttribute("href") : null,'
        .'  inNameCell: cells[2] ? cells[2].contains(links[0] ?? null) : false,'
        .'  inRoleCell: cells[4] ? cells[4].contains(links[0] ?? null) : false,'
        .' };'
        .' })()',
    );

    expect($anchor['count'])->toBe(1)
        ->and($anchor['href'])->toStartWith('/oriel-users/')
        ->and($anchor['inNameCell'])->toBeFalse()
        ->and($anchor['inRoleCell'])->toBeTrue();

    // width() is a verbatim CSS length on the header cell, and the painted width
    // is what is asserted rather than the attribute alone.
    $geometry = $page->script(
        '(() => {'
        .' const heads = Array.from(document.querySelectorAll(\'[data-slot="table-head"][data-oriel-col]\'));'
        .' const byKey = (k) => heads.find((h) => h.getAttribute("data-oriel-col-key") === k);'
        .' const name = byKey("name");'
        .' const registered = byKey("created_at");'
        .' const cells = Array.from(document.querySelectorAll(\'[data-slot="table-body"] tr:first-child td\'));'
        .' return {'
        .'  nameStyleWidth: name.style.width,'
        .'  namePaintedWidth: Math.round(name.getBoundingClientRect().width),'
        .'  registeredTitle: registered.getAttribute("title"),'
        .'  nameTitle: name.getAttribute("title"),'
        .'  registeredHeadVerticalAlign: getComputedStyle(registered).verticalAlign,'
        .'  registeredCellVerticalAlign: getComputedStyle(cells[5]).verticalAlign,'
        .' };'
        .' })()',
    );

    expect($geometry['nameStyleWidth'])->toBe('14rem')
        // 14rem at the app's 16px root, and the painted width is what proves the
        // declaration reached the layout rather than only the attribute.
        ->and($geometry['namePaintedWidth'])->toBe(224)
        // headerTooltip() explains the column; the column that set none has none.
        ->and($geometry['registeredTitle'])->toBe('When the account was first created')
        ->and($geometry['nameTitle'])->toBeNull()
        // POSITIVE CONTROL for the cross axis: this table sets none, so every
        // cell and heading keeps the vendored middle. The projects table is
        // where verticalAlignment() is asserted, on rows tall enough for it to
        // mean something.
        ->and($geometry['registeredCellVerticalAlign'])->toBe('middle')
        ->and($geometry['registeredHeadVerticalAlign'])->toBe('middle');

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// ADR-0082: an author-hidden column is not a column the reader can reach. The
// assertions are the two surfaces that would otherwise still offer it.
it('offers an author-hidden column nowhere the reader can reach it', function () {
    seedThreeBrowserUsers();

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    $hidden = $page->script(
        '(() => {'
        .' const heads = [...document.querySelectorAll(\'[data-slot="table-head"][data-oriel-col]\')].map((h) => h.getAttribute("data-oriel-col-key"));'
        .' return { heads, cells: document.querySelectorAll(\'[data-slot="table-body"] tr:first-child td\').length }; })()',
    );

    expect($hidden['heads'])->not->toContain('id');

    // The column manager is the surface that would still offer it: a toggleable
    // column the reader hid is IN that list with its switch off, so a hidden
    // column appearing there would be the reader's way back to what the author
    // took away.
    $page->click(COLUMN_MANAGER_TRIGGER);

    $manager = $page->script(
        '(() => new Promise((r) => setTimeout(() => r({'
        .'  entries: [...document.querySelectorAll(\'[data-slot="table-column-toggle"]\')].map((l) => l.getAttribute("data-column-key")),'
        .' }), 120)))()',
    );

    expect($manager['entries'])->not->toContain('id')
        // POSITIVE CONTROL for the read itself, and it EARNED its place: the
        // first spelling of this probe matched nothing, so the assertion above
        // was passing on an empty list rather than on a manager that omits the
        // column.
        ->and($manager['entries'])->toContain('role');

    // POSITIVE CONTROL, same page, condition flipped: the column IS a column,
    // so its absence above is the condition rather than a column that does not
    // exist or a manager that lists nothing.
    $revealed = withoutMotion(visit('/oriel-users?internal=1')->inLightMode())->script(
        '(() => [...document.querySelectorAll(\'[data-slot="table-head"][data-oriel-col]\')].map((h) => h.getAttribute("data-oriel-col-key")))()',
    );

    expect($revealed)->toContain('id');

    $page->assertNoJavaScriptErrors();
});
