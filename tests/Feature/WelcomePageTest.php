<?php

use App\Models\Blog\Post;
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
    return collect(welcomeNode('feature-categories')['props']['categories'])
        ->mapWithKeys(fn (array $category): array => [$category['name'] => array_map(fn (array $feature): array => ['label' => $feature['name'], 'url' => $feature['url']], $category['features'])])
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

it('links each feature to the page or record that shows it', function () {
    $links = collect(welcomeCategories())->flatten(1)->mapWithKeys(fn (array $feature): array => [$feature['label'] => parse_url($feature['url'], PHP_URL_PATH)])->all();
    $draft = BlogSeeder::DRAFT_POST;
    $submitted = Expense::query()->where('status', 'submitted')->orderBy('id')->value('id');

    expect($links)->toBe([
        'Searchable & sortable' => '/shop/products', 'Responsive mobile tables' => '/shop/customers', 'Image columns' => '/shop/products', 'USD money formatting' => '/shop/orders',
        'Column summarizers' => '/shop/orders', 'Inline editing' => '/hr/leave-requests', 'Table grouping' => '/shop/orders', 'Toggleable columns' => '/hr/employees',
        'Color columns' => '/hr/employees', 'Column layouts' => '/blog/authors', 'Drag-and-drop reordering' => '/shop/brands', 'Truncated text tooltips' => '/tasks', 'Copyable columns' => '/shop/orders',
        'Wizard' => '/shop/orders/create', 'Repeater' => '/shop/orders/1/edit', 'Builder blocks' => '/projects/1/edit', 'Rich editor' => '/blog/posts/1/edit', 'Media uploads' => '/shop/products/1/edit',
        'Color picker' => '/hr/departments', 'Inline create' => '/shop/orders/create', 'Conditional fields' => '/hr/employees/1/edit', 'Tags input' => '/blog/posts/1/edit',
        'Reactive fields' => '/hr/expenses/1/edit', 'Form tabs' => '/hr/employees/1/edit',
        'Query builder' => '/shop/products', 'Select filters' => '/hr/employees', 'Ternary filter' => '/hr/employees', 'Trashed filter' => '/shop/orders', 'Filters above content' => '/shop/products',
        'Action groups' => '/shop/products', 'Slide-over modals' => '/shop/orders', 'Modal forms' => '/shop/customers', 'Modal icon & color' => '/shop/products', 'Custom confirmation' => '/projects',
        'URL actions' => '/shop/brands', 'Tooltips' => '/shop/brands', 'Dynamic state' => '/hr/employees', 'Lifecycle hooks' => '/hr/expenses', 'Infolist modals' => '/hr/employees',
        'Bulk actions' => '/shop/products', 'Conditional logic' => '/shop/orders', 'Extra modal footer actions' => '/shop/orders',
        'Rich text entries' => '/blog/posts/1', 'Media entries' => '/blog/posts/1', 'Repeatable entries' => '/hr/expenses/1',
        'Replicate action' => '/shop/orders/1/edit', 'Keyboard shortcuts' => "/blog/posts/{$draft}", 'Export action' => '/blog/authors', 'Import action' => '/blog/categories',
        'Badge on action' => '/hr/employees', 'Status workflow' => "/hr/expenses/{$submitted}",
        'Navigation badges' => '/shop/orders', 'Sub-navigation' => '/blog/posts/1', 'Page tabs' => '/hr/employees', 'Deferred tab badges' => '/shop/orders', 'Dashboard widgets' => '/shop',
        'Manage records' => '/blog/authors', 'Relation managers' => '/shop/products/1/edit', 'Soft deletes' => '/shop/orders', 'Global search' => '/shop/products', 'Manage related records' => '/blog/posts/1/comments',
    ])
        ->and(Post::query()->findOrFail($draft)->published_at)->toBeNull()
        ->and($submitted)->not->toBeNull();
});

it('hands the demo\'s category cards to the application\'s own component, each with its icon and colour and each feature its row\'s text', function () {
    $overview = welcomeNode('features-overview');
    $cards = welcomeNode('feature-categories');

    expect($overview['children'])->toHaveCount(1)
        ->and($overview['children'][0]['type'])->toBe('playground:feature-categories')
        ->and(collect($cards['props']['categories'])->map(fn (array $category): array => [$category['name'], $category['icon'], $category['color']])->all())->toBe([
            ['Tables & Columns', 'table', 'blue'], ['Forms', 'square-pen', 'emerald'], ['Filters', 'funnel', 'violet'], ['Table Actions', 'zap', 'amber'],
            ['Infolists', 'eye', 'cyan'], ['Page & Header Actions', 'layers', 'rose'], ['Navigation & Pages', 'layout-grid', 'gray'],
        ])
        ->and($cards['props']['categories'][0]['features'][0])->toBe([
            'name' => 'Searchable & sortable', 'description' => 'Search the list and sort it from the column headers', 'url' => url('/shop/products'), 'resource' => 'Products',
        ]);
});

it('greets the guest with Sign in, and a signed in reader with the initials avatar, the name and Sign out', function () {
    $actions = fn (): array => collect(welcomeNodes(welcomeNode('account')))->where('type', 'action')->map(fn (array $action): array => [$action['props']['label'], $action['props']['url'] ?? $action['props']['action']])->values()->all();
    $avatars = fn (): array => collect(welcomeNodes(welcomeNode('account')))->where('type', 'playground:avatar')->pluck('props.name')->all();

    expect($actions())->toBe([['Sign in', '/login']])
        ->and($avatars())->toBe([]);

    $this->actingAs(User::factory()->create(['name' => 'Ada Lovelace']));

    expect(collect(welcomeNodes(welcomeNode('account')))->where('type', 'text')->pluck('props.content')->all())->toBe(['Ada Lovelace'])
        ->and(collect(welcomeNodes(welcomeNode('account')))->where('type', 'heading')->pluck('props.content')->all())->toBe(['Welcome'])
        ->and($avatars())->toBe(['Ada Lovelace'])
        ->and($actions())->toBe([['Sign out', '/logout']]);

    $this->post('/logout')->assertRedirect();
    $this->assertGuest();
});

it('draws the welcome heading with no breadcrumb, a card for the guest and one for Oriel with its version and links', function () {
    $page = $this->get('/')->assertOk()->viewData('page');
    $information = welcomeNodes(welcomeNode('information'));

    expect($page['props']['title'])->toBe('Welcome')
        ->and($page['props']['orielBreadcrumbs'])->toBe([])
        ->and(collect(welcomeNodes($page['props']['envelope']['schema']))->firstWhere('type', 'heading')['props']['content'])->toBe('Welcome to the Oriel Playground!')
        ->and(collect(welcomeNodes(welcomeNode('account')))->where('type', 'text')->pluck('props.content')->all())->toBe(['Guest'])
        ->and(collect($information)->where('type', 'text')->pluck('props.content')->all())->toBe([InstalledVersions::getPrettyVersion('oriel/oriel')])
        ->and(collect($information)->where('type', 'action')->map(fn (array $action): array => [$action['props']['label'], $action['props']['url'], $action['props']['icon']])->values()->all())->toBe([
            ['Documentation', 'https://github.com/orielphp/oriel/blob/main/docs/README.md', 'book-open'],
            ['GitHub', 'https://github.com/orielphp/oriel', 'github'],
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
