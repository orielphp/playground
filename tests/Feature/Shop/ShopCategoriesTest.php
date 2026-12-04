<?php

use App\Models\Shop\Brand;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Imports\Models\Import;

// The Shop categories resource at the envelope layer, with its import and its products manager.

it('lists the demo\'s columns sorted by name, with Import before Create in the page header and a link toggle per row', function () {
    $parent = ProductCategory::factory()->create(['name' => 'Shoes', 'is_visible' => true]);
    ProductCategory::factory()->create(['name' => 'Boots', 'parent_id' => $parent->id, 'is_visible' => false]);

    $table = findFirstNodeOfType(shopProps('/shop/categories')['envelope']['schema'], 'table')['props'];

    expect(array_column($table['columns'], 'key'))->toBe(['name', 'parent.name', 'is_visible', 'updated_at'])
        ->and(array_column($table['rows'], 'name'))->toBe(['Boots', 'Shoes'])
        ->and($table['rows'][0]['parent.name'])->toBe('Shoes')
        ->and($table['rows'][0]['_actionProps'])->toBe(['toggle_visibility' => ['label' => 'Show']])
        ->and($table['rows'][1]['_actionProps'])->toBe(['toggle_visibility' => ['label' => 'Hide']])
        ->and($table)->not->toHaveKey('headerActions')
        ->and(array_map(fn (array $action): string => $action['props']['label'], shopHeaderActions('/shop/categories')))->toBe(['Import product categories', 'New product category'])
        ->and(array_map(fn (array $action): ?string => $action['props']['label'] ?? null, $table['recordActions']))->toBe([null, 'Edit']);
});

it('offers only top level categories as a parent, never the category itself', function () {
    $top = ProductCategory::factory()->create(['name' => 'Shoes']);
    $child = ProductCategory::factory()->create(['name' => 'Boots', 'parent_id' => $top->id]);
    $other = ProductCategory::factory()->create(['name' => 'Hats']);

    $options = $this->getJson("/shop/categories/options/parent_id/{$other->id}?search=")->assertOk()->json();

    expect(json_encode($options))->toContain('Shoes')->not->toContain('Boots')->not->toContain('Hats')
        ->and(shopFieldNames(shopProps('/shop/categories/create')['envelope']['schema']))->toBe(['name', 'slug', 'parent_id', 'is_visible', 'color', 'description']);

    $this->post('/shop/categories', ['name' => 'Clogs', 'slug' => 'clogs', 'parent_id' => $child->id])->assertSessionHasErrors('parent_id');
    $this->post('/shop/categories', ['name' => 'Clogs', 'slug' => 'clogs', 'parent_id' => $top->id, 'color' => '#aa3300'])->assertSessionHasNoErrors();

    expect(ProductCategory::query()->where('slug', 'clogs')->sole()->only(['parent_id', 'color']))->toBe(['parent_id' => $top->id, 'color' => '#aa3300']);
});

