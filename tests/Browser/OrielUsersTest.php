<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// ADR-0009 layer 4. The users table is DB-backed, so this file opts back into
// RefreshDatabase (the browser plugin's in-process server shares this app
// container, so it sees the seeded rows) and factory-seeds a deterministic
// dataset per scenario. The first body cell selector pins row order.
uses(RefreshDatabase::class);

const FIRST_NAME_CELL = '[data-slot="table-body"] tr:first-child td:first-child';

function seedThreeUsers(): void
{
    User::factory()->create(['name' => 'Alice Adams', 'email' => 'alice@example.com', 'created_at' => now()->subDays(3)]);
    User::factory()->create(['name' => 'Bob Brown', 'email' => 'bob@example.com', 'created_at' => now()->subDays(2)]);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'created_at' => now()->subDay()]);
}

it('renders the users table with headers and the default descending order', function () {
    seedThreeUsers();

    visit('/oriel-users')->inLightMode()
        ->assertSee('Users')
        ->assertSee('Name')
        ->assertSee('Email')
        ->assertSee('Registered')
        ->assertSeeIn(FIRST_NAME_CELL, 'Carol Clark') // created_at descending
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('cycles a sortable header between ascending and descending and updates the URL', function () {
    seedThreeUsers();

    visit('/oriel-users')
        ->click('Name')
        ->assertQueryStringHas('sort', 'name')
        ->assertSeeIn(FIRST_NAME_CELL, 'Alice Adams')
        ->click('Name')
        ->assertQueryStringHas('sort', '-name')
        ->assertSeeIn(FIRST_NAME_CELL, 'Carol Clark')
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
    seedThreeUsers();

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
    seedThreeUsers();

    visit('/oriel-users')->inDarkMode()
        ->assertSee('Users')
        ->assertVisible('[data-slot="table"]')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('narrows the table as the search is typed and resets the page in the URL', function () {
    seedThreeUsers();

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
    seedThreeUsers();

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
    seedThreeUsers();

    // every seeded email shares the example.com domain, so this term matches all
    // three; the name-ascending sort then puts Alice Adams first.
    visit('/oriel-users?search=example.com&sort=name')
        ->assertSeeIn(FIRST_NAME_CELL, 'Alice Adams')
        ->assertQueryStringHas('search', 'example.com')
        ->assertQueryStringHas('sort', 'name')
        ->assertNoJavaScriptErrors();
});

it('applies the role filter from the popover and narrows the table', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    visit('/oriel-users')
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[aria-label="Role"]')
        ->click('Admin')
        ->assertSeeIn(FIRST_NAME_CELL, 'Ada Admin')
        ->assertDontSee('Mel Member')
        ->assertNoJavaScriptErrors();
});

it('reproduces a shared filter from the URL and clears it with a reset', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    visit('/oriel-users?filter[role]=admin')
        ->assertSeeIn(FIRST_NAME_CELL, 'Ada Admin')
        ->assertDontSee('Mel Member')
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[data-slot="table-filters-reset"]')
        ->assertSee('Mel Member')
        ->assertQueryStringMissing('filter')
        ->assertNoJavaScriptErrors();
});

it('shows the no-results state when a filter matches nothing', function () {
    User::factory()->count(2)->create();

    visit('/oriel-users?filter[role]=admin')->inLightMode()
        ->assertSee('No records match')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('navigates to the user detail page from the view row action', function () {
    User::factory()->create(['name' => 'Zed Zephyr', 'email' => 'zed@example.com']);

    visit('/oriel-users')->inLightMode()
        ->click('View')
        ->assertSee('Zed Zephyr')
        ->assertSee('Email: zed@example.com')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('opens the row action group showing the reminder action and the danger section', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[aria-label="Open menu"]')
        ->assertSee('Send reminder')
        ->assertSee('Danger zone')
        ->assertSee('Deactivate')
        ->assertVisible('[data-slot="dropdown-menu-separator"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('sends a reminder from the group and shows a success toast', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    visit('/oriel-users')
        ->click('[aria-label="Open menu"]')
        ->click('Send reminder')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Reminder sent to Zed Zephyr')
        ->assertNoJavaScriptErrors();
});

it('cancels the grouped deactivate confirmation without making a request', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    visit('/oriel-users')
        ->click('[aria-label="Open menu"]')
        ->click('Deactivate')
        ->assertSee('Deactivate this user?')
        ->click('[data-slot="alert-dialog-cancel"]')
        ->assertDontSee('was deactivated')
        ->assertNoJavaScriptErrors();
});

it('deactivates from the group after confirming and shows a warning toast', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    visit('/oriel-users')
        ->click('[aria-label="Open menu"]')
        ->click('Deactivate')
        ->assertSee('Deactivate this user?')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertSee('Zed Zephyr was deactivated')
        ->assertNoJavaScriptErrors();
});

it('closes the row action menu with Escape', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    visit('/oriel-users')
        ->click('[aria-label="Open menu"]')
        ->assertSee('Send reminder')
        ->keys('[data-slot="dropdown-menu-content"]', 'Escape')
        ->assertMissing('[data-slot="dropdown-menu-content"]')
        ->assertNoJavaScriptErrors();
});

it('renders the open row action menu in dark mode', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click('[aria-label="Open menu"]')
        ->assertSee('Send reminder')
        ->assertSee('Danger zone')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('selects a grouped action with the keyboard from the portalled menu', function () {
    User::factory()->create(['name' => 'Zed Zephyr']);

    visit('/oriel-users')
        ->keys('[aria-label="Open menu"]', 'Enter')
        ->keys('[data-slot="dropdown-menu-content"]', 'ArrowDown')
        ->keys('[data-slot="dropdown-menu-content"]', 'Enter')
        ->assertVisible('[data-sonner-toast][data-type="success"]');
})->skip('reka-ui portalled menu: keyboard selection (ArrowDown/Enter) does not route through the plugin\'s element-scoped key presses in this Pest browser version, the same wall as the OrielFormTest portalled-listbox precedent. The mouse path covers menu selection; keyboard is verified in the agent-browser visual review (Part F). Descoped per the session descope policy.');

it('shows an active-filter chip and removes only that filter from its chip control', function () {
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Mel Member']);

    visit('/oriel-users')->inLightMode()
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[aria-label="Role"]')
        ->click('Admin')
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

    visit('/oriel-users?filter[role]=admin')
        ->assertSeeIn('[data-slot="table-active-filters"]', 'Role: Admin')
        ->assertDontSee('Mel Member')
        ->click('[data-slot="table-clear-filters"]')
        ->assertSee('Mel Member')
        ->assertQueryStringMissing('filter')
        ->assertNoJavaScriptErrors();
});

it('lays out the toolbar with search on the left and the filters group on the right', function () {
    seedThreeUsers();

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

    visit('/oriel-users?filter[role]=admin')->inDarkMode()
        ->assertSeeIn('[data-slot="table-active-filters"]', 'Role: Admin')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
