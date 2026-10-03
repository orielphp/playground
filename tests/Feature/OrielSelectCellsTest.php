<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Testing\TestResponse;

// The SelectColumn tail on its demo page, at the HTTP layer: the wire each member puts on the
// table, and the app-owned edit and options routes refusing what the cell would not offer.

/** @return array<string, mixed> */
function selectCellsTable(): array
{
    $tree = test()->get('/oriel-select-cells', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request())])
        ->assertOk()->json('props.envelope.schema');
    $find = function (array $node) use (&$find): ?array {
        if (($node['type'] ?? null) === 'table') {
            return $node;
        }

        foreach ($node['children'] ?? [] as $child) {
            if (($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };

    return $find($tree)['props'];
}

/** @return array{ada: User, grace: User, mallory: User, funded: Project, unfunded: Project} */
function seedSelectCells(): array
{
    $ada = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    $grace = User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
    $mallory = User::factory()->unverified()->create(['name' => 'Mallory Unverified', 'email' => 'mallory@example.com']);

    $funded = Project::factory()->create(['name' => 'Funded', 'status' => 'active', 'budget' => 1000, 'owner_id' => $ada->id, 'reviewer_id' => $grace->id, 'colour' => '#2563eb']);
    $unfunded = Project::factory()->create(['name' => 'Unfunded', 'status' => 'planned', 'budget' => null, 'owner_id' => null, 'reviewer_id' => null, 'colour' => '#ffffff']);

    return compact('ada', 'grace', 'mallory', 'funded', 'unfunded');
}

/** @param  array<string, mixed>  $props */
function selectCellsColumn(array $props, string $key): array
{
    return collect($props['columns'])->firstWhere('key', $key);
}

it('puts each member on the wire only where the column declares it', function (): void {
    ['ada' => $ada, 'grace' => $grace] = seedSelectCells();

    $props = selectCellsTable();

    expect(selectCellsColumn($props, 'colour'))->toMatchArray(['native' => true])
        ->and(selectCellsColumn($props, 'status'))->not->toHaveKey('native')
        ->and(selectCellsColumn($props, 'owner_id'))->toMatchArray([
            'optionsUrl' => '/oriel-select-cells/owner-options',
            'searchableOptions' => true,
            'position' => 'top',
            'optionsLimit' => 3,
            'optionsLoadingMessage' => 'Fetching people…',
            'optionsSearchingMessage' => 'Looking for people…',
            'noOptionsMessage' => 'Nobody can own a project yet',
            'noOptionsSearchResultsMessage' => 'Nobody by that name',
        ])
        ->and(selectCellsColumn($props, 'owner_id'))->not->toHaveKeys(['options', 'optionsPerRecord'])
        ->and(selectCellsColumn($props, 'reviewer_id'))->toMatchArray(['wrapOptionLabels' => false])
        ->and(selectCellsColumn($props, 'reviewer_id')['options'])->toContain(['value' => $grace->id, 'label' => 'Grace Hopper <grace@example.com>'])
        // The author's hidden() column is never drawn.
        ->and(collect($props['columns'])->pluck('key')->all())->not->toContain('code');

    $rows = collect($props['rows'])->keyBy('name');

    // The unfunded row offers Done disabled; the funded one offers it plainly.
    expect($rows['Unfunded']['status']['options'])->toContain(['value' => 'done', 'label' => 'Done', 'disabled' => true])
        ->and($rows['Funded']['status']['options'])->toContain(['value' => 'done', 'label' => 'Done'])
        // The lazy owner cell names its value from the eager-loaded relation, with nothing fetched.
        ->and($rows['Funded']['owner_id'])->toBe(['value' => $ada->id, 'selectedOptions' => [['value' => $ada->id, 'label' => 'Ada Lovelace']]])
        ->and($rows['Unfunded']['owner_id'])->toBe(['value' => null]);
});

it('refuses a disabled option on write, and writes the enabled one beside it', function (): void {
    ['funded' => $funded, 'unfunded' => $unfunded] = seedSelectCells();

    $this->patchJson("/oriel-select-cells/{$unfunded->id}/cell", ['key' => (string) $unfunded->id, 'column' => 'status', 'value' => 'done'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('status');

    expect($unfunded->fresh()->status)->toBe('planned');

    $this->patchJson("/oriel-select-cells/{$funded->id}/cell", ['key' => (string) $funded->id, 'column' => 'status', 'value' => 'done'])
        ->assertOk();

    expect($funded->fresh()->status)->toBe('done');
});

it('refuses a value outside the declared options', function (): void {
    ['funded' => $funded] = seedSelectCells();

    $this->patchJson("/oriel-select-cells/{$funded->id}/cell", ['key' => (string) $funded->id, 'column' => 'colour', 'value' => '#000000'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('colour');

    $this->patchJson("/oriel-select-cells/{$funded->id}/cell", ['key' => (string) $funded->id, 'column' => 'colour', 'value' => '#16a34a'])
        ->assertOk();

    expect($funded->fresh()->colour)->toBe('#16a34a');
});

it('refuses a foreign key outside the relationship scope, real record or not, and writes one inside it', function (): void {
    ['funded' => $funded, 'grace' => $grace, 'mallory' => $mallory] = seedSelectCells();

    foreach ([$mallory->id, 999_999] as $forged) {
        $this->patchJson("/oriel-select-cells/{$funded->id}/cell", ['key' => (string) $funded->id, 'column' => 'owner_id', 'value' => $forged])
            ->assertStatus(422)
            ->assertJsonValidationErrors('owner_id');
    }

    $response = $this->patchJson("/oriel-select-cells/{$funded->id}/cell", ['key' => (string) $funded->id, 'column' => 'owner_id', 'value' => (string) $grace->id])
        ->assertOk();

    expect($funded->fresh()->owner_id)->toBe($grace->id)
        ->and($response->json('cell'))->toBe(['value' => $grace->id, 'selectedOptions' => [['value' => $grace->id, 'label' => 'Grace Hopper']]]);
});

it('serves the owner options from the scoped relationship, searched and capped', function (): void {
    ['ada' => $ada, 'grace' => $grace] = seedSelectCells();
    User::factory()->create(['name' => 'Katherine Johnson']);
    User::factory()->create(['name' => 'Zora Neale']);

    $all = $this->getJson('/oriel-select-cells/owner-options?search=')->assertOk()->json();

    // Capped at the declared three, ordered by name, and never the unverified record.
    expect($all)->toHaveCount(3)
        ->and(array_column($all, 'label'))->toBe(['Ada Lovelace', 'Grace Hopper', 'Katherine Johnson']);

    expect($this->getJson('/oriel-select-cells/owner-options?search=grac')->json())->toBe([['value' => $grace->id, 'label' => 'Grace Hopper']])
        ->and($this->getJson('/oriel-select-cells/owner-options?search=mallory')->json())->toBe([])
        ->and($this->getJson('/oriel-select-cells/owner-options?search=%25')->json())->toBe([]);
});

it('refuses an edit to a column its author hid, as it refuses an undeclared one', function (): void {
    ['funded' => $funded] = seedSelectCells();
    $code = $funded->code;

    $this->patchJson("/oriel-select-cells/{$funded->id}/cell", ['key' => (string) $funded->id, 'column' => 'code', 'value' => 'ZZ-999'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('column');

    $this->patchJson("/oriel-select-cells/{$funded->id}/cell", ['key' => (string) $funded->id, 'column' => 'nope', 'value' => 'x'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('column');

    expect($funded->fresh()->code)->toBe($code);
});

/**
 * The select cell's write route is a second controller with ProjectCellController's shape, on its
 * own route, so it gets its own pair. Both Pest layers run inside Laravel's CSRF exemption
 * (PreventRequestForgery::runningUnitTests()), so each test re-enables the middleware for one
 * request, and the cross-site pair sends Sec-Fetch-Site: cross-site so that header cannot admit
 * the call and the token alone decides. This proves the route's requirement, not the renderer's
 * compliance. The two controllers are not merged: they read different tables and this one re-reads
 * the row with its relations, and the check lives in the route's middleware, not a handler, so a
 * shared handler would leave this proof just as necessary.
 */
function selectCellsEnforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

function selectCellsWithToken(): void
{
    test()->startSession();

    $encrypter = app('encrypter');
    $cookieValue = CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token();

    test()->withHeader('X-XSRF-TOKEN', $encrypter->encrypt($cookieValue, false));
}

function selectCellsPatch(Project $project, bool $crossSite = false): TestResponse
{
    $request = $crossSite ? test()->withHeader('Sec-Fetch-Site', 'cross-site') : test();

    return $request->patchJson("/oriel-select-cells/{$project->id}/cell", ['key' => (string) $project->id, 'column' => 'status', 'value' => 'done']);
}

it('refuses a select cell write that carries no CSRF token, once the middleware is really running', function (): void {
    selectCellsEnforceCsrf();
    ['funded' => $funded] = seedSelectCells();

    selectCellsPatch($funded)->assertStatus(419);

    expect($funded->fresh()->status)->toBe('active');
});

it('accepts the same select cell write when it carries the token the renderer sends', function (): void {
    selectCellsEnforceCsrf();
    ['funded' => $funded] = seedSelectCells();
    selectCellsWithToken();

    selectCellsPatch($funded)->assertOk();

    expect($funded->fresh()->status)->toBe('done');
});

it('refuses a tokenless select cell write whose origin cannot satisfy the Sec-Fetch-Site short-circuit', function (): void {
    selectCellsEnforceCsrf();
    ['funded' => $funded] = seedSelectCells();

    selectCellsPatch($funded, crossSite: true)->assertStatus(419);

    expect($funded->fresh()->status)->toBe('active');
});

it('accepts the token on its own merits with the Sec-Fetch-Site short-circuit out of the way', function (): void {
    selectCellsEnforceCsrf();
    ['funded' => $funded] = seedSelectCells();
    selectCellsWithToken();

    selectCellsPatch($funded, crossSite: true)->assertOk();

    expect($funded->fresh()->status)->toBe('done');
});
