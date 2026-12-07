<?php

use App\Models\Blog\PostCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Imports\Models\Import;
use Oriel\Oriel\Page;

// The blog categories resource at the envelope layer: a manage records list whose create, view,
// edit and row writes are modals posting to the list's own routes, with its import.

/** @return array<string, mixed> The categories table's props. */
function blogCategoriesTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/blog/categories'.$query)['envelope']['schema'], 'table')['props'];
}

it('lists the demo\'s columns by name, a row opening View, with Import before New post category and no breadcrumbs', function () {
    PostCategory::factory()->create(['name' => 'Frontend', 'slug' => 'frontend', 'is_visible' => true]);
    PostCategory::factory()->create(['name' => 'Backend', 'slug' => 'backend', 'is_visible' => false]);

    $table = blogCategoriesTable();

    expect(array_column($table['columns'], 'key'))->toBe(['name', 'slug', 'is_visible', 'updated_at'])
        ->and(array_column($table['columns'], 'label'))->toBe(['Name', 'Slug', 'Visibility', 'Last modified at'])
        ->and(collect($table['columns'])->firstWhere('key', 'slug')['copyable'] ?? null)->toBeTrue()
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => (bool) ($column['toggledHiddenByDefault'] ?? false)), 'key'))->toBe(['updated_at'])
        ->and(array_column($table['rows'], 'name'))->toBe(['Backend', 'Frontend'])
        ->and(array_column($table['rows'], '_recordAction'))->toBe(['view', 'view'])
        ->and(hrLabels(shopHeaderActions('/blog/categories')))->toBe(['Import post categories', 'New post category'])
        ->and(shopProps('/blog/categories')['orielBreadcrumbs'])->toBe([]);
});

it('draws the row menu with Show or Hide category following the record, View, Edit and Delete, and Delete selected', function () {
    PostCategory::factory()->create(['name' => 'Backend', 'is_visible' => false]);
    PostCategory::factory()->create(['name' => 'Frontend', 'is_visible' => true]);

    $table = blogCategoriesTable();
    $menu = $table['recordActions'][0]['children'];

    expect(array_column($menu, 'key'))->toBe(['toggle_visibility', 'view', 'edit', 'delete'])
        ->and(array_map(fn (array $item): ?string => $item['props']['icon'] ?? null, array_slice($menu, 1)))->toBe(['eye', 'square-pen', 'trash-2'])
        ->and(array_map(fn (array $row): array => $row['_actionProps']['toggle_visibility'], $table['rows']))->toBe([
            ['label' => 'Show category', 'icon' => 'eye'],
            ['label' => 'Hide category', 'icon' => 'eye-off'],
        ])
        ->and($menu[0]['props']['confirm'] ?? false)->toBeFalse()
        ->and(array_map(fn (array $props): string => $props['modal']['heading'], array_intersect_key($table['rows'][1]['_actionProps'], array_flip(['view', 'edit', 'delete']))))
        ->toBe(['view' => 'View Frontend', 'edit' => 'Edit Frontend', 'delete' => 'Delete Frontend'])
        ->and(hrLabels($table['toolbarActions']))->toBe(['Delete selected']);
});