it('updates, toggles and deletes categories', function () {
    [$a, $b] = ProductCategory::factory()->count(2)->create(['is_visible' => true]);

    $this->put("/shop/categories/{$a->id}", ['name' => 'Renamed', 'slug' => $a->slug])->assertSessionHasNoErrors();
    $this->put("/shop/categories/{$a->id}", ['name' => 'Renamed', 'slug' => $b->slug])->assertSessionHasErrors('slug');
    $this->post("/shop/categories/_oriel/call/toggle_visibility/{$a->id}")->assertRedirect();
    $this->post('/shop/categories/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $b->id]])->assertRedirect();

    expect(ProductCategory::query()->get(['id', 'name', 'is_visible'])->toArray())->toBe([['id' => $a->id, 'name' => 'Renamed', 'is_visible' => false]]);

    $this->delete("/shop/categories/{$a->id}")->assertRedirect('/shop/categories');

    expect(ProductCategory::query()->count())->toBe(0);
});

it('imports categories, relating a parent by name or slug and updating by slug', function () {
    Storage::fake('local');
    User::factory()->create(['email' => 'ada@example.com']);
    $shoes = ProductCategory::factory()->create(['name' => 'Shoes', 'slug' => 'shoes']);
    ProductCategory::factory()->create(['name' => 'Old boots', 'slug' => 'boots']);

    $this->get('/shop/categories?as=ada@example.com')->assertOk();

    $csv = "name,slug,parent,description,position,is_visible,seo_title,seo_description\nBoots,boots,Shoes,,1,yes,,\nClogs,clogs,shoes,,2,no,,\nBad,bad,,,x,yes,,\n";
    $file = $this->post(route('categories.import-upload', ['action' => 'import']), ['file' => UploadedFile::fake()->createWithContent('categories.csv', $csv)])->assertOk()->json('value');

    $this->post(route('categories.import', ['action' => 'import']), ['file' => $file])->assertRedirect();

    $import = Import::query()->sole();

    expect(ProductCategory::query()->where('slug', 'boots')->sole()->only(['name', 'parent_id']))->toBe(['name' => 'Boots', 'parent_id' => $shoes->id])
        ->and(ProductCategory::query()->where('slug', 'clogs')->sole()->only(['parent_id', 'is_visible']))->toBe(['parent_id' => $shoes->id, 'is_visible' => false])
        ->and($import->only(['total_rows', 'successful_rows']))->toBe(['total_rows' => 3, 'successful_rows' => 2])
        ->and($import->getImporter([], [])::getCompletedNotificationBody($import))->toBe('Your shop category import has completed and 2 rows imported. 1 row failed to import.');
});

it('answers 403 on the list for a reader viewAny refuses', function () {
    $this->actingAs(User::factory()->create());
    $this->get('/shop/categories')->assertOk();

    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);

    $this->get('/shop/categories')->assertForbidden();
});

it('manages the category\'s products with the whole product form', function () {
    $category = ProductCategory::factory()->create();
    $ours = Product::factory()->create(['name' => 'Ours']);
    $ours->productCategories()->attach($category);
    Product::factory()->create(['name' => 'Theirs']);

    $table = shopManager("/shop/categories/{$category->id}/edit", 'products')[0]['props'];

    expect(array_column($table['rows'], 'name'))->toBe(['Ours'])
        ->and(shopFieldNames($table['headerActions'][0]))->toContain('brand_id', 'productCategories')
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['toolbarActions']))->toBe(['Delete selected'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['recordActions']))->toBe(['Delete']);

    $brand = Brand::factory()->create(['name' => 'Acme']);
    $optionsUrl = findFirstNodeNamed($table['headerActions'][0], 'select', 'brand_id')['props']['optionsUrl'];
    expect(json_encode($this->getJson($optionsUrl.'?search=Ac')->assertOk()->json()))->toContain('Acme');

    $this->post("/shop/categories/{$category->id}/products", [
        'name' => 'Trail runner', 'slug' => 'trail-runner', 'price' => '10', 'old_price' => '12', 'cost' => '5',
        'sku' => 'TR-9', 'barcode' => '123', 'qty' => 1, 'security_stock' => 0, 'published_at' => '2026-11-01',
        'productCategories' => [$category->id],
    ])->assertSessionHasNoErrors();
    $this->delete("/shop/categories/{$category->id}/products/{$ours->id}")->assertRedirect();

    expect($category->products()->pluck('name')->all())->toBe(['Trail runner'])
        ->and(Product::query()->where('name', 'Ours')->exists())->toBeFalse();
});

it('speaks the category products manager\'s own delete toast on the page the delete lands on', function () {
    $category = ProductCategory::factory()->create();
    $product = Product::factory()->create();
    $category->products()->attach($product);

    $this->followingRedirects()->delete("/shop/categories/{$category->id}/products/{$product->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('oriel.notifications.0.title', 'Product deleted, so it leaves every category')
            ->where('oriel.notifications.0.status', 'success'));

    expect(Product::query()->whereKey($product->id)->exists())->toBeFalse();
});
