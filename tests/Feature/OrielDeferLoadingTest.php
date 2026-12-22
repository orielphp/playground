<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\SavedView;
use App\Models\Task;
use App\Models\User;
use App\Pages\OrielDeferLoadingPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Deferred loading at the request, on the real demo page. The rendered page is the same once
// everything has arrived whichever way it was built, so the claims are made about what each
// response carries and which queries it ran. The client half, which request the renderer makes and
// when, is the browser suite's.

function seedDeferLoadingDemo(): void
{
    $project = Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active', 'budget' => 120000, 'is_featured' => true]);
    Project::factory()->create(['name' => 'Renderer audit', 'status' => 'planned', 'budget' => 64500, 'is_featured' => false]);

    Task::factory()->count(2)->create(['project_id' => $project->id, 'done' => false]);
}

/**
 * @param  array<string, string>  $headers
 */
function deferLoadingVisit(array $headers = [], string $uri = '/oriel-defer-loading'): TestResponse
{
    return test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        ...$headers,
    ])->getJson($uri);
}

/**
 * @param  list<string>  $only
 * @param  list<string>  $loaded
 * @return array<string, string>
 */
function deferLoadingPartialHeaders(array $only, array $loaded): array
{
    return [
        'X-Inertia-Partial-Data' => implode(',', $only),
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
        'X-Oriel-Loaded' => implode(',', array_map(rawurlencode(...), $loaded)),
    ];
}

/**
 * @return array{0: array<string, mixed>, 1: string}
 */
function deferLoadingRun(Closure $request): array
{
    $sql = [];

    DB::listen(function ($query) use (&$sql): void {
        $sql[] = $query->sql;
    });

    $body = $request()->assertOk()->json();

    return [$body, implode("\n", $sql)];
}

/**
 * @param  array<string, mixed>  $body
 * @return array<string, mixed>
 */
function deferLoadingNode(array $body, string $type, ?string $key = null): array
{
    foreach ($body['props']['envelope']['schema']['children'] as $node) {
        if ($node['type'] === $type && ($key === null || ($node['key'] ?? null) === $key)) {
            return $node;
        }
    }

    throw new RuntimeException("No {$type} node.");
}

it('paints the first response with every deferred node withheld and runs none of their queries', function (): void {
    seedDeferLoadingDemo();

    [$body, $sql] = deferLoadingRun(fn () => deferLoadingVisit());

    // The fingerprint first, because it is the mutation seam: neither table's from-clause reached
    // the database.
    expect($sql)->not->toContain('from "projects"')
        ->and($sql)->not->toContain('from "tasks"');

    $table = deferLoadingNode($body, 'table')['props'];

    expect($table['withheld'])->toBe('load')
        ->and($table)->not->toHaveKeys(['rows', 'pagination'])
        ->and($table['heading'])->toBe('Projects')
        ->and($body['props']['regions']['feed'][0]['props']['withheld'])->toBe('load')
        ->and($body['props']['regions']['feed'][0]['props'])->not->toHaveKey('pollingInterval')
        ->and(deferLoadingNode($body, 'section', 'portfolio-totals')['props']['withheld'])->toBe('visible')
        ->and(deferLoadingNode($body, 'section', 'portfolio-totals'))->not->toHaveKey('children')
        ->and(deferLoadingNode($body, 'tabs')['children'][1]['props']['withheld'])->toBe('visible');
});

it('fills the table on the follow-up that names it, and only the table', function (): void {
    seedDeferLoadingDemo();

    [$body, $sql] = deferLoadingRun(fn () => deferLoadingVisit(deferLoadingPartialHeaders(['envelope'], ['projects'])));

    $table = deferLoadingNode($body, 'table')['props'];

    // The positive control for the fingerprint above.
    expect($sql)->toContain('from "projects"')
        ->and($table)->not->toHaveKey('withheld')
        ->and(array_column($table['rows'], 'name'))->toContain('Wire protocol v2')
        ->and($table['pagination']['total'])->toBe(2)
        ->and(deferLoadingNode($body, 'section', 'portfolio-totals')['props']['withheld'])->toBe('visible')
        // Scoped: the envelope partial never touched the eager region.
        ->and($body['props'])->not->toHaveKey('regions');
});