it('shows a category in its View modal with inline labels and the demo\'s placeholder', function () {
    $category = PostCategory::factory()->create(['name' => 'Frontend', 'slug' => 'frontend', 'description' => null]);

    $answer = $this->post('/blog/categories/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'view', Page::REACTIVE_RECORD_KEY => (string) $category->id, Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
    $entries = collect(findFirstNodeOfType($answer, 'infolist')['children'])->keyBy(fn (array $entry): string => $entry['props']['label']);

    expect($entries->keys()->all())->toBe(['Name', 'Slug', 'Description', 'Visibility', 'Last modified at'])
        ->and($entries->every(fn (array $entry): bool => ($entry['props']['inlineLabel'] ?? false) === true))->toBeTrue()
        ->and($entries['Slug']['props'])->toMatchArray(['copyable' => true, 'value' => 'frontend'])
        ->and($entries['Description']['props']['placeholder'])->toBe('No description');
});

it('heads the list with New post category, whose modal draws the demo\'s form, and fills the slug from the name on create', function () {
    $create = shopHeaderActions('/blog/categories')[1];
    $answer = $this->post('/blog/categories/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => ['name' => 'Dev Ops', 'slug' => null], 'updated' => 'name', 'action' => 'create'],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(shopFieldNames($create))->toBe(['name', 'slug', 'description', 'is_visible'])
        ->and($create['props']['modal'])->toMatchArray(['heading' => 'Create Post Category', 'width' => '4xl', 'submitLabel' => 'Create'])
        ->and(findFirstNodeNamed($create, 'toggle', 'is_visible')['props']['default'])->toBeTrue()
        ->and(findFirstNodeNamed($answer, 'text-input', 'slug')['props']['default'])->toBe('dev-ops');
});

it('creates, edits, toggles and deletes a category, refusing a taken slug', function () {
    $taken = PostCategory::factory()->create(['slug' => 'taken']);
    $valid = ['name' => 'Testing', 'slug' => 'testing', 'description' => '<p>Tests.</p>', 'is_visible' => true];

    $this->post('/blog/categories/_oriel/call/create', [...$valid, 'slug' => 'taken'])->assertSessionHasErrors('slug');
    $this->post('/blog/categories/_oriel/call/create', [...$valid, 'slug' => ''])->assertSessionHasErrors('slug');
    $this->post('/blog/categories/_oriel/call/create', $valid)->assertSessionHasNoErrors()->assertRedirect();
    $category = PostCategory::query()->where('slug', 'testing')->sole();

    expect(actionModalFill('/blog/categories', 'edit', $category))->toMatchArray(['name' => 'Testing', 'slug' => 'testing', 'description' => '<p>Tests.</p>', 'is_visible' => 1]);
    $this->post("/blog/categories/_oriel/call/edit/{$category->id}", [...$valid, 'name' => 'QA'])->assertSessionHasNoErrors()->assertSessionHas('oriel::notifications');
    // The demo's toggle sends no notification, where the edit beside it says Saved.
    $this->post("/blog/categories/_oriel/call/toggle_visibility/{$category->id}")->assertRedirect()->assertSessionMissing('oriel::notifications');

    expect($category->fresh()->only(['name', 'slug', 'is_visible']))->toBe(['name' => 'QA', 'slug' => 'testing', 'is_visible' => false]);

    $this->post("/blog/categories/_oriel/call/delete/{$category->id}")->assertRedirect();
    $this->post('/blog/categories/_oriel/call/deleteBulk?bulk=1', ['mode' => 'all'])->assertRedirect();

    expect(PostCategory::query()->count())->toBe(0)
        ->and($taken->exists)->toBeTrue();
});

it('imports categories, updating by slug, with the demo\'s completion body', function () {
    Storage::fake('local');
    User::factory()->create(['email' => 'ada@example.com']);
    PostCategory::factory()->create(['name' => 'Old', 'slug' => 'frontend', 'is_visible' => false]);

    $this->get('/blog/categories?as=ada@example.com')->assertOk();

    $csv = "name,slug,description,is_visible,seo_title,seo_description\nFrontend,frontend,,yes,,\nBackend,backend,Servers,no,,\nBad,,,yes,,\n";
    $file = $this->post(route('blog-categories.import-upload', ['action' => 'import']), ['file' => UploadedFile::fake()->createWithContent('categories.csv', $csv)])->assertOk()->json('value');

    $this->post(route('blog-categories.import', ['action' => 'import']), ['file' => $file])->assertRedirect();

    $import = Import::query()->sole();

    expect(PostCategory::query()->orderBy('slug')->get(['name', 'slug', 'is_visible'])->toArray())->toBe([
        ['name' => 'Backend', 'slug' => 'backend', 'is_visible' => false],
        ['name' => 'Frontend', 'slug' => 'frontend', 'is_visible' => true],
    ])
        ->and($import->getImporter([], [])::getCompletedNotificationBody($import))->toBe('Your blog category import has completed and 2 rows imported. 1 row failed to import.')
        ->and($this->get(route('blog-categories.import-example', ['action' => 'import']))->assertOk()->streamedContent())->toContain('name,slug,description,is_visible,seo_title,seo_description');
});

it('finds a category in global search, linking to the list with its View modal open', function () {
    $category = PostCategory::factory()->create(['name' => 'Frontend craft']);

    $results = collect($this->getJson('/oriel/search?search=craft')->assertOk()->json('groups'))->firstWhere('label', 'Post Categories')['results'];
    $mounted = blogCategoriesTable("?tableAction=view&tableActionRecord={$category->id}")['mountedRecordAction'];

    expect($results)->toBe([['title' => 'Frontend craft', 'url' => "/blog/categories?tableAction=view&tableActionRecord={$category->id}"]])
        ->and($mounted['action'])->toBe('view')
        ->and($mounted['row']['name'])->toBe('Frontend craft');
});

// D35: a row's View modal draws an entry whose action runs a closure. The modal's answer carries the call route with the row's key still to fill, and the call answers for the row whose key it is given.
it('answers the name entry\'s action in a row\'s View modal for the row whose key it is posted with', function () {
    $first = PostCategory::factory()->create(['name' => 'Backend', 'slug' => 'backend']);
    $second = PostCategory::factory()->create(['name' => 'Frontend', 'slug' => 'frontend']);

    $answer = $this->post('/blog/categories/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'view', Page::REACTIVE_RECORD_KEY => (string) $second->id, Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
    $entry = collect(findFirstNodeOfType($answer, 'infolist')['children'])->first(fn (array $entry): bool => $entry['props']['label'] === 'Name');
    $address = $entry['props']['action']['props']['action'];

    expect($entry['props']['action']['props']['label'])->toBe('Review')
        ->and($address)->toBe('/blog/categories/_oriel/call/review-category/{key}');

    foreach ([$second, $first] as $category) {
        $this->from('/blog/categories')->post(str_replace('{key}', (string) $category->id, $address))->assertRedirect('/blog/categories');

        $this->get('/blog/categories')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('oriel.notifications', 1)
            ->where('oriel.notifications.0.title', "Reviewed the category {$category->name}")
            ->where('oriel.notifications.0.status', 'success'));
    }
});
