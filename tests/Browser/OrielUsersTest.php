<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Team;
use App\Models\User;

// A submenu is opened from the keyboard before an item in it is acted on: Playwright moves the
// pointer in one jump, which reka reads as leaving a submenu that opened to the left, and closes it.
const SUB_TRIGGER = '[data-slot="dropdown-menu-sub-trigger"]';

const SUB_CONTENT = '[data-slot="dropdown-menu-sub-content"]';

// Factory-seeds a deterministic dataset per scenario; the whole Browser suite runs under
// RefreshDatabase. The first body cell selector pins row order.

// The selection checkbox column is the first cell and avatar is fixed() so it pins to the second;
// the name is the third. Row navigation and the name assertions target it.
const FIRST_NAME_CELL = '[data-slot="table-body"] tr:first-child td:nth-child(3)';

it('renders the users table with headers and the default descending order', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users')->inLightMode()
        ->assertSee('Users')
        ->assertSee('Name')
        ->assertSee('Email')
        ->assertSee('Registered')
        // email declares no label(): its header is the server-derived sentence-case headline of
        // the key.
        ->assertSeeIn('[data-slot="table-head"]:nth-child(4)', 'Email')
        ->assertSeeIn(FIRST_NAME_CELL, 'Carol Clark') // created_at descending
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The column display breadth. With the leading selection checkbox and avatar pinned to the start
// (fixed()), and subscribed revealed, the cell columns are avatar=2, name=3, email=4, role=5,
// subscribed=6.

it('renders the display columns: a role badge, a boolean icon per row, and an avatar with alt', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin', 'email' => 'ada@example.com', 'subscribed' => true, 'created_at' => now()]);
    User::factory()->create(['name' => 'Mel Member', 'email' => 'mel@example.com', 'subscribed' => false, 'created_at' => now()->subDay()]);

    // withoutMotion because applying closes the manager, so the axe scan below would otherwise
    // sample the dismissal's fade-out, whose partial opacity reads as a washed-out #f3f3f3 on
    // white and fails contrast.
    withoutMotion(visit('/oriel-users')->inLightMode())
        // subscribed is toggledHiddenByDefault; reveal it through the column manager so the
        // boolean IconColumn renders, restoring the full declared column order.
        ->click(COLUMN_MANAGER_TRIGGER)
        ->click('[data-column-key="subscribed"]')
        // The manager stages, so a toggle is an intention until Apply replays it.
        ->click(COLUMN_MANAGER_APPLY)
        ->assertSee('Subscribed')
        ->assertSee('Avatar')
        ->assertSeeIn('[data-slot="table-body"] tr:first-child td:nth-child(5) [data-slot="badge"]', 'admin')
        ->assertVisible('[data-slot="table-body"] tr:first-child td:nth-child(6) .lucide-circle-check')
        ->assertVisible('[data-slot="table-body"] tr:nth-child(2) td:nth-child(6) .lucide-circle-x')
        // avatar is pinned to the start (fixed()), so its image cell is column 2
        ->assertAttribute('[data-slot="table-body"] tr:first-child td:nth-child(2) img', 'alt', 'Ada Admin')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the display columns in dark mode without accessibility issues', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin', 'subscribed' => true]);
    User::factory()->create(['name' => 'Mel Member', 'subscribed' => false]);

    visit('/oriel-users')->inDarkMode()
        // avatar is fixed(), so it pins to column 2 (checkbox, avatar, name, email, role), with
        // subscribed hidden by default.
        ->assertVisible('[data-slot="table-body"] tr:first-child td:nth-child(2) img')
        ->assertNoAccessibilityIssues()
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

/**
 * One searchable filter's own region. The demo carries two of them in one popover (a lazy `team`
 * and a preloaded `team_eager`), so an unscoped `[data-oriel-filter-option]` matches both lists
 * and cannot say which one it read.
 */
function filterRegion(string $name): string
{
    return '[data-oriel-filter-searchable-for="'.$name.'"]';
}

