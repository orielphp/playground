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