it('fills a section on the follow-up its observer sends, alongside what is already loaded', function (): void {
    seedDeferLoadingDemo();

    [$body] = deferLoadingRun(fn () => deferLoadingVisit(deferLoadingPartialHeaders(['envelope'], ['projects', 'portfolio-totals'])));

    $section = deferLoadingNode($body, 'section', 'portfolio-totals');
    $stats = $section['children'][0]['children'];

    expect($section['props'])->not->toHaveKey('withheld')
        ->and(deferLoadingNode($body, 'table')['props']['rows'])->toHaveCount(2)
        ->and(array_column(array_column($stats, 'props'), 'value'))->toBe([2, 1, 2]);
});

it('fills the region\'s deferred table on that region\'s own follow-up, and starts its poll', function (): void {
    seedDeferLoadingDemo();

    [$body] = deferLoadingRun(fn () => deferLoadingVisit(deferLoadingPartialHeaders(['regions.feed'], ['feed'])));

    $feed = $body['props']['regions']['feed'][0]['props'];

    expect($feed)->not->toHaveKey('withheld')
        ->and($feed['rows'])->toHaveCount(2)
        ->and($feed['pollingInterval'])->toBe(5000)
        ->and($body['props'])->not->toHaveKey('envelope');
});

it('re-evaluates a reactive form without withholding what the renderer says is loaded', function (): void {
    // The reactive POST is a partial of this page, so the loaded set rides it
    // exactly as it rides a sort.
    seedDeferLoadingDemo();

    $body = test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        ...deferLoadingPartialHeaders(['envelope'], ['projects']),
    ])->postJson('/oriel-defer-loading/_oriel/reactive', [
        '_oriel_reactive' => ['state' => ['scope' => 'featured'], 'updated' => 'scope', 'form' => '/oriel-defer-loading'],
    ])->assertOk()->json();

    $form = deferLoadingNode($body, 'form');

    expect(deferLoadingNode($body, 'table')['props']['rows'])->toHaveCount(2)
        ->and(array_column(array_column($form['children'], 'props'), 'name'))->toContain('reason');
});

it('re-evaluates against the page\'s own table state when the renderer carries the query (ADR-0099 review, finding 6)', function (): void {
    // The property a reader sees is the order, not the count. The renderer posts to the endpoint
    // with the page's query; without it (the positive control below) the table comes back at its
    // default order.
    seedDeferLoadingDemo();

    $post = fn (string $uri): array => test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        ...deferLoadingPartialHeaders(['envelope'], ['projects']),
    ])->postJson($uri, [
        '_oriel_reactive' => ['state' => ['scope' => 'featured'], 'updated' => 'scope', 'form' => '/oriel-defer-loading'],
    ])->assertOk()->json();

    $sorted = array_column(deferLoadingNode($post('/oriel-defer-loading/_oriel/reactive?sort=budget'), 'table')['props']['rows'], 'name');
    $bare = array_column(deferLoadingNode($post('/oriel-defer-loading/_oriel/reactive'), 'table')['props']['rows'], 'name');

    expect($sorted)->toBe(['Renderer audit', 'Wire protocol v2'])
        ->and($bare)->not->toBe($sorted);
});

it('stores a saved view under its own table key and scopes the unique label to it', function (): void {
    $reader = User::factory()->create();

    $this->actingAs($reader)->post('/oriel-defer-loading/views', ['label' => 'Mine'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($reader)->post('/oriel-defer-loading/views', ['label' => 'Mine'])->assertSessionHasErrors('label');

    expect(SavedView::query()->where('table_key', OrielDeferLoadingPage::VIEWS_TABLE_KEY)->count())->toBe(1)
        ->and(SavedView::query()->where('table_key', 'members')->count())->toBe(0);
});

it('counts a layout tab\'s lazy badge only on the follow-up naming it', function (): void {
    seedDeferLoadingDemo();

    $tab = fn (array $body): array => deferLoadingNode($body, 'tabs')['children'][2]['props'];

    [$first] = deferLoadingRun(fn () => deferLoadingVisit());

    expect($tab($first))->not->toHaveKey('badge')
        ->and($tab($first)['badgeWithheld'])->toBeTrue();

    $key = deferLoadingNode($first, 'tabs')['children'][2]['key'];
    [$follow] = deferLoadingRun(fn () => deferLoadingVisit(deferLoadingPartialHeaders(['envelope'], ['badge:'.$key])));

    expect($tab($follow)['badge'])->toBe(['label' => '2']);
});
