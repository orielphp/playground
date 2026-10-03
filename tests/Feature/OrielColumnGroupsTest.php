<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Testing\TestResponse;

// The column groups demo over HTTP: the leaf columns stay flat and the groups ride beside them.

/** @return array<string, mixed> */
function columnGroupsTable(string $query = ''): array
{
    $schema = test()->get('/oriel-column-groups'.$query, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
    ])->assertOk()->json('props.envelope.schema');

    $table = findFirstNodeOfType($schema, 'table');

    expect($table)->not->toBeNull();

    return $table['props'];
}

it('serves the leaf columns flat and the groups beside them, naming their members', function (): void {
    Project::factory()->create(['name' => 'Alpha', 'budget' => 1000]);

    $props = columnGroupsTable();

    expect(array_column($props['columns'], 'key'))->toBe(['name', 'status', 'due_date', 'budget', 'code', 'description'])
        ->and($props['columnGroups'])->toBe([
            ['label' => 'Schedule', 'columns' => ['status', 'due_date']],
            ['label' => 'Money', 'columns' => ['budget', 'code'], 'align' => 'center', 'extraHeaderAttributes' => ['data-testid' => 'money-heading']],
            ['label' => 'Notes', 'columns' => ['description'], 'visibleFrom' => 'lg'],
        ])
        ->and($props['reorderableColumns'])->toBeTrue();
});

it('sorts by a grouped member and summarizes under it, as any leaf column', function (): void {
    Project::factory()->create(['name' => 'Alpha', 'budget' => 1000]);
    Project::factory()->create(['name' => 'Bravo', 'budget' => 4000]);

    $props = columnGroupsTable('?sort=-budget');

    expect($props['sort'])->toMatchArray(['column' => 'budget', 'direction' => 'desc'])
        ->and(array_column($props['rows'], 'name'))->toBe(['Bravo', 'Alpha'])
        ->and($props['summaries'][0]['values'])->toHaveKey('budget');
});

it('draws the group row over an empty table, which keeps its groups', function (): void {
    $props = columnGroupsTable();

    expect($props['rows'] ?? [])->toBe([])
        ->and(array_column($props['columnGroups'], 'label'))->toBe(['Schedule', 'Money', 'Notes']);
});

// ---- a saved view that carries a moved group ----
//
// The order is the flat list of column keys with each group's members side by side, so a moved
// group needs no field of its own. The write route is app-owned and the boundary refuses an order
// that would split a group, the way the label's own validation refuses a bad name.

const COLUMN_GROUP_VIEWS_TABLE = 'grouped-projects';

function columnGroupViewPost(array $columns, string $label = 'Mine'): TestResponse
{
    return test()->actingAs(User::factory()->create())->post('/oriel-column-groups/views', ['label' => $label, 'columns' => $columns]);
}

function columnGroupStoredViews(): int
{
    return SavedView::query()->where('table_key', COLUMN_GROUP_VIEWS_TABLE)->count();
}

it('stores a view whose order moves a whole group, in the same flat list as any order', function (): void {
    columnGroupViewPost(['order' => ['name', 'budget', 'code', 'status', 'due_date', 'description'], 'hidden' => ['code']])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(SavedView::query()->where('table_key', COLUMN_GROUP_VIEWS_TABLE)->firstOrFail()->columns)->toBe([
        'order' => ['name', 'budget', 'code', 'status', 'due_date', 'description'],
        'hidden' => ['code'],
    ]);
});

it('refuses an order that splits a group, and stores nothing', function (array $order): void {
    columnGroupViewPost(['order' => $order])->assertSessionHasErrors('columns.order');

    expect(columnGroupStoredViews())->toBe(0)
        ->and(collect(session('errors')->get('columns.order'))->implode(' '))->toBe('A column group stays together, so that column order was not saved.');
})->with([
    'a column between the members' => [['name', 'status', 'budget', 'due_date', 'code', 'description']],
    'a member sent to the far end' => [['budget', 'status', 'due_date', 'code', 'name', 'description']],
    'duplicates dropped to reveal the split' => [['status', 'name', 'status', 'due_date']],
]);

it('stores a short order whose missing members the renderer seats beside their group', function (): void {
    columnGroupViewPost(['order' => ['code', 'status']])->assertRedirect()->assertSessionHasNoErrors();

    expect(SavedView::query()->where('table_key', COLUMN_GROUP_VIEWS_TABLE)->firstOrFail()->columns['order'])->toBe(['code', 'status']);
});

it('drops a group name and an unknown key as it drops any stale key, and stores the rest', function (): void {
    columnGroupViewPost(['order' => ['Money', 'group::Money', 'budget', 'code', 'name'], 'hidden' => ['Schedule', 'ghost']])->assertRedirect();

    expect(SavedView::query()->where('table_key', COLUMN_GROUP_VIEWS_TABLE)->firstOrFail()->columns)->toBe([
        'order' => ['budget', 'code', 'name'],
        'hidden' => [],
    ]);
});

/**
 * Both Pest layers run inside Laravel's CSRF exemption, so each test re-enables the middleware
 * for one request; the cross-site pair sends Sec-Fetch-Site: cross-site so the token alone
 * decides. This proves the route's requirement, not the renderer's compliance, which the live
 * click covers.
 */
function columnGroupViewsEnforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

function columnGroupViewsWithToken(): void
{
    test()->startSession();

    $encrypter = app('encrypter');
    $cookieValue = CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token();

    test()->withHeader('X-XSRF-TOKEN', $encrypter->encrypt($cookieValue, false));
}

function columnGroupViewsSend(bool $crossSite): TestResponse
{
    if ($crossSite) {
        test()->withHeader('Sec-Fetch-Site', 'cross-site');
    }

    return columnGroupViewPost(['order' => ['name', 'budget', 'code', 'status', 'due_date', 'description']]);
}

it('refuses a saved view write that carries no CSRF token, once the middleware is really running', function (bool $crossSite): void {
    columnGroupViewsEnforceCsrf();

    columnGroupViewsSend($crossSite)->assertStatus(419);

    expect(columnGroupStoredViews())->toBe(0);
})->with(['no fetch metadata sent' => false, 'cross-site, so the short-circuit cannot admit it' => true]);

it('accepts the same saved view write when it carries the token the renderer sends', function (bool $crossSite): void {
    columnGroupViewsEnforceCsrf();
    columnGroupViewsWithToken();

    columnGroupViewsSend($crossSite)->assertRedirect();

    expect(columnGroupStoredViews())->toBe(1);
})->with(['no fetch metadata sent' => false, 'cross-site, token alone' => true]);