it('narrows the searchable team filter options by the typed query before applying (ADR-0031 D7)', function () {
    $platform = Team::create(['name' => 'Platform']);
    $design = Team::create(['name' => 'Design']);
    User::factory()->create(['name' => 'Pat Platform', 'team_id' => $platform->id]);
    User::factory()->create(['name' => 'Des Designer', 'team_id' => $design->id]);

    // The preloaded twin, whose narrowing is client-side over the options that rode the node. The
    // lazy one's narrowing is a server round trip and is covered separately below.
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
 * Counts the filter options requests the client actually made, off the performance timeline and
 * across both transports: the instrument the field's lazy options use, pointed at a filter's
 * route.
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

// The feature tests pin the serialized shape (options present for eager, absent for lazy); only
// the browser can show the lifecycle, because the painted list is identical either way.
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

// A panel whose height grows with its content is geometry, so this asserts resolved extents rather
// than presence. With five filters an unbounded panel runs 69px past a 900px viewport with
// max-height:none and overflow-y:visible, so the last filter's option rows are painted, focusable
// and unreachable, and presence and axe both pass on it.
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

// Both resets default to v5's header. The users table sets neither, so it is where the default is
// measured, in both surfaces, in both modes.
it('paints both resets in their headers by default, above what they reset', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        $page = withoutMotion(visit('/oriel-users?filter[role][values][]=admin')->{$mode}());

        $page->click('[data-slot="table-filters-trigger"]');

        // Read once the dropdown is drawn, not after a fixed pause: null until it is.
        $filters = static fn (): ?string => $page->script(<<<'JS'
        (() => {
            const form = document.querySelector('[data-oriel-table-filters]');
            if (form === null) return null;
            const resets = form.querySelectorAll('[data-slot="table-filters-reset"]');
            const reset = resets[0].getBoundingClientRect();
            const grid = form.querySelector('[data-oriel-table-filters-grid]').getBoundingClientRect();
            const footer = form.querySelector('[data-slot="table-filters-footer"]');

            return [
                resets.length,
                resets[0].closest('[data-slot="table-filters-header"]') !== null,
                reset.bottom <= grid.top,
                Math.abs(Math.round(reset.right - grid.right)) <= 1,
                footer !== null && footer.querySelector('[data-slot="table-filters-reset"]') === null,
            ].join(',');
        })()
        JS);

        // One reset, in the header row, above the controls, flush with their
        // end edge, and gone from the footer that still holds Apply.
        eventually(fn () => expect($filters())->toBe('1,true,true,true,true'));

        $page->assertNoAccessibilityIssues();

        $page->click('[data-slot="table-filters-trigger"]')
            ->click(COLUMN_MANAGER_TRIGGER);

        $manager = static fn (): ?string => $page->script(<<<'JS'
        (() => {
            const surface = document.querySelector('[data-slot="table-column-manager"]');
            if (surface === null) return null;
            const resets = surface.querySelectorAll('[data-slot="table-column-manager-reset"]');
            const toggles = [...surface.querySelectorAll('[data-slot="table-column-toggle"]')];
            const apply = surface.querySelector('[data-slot="table-column-manager-apply"]');

            return [
                resets.length,
                resets[0].getBoundingClientRect().bottom <= toggles[0].getBoundingClientRect().top,
                apply.getBoundingClientRect().top >= toggles[toggles.length - 1].getBoundingClientRect().bottom,
            ].join(',');
        })()
        JS);

        // One reset, above the first toggle; Apply stays beneath the last.
        eventually(fn () => expect($manager())->toBe('1,true,true'));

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

// The row itself navigates, via recordUrl(), rather than an inline "View" row action. These pin
// the row/kebab interplay so a click-guard regression (treating the row-actions kebab or a menu
// item as plain row content) fails loudly here first.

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

it('anchors the row link on a text cell, not the pinned avatar, and passes axe in dark mode', function () {
    seedThreeBrowserUsers();

    visit('/oriel-users')->inDarkMode()
        // The row's real <a> link rides the first eligible text column, not the pinned avatar
        // image at cell two: a text link is announced and reached far better by assistive tech. A
        // click anywhere in the row still navigates.
        //
        // Name declares disabledClick(), so the anchor lands on Role (cell five). What this pins
        // is that an image column never takes the anchor; the per-column-chrome test asserts the
        // move itself.
        ->assertVisible('[data-slot="table-body"] tr:first-child td:nth-child(5) a')
        ->assertNotPresent('[data-slot="table-body"] tr:first-child td:nth-child(2) a')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// "Danger zone" is a submenu entry, so "Deactivate" is behind it rather than beside it and there
// is no separator.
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

it('cancels the grouped deactivate confirmation without making a request', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    $page = withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->keys(SUB_TRIGGER, 'ArrowRight')
        ->assertAttribute(SUB_CONTENT, 'data-state', 'open')
        ->keys(SUB_CONTENT.' [role="menuitem"]:has-text("Deactivate")', 'Enter')
        ->assertSee('Deactivate this user?')
        ->click('[data-slot="alert-dialog-cancel"]')
        ->assertMissing('[role="alertdialog"]')
        ->assertDontSee('was deactivated')
        ->assertNoJavaScriptErrors();

    // The hoisted dialog has no trigger of its own, so focus used to fall to the page body; it
    // returns to the menu's. Read once the close has run, bounded, since the dialog leaves before
    // its focus hand-off.
    eventually(fn () => expect($page->script('document.activeElement === document.querySelector(\'[data-slot="table-body"] tr:first-child [aria-label="Open menu"]\')'))->toBeTrue());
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

    // withoutMotion is what makes the portalled ArrowDown+Enter land, as OrielBuilderTest's
    // keyboard block pick does through the same keys() API: without it this is a transition race,
    // not a routing limitation.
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

it('renders active-filter chips in dark mode without accessibility issues', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    visit('/oriel-users?filter[role][values][]=admin')->inDarkMode()
        ->assertSeeIn('[data-slot="table-active-filters"]', 'Role: Admin')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// A row action must land back on the table state it was fired from: a row action that dropped the
// table's query string would pass assertions on the dialog and the toast alone. Twelve members all
// match the search on their example.com email, spanning two pages at the default page size of 10;
// one admin on another domain proves the role filter and the search stay applied, because a
// dropped query string brings the admin back on page 1.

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
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->keys(SUB_TRIGGER, 'ArrowRight')
        ->assertAttribute(SUB_CONTENT, 'data-state', 'open')
        ->keys(SUB_CONTENT.' [role="menuitem"]:has-text("Deactivate")', 'Enter')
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

// Modal action mode. The kebab's "Edit" item opens a form modal prefilled by a read-only fetch; a
// valid save closes it through a server closeModal effect, toasts, and refreshes the row behind it
// by construction, while an invalid save keeps it open with its errors.

it('opens the prefilled edit modal from the kebab without navigating the row', function () {
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member']);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('Edit user')
        ->assertPathIs('/oriel-users')
        ->assertValue('[data-slot="dialog-content"] input >> nth=0', 'Carol Clark')
        // The declared prefill fired a GET to the row's own url: the resource timing log carries a
        // fetch to /oriel-users/<id>.
        ->assertScript("window.performance.getEntriesByType('resource').filter(function (e) { return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest') && /\/oriel-users\/[0-9]+/.test(e.name); }).length >= 1", true)
        ->assertNoAccessibilityIssues()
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

const SELECT_PAGE = '[data-slot="table-select-page"]';
const SELECTION_COUNT = '[data-slot="table-selection-count"]';
const FIRST_ROW_CHECKBOX = '[data-slot="table-body"] tr:first-child [data-slot="table-select-row"]';

// v5's `fi-selected`: a ticked record row carries a fill and a 2px start edge on its first
// cell. Read off the resolved paint, because a `data-state` attribute passes on a utility
// Tailwind never generated. The pointer is moved off the row first, since a clickable row's
// hover fill would otherwise stand in for it.
//
// `mutedContrast` is the muted-foreground pair against the row's fill composited over the
// surface beneath it, because a gray column is exactly that token and the vendored `bg-muted`
// takes it to 4.31:1.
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

// The grouped bulk actions are a submenu, not a labelled section, so "Deactivate permanently" is
// not in the DOM until the submenu opens.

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
        ->keys(SUB_TRIGGER, 'ArrowRight')
        ->assertAttribute(SUB_CONTENT, 'data-state', 'open')
        ->assertSee('Deactivate now')
        // Flattened by dropdown(false), so it sits at the submenu's own level with
        // no entry of its own: the positive control for the "behind an entry"
        // assertions around it, since it is a group that is NOT one.
        ->assertSee('Export selected')
        ->assertSee('Danger zone')
        // A second submenu level, so this one is still behind another entry.
        ->assertDontSee('Deactivate permanently')
        ->keys(SUB_TRIGGER.':has-text("Danger zone")', 'ArrowRight')
        ->assertAttribute(SUB_CONTENT.':has-text("Deactivate permanently")', 'data-state', 'open')
        ->keys('[role="menuitem"]:has-text("Deactivate permanently")', 'Enter')
        ->assertVisible('[role="alertdialog"]')
        ->assertSee('deactivate the 2 selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="warning"]')
        ->assertSee('2 users deactivated')
        ->assertNoJavaScriptErrors();
});

// reka's keyboard model, which v5 has no equivalent for at all. Right Arrow enters the submenu and
// Left Arrow leaves it, and leaving must return focus to the entry that opened it rather than
// dropping it to the document.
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

// The bulk prefill, pinned at the request level, because what this feature does is issue one
// particular GET and the resulting modal would look identical if the server had guessed.
//
// The query reads the performance timeline for both transports, since a prefill rides Inertia's
// http client and the initiatorType is not guaranteed to be one of them. It returns the decoded
// query string of the prefill request so the envelope itself is the assertion, not merely that
// something was fetched.
// The Select inside the open modal. Unscoped, `[data-slot="select-trigger"]` also matches the
// pagination's rows-per-page control, which is a strict-mode violation rather than a wrong answer.
const MODAL_SELECT = '[data-slot="dialog-content"] [data-slot="select-trigger"]';

const PREFILL_HITS = "window.performance.getEntriesByType('resource').filter(function (e) {"
    ." return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')"
    ." && e.name.indexOf('/oriel-users/bulk-change-role/prefill') !== -1; })";

// A resource entry exists only once the response has completed, so the count is the property the
// prefill's arrival changes. The modal opening is a paint that does not wait for it.
const PREFILL_ARRIVED = PREFILL_HITS.'.length';

const PREFILL_QUERY = '(function () { var hit = '.PREFILL_HITS.';'
    .' if (hit.length !== 1) { return "requests=" + hit.length; }'
    .' return decodeURIComponent(new URL(hit[0].name).search); })()';

it('prefills the bulk form from an explicit selection, and the GET carries the record list (ADR-0050 D1)', function () {
    User::factory()->count(2)->create(['role' => 'admin']);

    $page = withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]');

    // The URL and the payload, both modes' shared half: mode plus the claimed keys.
    $query = $page->assertScript(PREFILL_ARRIVED, 1)->script(PREFILL_QUERY);

    expect($query)->toContain('mode=explicit')
        ->and($query)->toContain('records[]=');

    // The two share a role, so the endpoint returned it and the Select opens on that value rather
    // than blank. Scoped to the dialog, because "Admin" also appears in the table's own role
    // column behind it.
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
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertScript(PREFILL_ARRIVED, 1);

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

// Observed in the modal rather than at the endpoint: a selection that disagrees opens blank. The
// positive control is the explicit-selection test above, which sees "Admin" under the same
// machinery.
it('opens the prefilled bulk form blank when the selected roles disagree (ADR-0050 D2)', function () {
    User::factory()->create(['role' => 'admin']);
    User::factory()->create(['role' => 'member']);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click(SELECT_PAGE)
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Change role')
        ->assertVisible('[data-slot="dialog-content"]')
        // The Select shows its placeholder, not a role: no shared value exists and Oriel invents
        // none. Scoped to the Select, since both role names appear in the table behind the modal
        // and a page-wide assertion would be reading the wrong element entirely.
        ->assertDontSeeIn(MODAL_SELECT, 'Admin')
        ->assertDontSeeIn(MODAL_SELECT, 'Member')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// The axe gate on a settled state: the open submenu is the state the whole feature adds, so it is
// checked in both modes rather than only on the closed menu the other tests leave behind.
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
        // The confirm interpolates the effective count, client shown.
        ->assertSee('deactivate the 38 selected')
        ->click('[data-slot="alert-dialog-cancel"]')
        ->assertNotPresent('[data-sonner-toast]')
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

const COLUMN_MANAGER_TRIGGER = '[data-slot="table-column-manager-trigger"]';
// The manager stages its toggles behind this control by default, which is v5's shape.
const COLUMN_MANAGER_APPLY = '[data-slot="table-column-manager-apply"]';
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
        // Grab name and step it right twice through the contiguous run. role is reorderable
        // (table-level model), so name lands between role and Registered. The run total is 4.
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

// The Team relationship select inside the edit modal template. The options rode the serialized
// template (preload through the table model), so the prefilled team renders its label with zero
// option-route fetches.

it('shows the prefilled team label in the edit modal with zero option fetches (ADR-0031 D6)', function () {
    $platform = Team::create(['name' => 'Platform']);
    Team::create(['name' => 'Design']);
    User::factory()->create(['name' => 'Carol Clark', 'team_id' => $platform->id]);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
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
        ->click('[data-slot="dialog-content"] [data-slot="select-trigger"] >> nth=1')
        ->click('[data-slot="select-content"] >> text=Design')
        ->click('Save changes')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    expect($user->refresh()->team->name)->toBe('Design');

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSeeIn('[data-slot="dialog-content"]', 'Design')
        ->assertNoJavaScriptErrors();
});

// The per-column chrome, asserted as geometry and resolved attributes rather than as prop
// presence: a width that reaches no style and a wrapHeader that reaches no class both pass a
// presence check on an unchanged header. Each assertion ships beside the positive control that
// would fail if the flag were merely inert.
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

// Decision D1: the open demos write demo people only. A guest reaching an account that can sign in, here
// as a project's owner, is answered with the refusal and the account stays as it was, while a demo
// person stays editable from the same control.
it('refuses a guest\'s edit of an account that can sign in on screen and changes nothing, while a demo person is still edited', function () {
    $account = User::factory()->account()->create(['name' => 'Ada Account', 'email' => 'ada.account@example.com']);
    $demo = User::factory()->create(['name' => 'Dee Demo', 'email' => 'dee.demo@example.com']);
    $owned = Project::factory()->create(['name' => 'Owned by an account', 'owner_id' => $account->id]);
    $open = Project::factory()->create(['name' => 'Owned by a demo person', 'owner_id' => $demo->id]);

    // The owner picker offers the demo people only, so an account that owns a project is shown by its key, never named.
    $page = withoutMotion(visit("/oriel-projects/{$owned->id}/edit"))->assertValue('[data-oriel-select="owner_id"] input', (string) $account->id);
    $page->click('[data-oriel-select-edit-for="owner_id"]')->assertSeeIn('[data-sonner-toast][data-type="error"]', 'You are not allowed to make that change');
    // The refusal closes the modal and leaves the toast, with no retry panel: a retry would be refused again.
    awaitDialogClosed($page);
    $page->assertDontSee('This form could not be loaded')->assertNoAccessibilityIssues();
    // The address of the account never reached the page.
    expect($page->script('document.documentElement.outerHTML.includes("ada.account@example.com")'))->toBeFalse()
        ->and($account->fresh()->only('name', 'email'))->toBe(['name' => 'Ada Account', 'email' => 'ada.account@example.com']);

    // The positive control: the demo person's edit fills and saves.
    $page = withoutMotion(visit("/oriel-projects/{$open->id}/edit"))->assertValue('[data-oriel-select="owner_id"] input', 'Dee Demo');
    awaitDialogOpen($page->click('[data-oriel-select-edit-for="owner_id"]'));
    $page->assertValue('[role="dialog"] [data-slot="field"]:has(label:text-is("Email")) input', 'dee.demo@example.com')
        ->fill('[role="dialog"] [data-slot="field"]:has(label:text-is("Name")) input', 'Dee Renamed')
        ->click('[role="dialog"] button[type="submit"]');
    awaitDialogClosed($page);
    eventually(fn () => expect($demo->fresh()->name)->toBe('Dee Renamed'));
    $page->assertValue('[data-oriel-select="owner_id"] input', 'Dee Renamed')->assertNoJavaScriptErrors();
});

// Round 24, R2-02. The edited option remounts its combobox, and the click and focus listeners were
// attached to the first input element, so the list never opened again.
it('opens the owner select\'s list again after an option was edited from it', function () {
    $demo = User::factory()->create(['name' => 'Dee Demo', 'email' => 'dee.demo@example.com']);
    User::factory()->create(['name' => 'Eli Other', 'email' => 'eli.other@example.com']);
    $open = Project::factory()->create(['name' => 'Owned by a demo person', 'owner_id' => $demo->id]);

    $page = withoutMotion(visit("/oriel-projects/{$open->id}/edit"))->assertValue('[data-oriel-select="owner_id"] input', 'Dee Demo');

    // POSITIVE CONTROL: before any edit the click opens the list.
    $page->click('[data-oriel-select="owner_id"] input')->assertVisible('[role="listbox"]')->keys('[data-oriel-select="owner_id"] input', 'Escape');

    awaitDialogOpen($page->click('[data-oriel-select-edit-for="owner_id"]'));
    $page->fill('[role="dialog"] [data-slot="field"]:has(label:text-is("Name")) input', 'Dee Renamed')
        ->click('[role="dialog"] button[type="submit"]');
    awaitDialogClosed($page);
    $page->assertValue('[data-oriel-select="owner_id"] input', 'Dee Renamed');

    $page->click('[data-oriel-select="owner_id"] input')->assertVisible('[role="listbox"]')->assertNoJavaScriptErrors();
});
