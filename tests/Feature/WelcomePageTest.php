<?php

use App\Models\HR\Employee;
use App\Models\HR\Expense;
use App\Models\Shop\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Composer\InstalledVersions;
use Database\Seeders\BlogSeeder;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Every node under the one keyed `$key`, the node first, depth first.
 *
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function welcomeNodes(array $node): array
{
    $nodes = [$node];

    foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
        foreach ($children as $child) {
            $nodes = [...$nodes, ...welcomeNodes($child)];
        }
    }

    return $nodes;
}

/** @return array<string, mixed> the node keyed `$key` in the welcome page's tree */
function welcomeNode(string $key): array
{
    $schema = test()->get('/')->assertOk()->viewData('page')['props']['envelope']['schema'];

    return collect(welcomeNodes($schema))->firstOrFail(fn (array $node): bool => ($node['key'] ?? null) === $key);
}

/** @return array<string, list<array{label: string, url: string}>> each category's heading to its feature links */
function welcomeCategories(): array
{
    $overview = welcomeNode('features-overview');

    return collect(welcomeNodes($overview))
        ->filter(fn (array $node): bool => $node['type'] === 'section' && ($node['key'] ?? null) !== 'features-overview')
        ->mapWithKeys(fn (array $section): array => [$section['props']['heading'] => collect(welcomeNodes($section))
            ->filter(fn (array $node): bool => $node['type'] === 'action')
            ->map(fn (array $action): array => ['label' => $action['props']['label'], 'url' => $action['props']['url']])
            ->values()->all()])
        ->all();
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00:00'));
    Storage::fake('public');
    $this->seed([ShopSeeder::class, HrSeeder::class, HrProjectsSeeder::class, BlogSeeder::class]);
});

it('lists the demo\'s 61 features in its 7 categories, in its order, and counts them in the header', function () {
    $categories = welcomeCategories();

    expect(array_map('count', $categories))->toBe([
        'Tables & Columns' => 13, 'Forms' => 11, 'Filters' => 5, 'Table Actions' => 13, 'Infolists' => 3, 'Page & Header Actions' => 6, 'Navigation & Pages' => 10,
    ])
        ->and(collect(welcomeNodes(welcomeNode('features-overview')))->firstWhere('type', 'badge')['children'][0]['props']['content'])->toBe('61 features')
        ->and(collect($categories)->flatten(1)->pluck('label')->duplicates()->all())->toBe([]);
});

it('links every feature to a page here that answers, a record link to a seeded record', function () {
    $urls = collect(welcomeCategories())->flatten(1)->pluck('url')->unique()->values();

    foreach ($urls as $url) {
        expect(str_starts_with($url, url('/')))->toBeTrue($url);
        $this->get($url)->assertOk();
    }

    expect($urls->filter(fn (string $url): bool => preg_match('#/\d+(/edit)?$#', $url) === 1)->values()->all())->toEqualCanonicalizing([
        url('/shop/orders/1/edit'), url('/projects/1/edit'), url('/blog/posts/1/edit'), url('/shop/products/1/edit'), url('/hr/employees/1/edit'),
        url('/hr/expenses/1/edit'), url('/blog/posts/1'), url('/hr/expenses/1'), url('/blog/posts/'.BlogSeeder::DRAFT_POST), url('/hr/expenses/'.Expense::query()->where('status', 'submitted')->orderBy('id')->value('id')),
    ]);
});

it('draws the welcome heading with no breadcrumb, a card for the guest and one for Oriel with its version and links', function () {
    $page = $this->get('/')->assertOk()->viewData('page');
    $information = welcomeNodes(welcomeNode('information'));

    expect($page['props']['title'])->toBe('Welcome')
        ->and($page['props']['orielBreadcrumbs'])->toBe([])
        ->and(collect(welcomeNodes($page['props']['envelope']['schema']))->firstWhere('type', 'heading')['props']['content'])->toBe('Welcome to the Oriel Playground!')
        ->and(collect(welcomeNodes(welcomeNode('account')))->where('type', 'text')->pluck('props.content')->all())->toBe(['Guest'])
        ->and(collect($information)->where('type', 'text')->pluck('props.content')->all())->toBe([InstalledVersions::getPrettyVersion('oriel/oriel')])
        ->and(collect($information)->where('type', 'action')->map(fn (array $action): array => [$action['props']['label'], $action['props']['url']])->values()->all())->toBe([
            ['Documentation', 'https://github.com/orielphp/oriel/blob/main/docs/README.md'],
            ['GitHub', 'https://github.com/orielphp/oriel'],
        ]);
});

it('leaves out the features whose list the reader may not open', function () {
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && in_array($arguments[0] ?? null, [Order::class, Employee::class], true) ? false : null);

    $categories = welcomeCategories();

    expect(array_map('count', $categories))->toBe([
        'Tables & Columns' => 7, 'Forms' => 6, 'Filters' => 2, 'Table Actions' => 8, 'Infolists' => 3, 'Page & Header Actions' => 4, 'Navigation & Pages' => 5,
    ])
        ->and(collect($categories)->flatten(1)->pluck('url')->filter(fn (string $url): bool => str_contains($url, '/shop/orders') || str_contains($url, '/hr/employees'))->all())->toBe([]);
});

it('is the first item in the sidebar, under the demo\'s home icon', function () {
    $items = shopProps('/')['orielNavigation']['groups'][0]['items'];

    expect($items[0])->toMatchArray(['label' => 'Welcome', 'url' => '/', 'icon' => 'house']);
});
