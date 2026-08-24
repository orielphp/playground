<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// ADR-0070: what a deferred region costs the first paint, measured on the real
// application rather than asserted about.
//
// This is the layer that can answer the question the feature IS. The core suite
// proves a closure did not run; this proves the QUERIES inside it did not, on a
// page whose regions do real database work, which is the only form of the claim
// an author cares about.

function deferredInertiaVersion(): string
{
    return (string) (new HandleInertiaRequests)->version(request());
}

function seedDeferredDashboard(): void
{
    $active = Project::factory()->create(['status' => 'active', 'budget' => 120000, 'is_featured' => true]);
    Project::factory()->create(['status' => 'planned', 'budget' => 64500, 'is_featured' => false]);

    Task::factory()->count(3)->create(['project_id' => $active->id, 'done' => true]);
    Task::factory()->count(2)->create(['project_id' => $active->id, 'done' => false]);
}

/**
 * @param  array<string, string>  $extra
 */
function visitDeferredDashboard(array $extra = []): TestResponse
{
    return test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => deferredInertiaVersion(),
        ...$extra,
    ])->getJson('/oriel-dashboard');
}

it('runs none of a deferred region\'s queries on the first paint', function (): void {
    seedDeferredDashboard();

    // ONE listener for the whole test, per the ADR-0039 measurement's own
    // lesson: registering it per measurement leaves the first attached for the
    // second and double-counts it.
    $statements = [];
    DB::listen(function ($query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $body = visitDeferredDashboard()->assertOk()->json();

    // The two regions' content is the ONLY thing on this page that reads
    // `is_featured` or aggregates budget by status, so these two strings are
    // fingerprints for their queries rather than proxies for them.
    $sql = implode(' | ', $statements);

    expect($sql)->not->toContain('is_featured')
        ->and($sql)->not->toContain('group by');

    // The positive control the two absences need, on the SAME render: the page
    // did run its eager queries, so "no region queries" is deferral rather than
    // a request that failed to reach the database at all.
    expect($statements)->not->toBeEmpty()
        ->and($sql)->toContain('from "projects"');

    // And the wire says why: the load-triggered region advertises its path for
    // Inertia's own client, the visible-triggered one advertises nothing, and
    // neither has a payload yet.
    expect($body['deferredProps'])->toBe(['live' => ['regions.live']])
        ->and($body['props']['regions'])->toBe([]);
});

it('runs a deferred region\'s queries on the partial that asks for them', function (): void {
    seedDeferredDashboard();

    $statements = [];
    DB::listen(function ($query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $body = visitDeferredDashboard([
        'X-Inertia-Partial-Data' => 'regions.live',
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
    ])->assertOk()->json();

    // The mirror of the suppression above, which is what makes it mean
    // something: the same fingerprint that was absent on the first paint is
    // present the moment the region is asked for.
    expect(implode(' | ', $statements))->toContain('is_featured');

    expect($body['props']['regions'])->toHaveKey('live')
        ->and($body['props']['regions'])->not->toHaveKey('breakdown');
});

it('resolves the visible-triggered region only when its own partial asks', function (): void {
    seedDeferredDashboard();

    $statements = [];
    DB::listen(function ($query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $body = visitDeferredDashboard([
        'X-Inertia-Partial-Data' => 'regions.breakdown',
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
    ])->assertOk()->json();

    expect(implode(' | ', $statements))->toContain('group by')
        ->and($body['props']['regions'])->toHaveKey('breakdown')
        ->and($body['props']['regions'])->not->toHaveKey('live');
});

it('keeps the placeholder markers on the envelope so the renderer knows what to paint', function (): void {
    seedDeferredDashboard();

    $body = visitDeferredDashboard()->assertOk()->json();

    $regions = collect(data_get($body, 'props.envelope.schema.children'))
        ->where('type', 'region')
        ->keyBy(fn (array $node): string => $node['props']['name'])
        ->all();

    expect($regions['live']['props']['deferred'])->toBe('load')
        ->and($regions['live']['props']['skeleton'])->toBe(['height' => '7rem', 'lines' => 2])
        ->and($regions['breakdown']['props']['deferred'])->toBe('visible')
        ->and($regions['breakdown']['props']['skeleton'])->toBe(['lines' => 4]);
});
