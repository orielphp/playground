<?php

use App\Enums\CountryCode;
use App\Models\Shop\Address;
use App\Models\Shop\Brand;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Exports\Models\Export;

// The Shop brands resource at the envelope layer, with its products and addresses managers.

/** @return array<string, mixed> The brands table's props. */
function shopBrandsTable(): array
{
    return findFirstNodeOfType(shopProps('/shop/brands')['envelope']['schema'], 'table')['props'];
}

it('lists the demo\'s columns in the saved order, reorderable by sort, with Export before Create in the page header', function () {
    Brand::factory()->create(['name' => 'Zephyr', 'sort' => 1]);
    Brand::factory()->create(['name' => 'Acme', 'sort' => 2]);

    $table = shopBrandsTable();

    expect(array_column($table['columns'], 'key'))->toBe(['name', 'website', 'is_visible', 'updated_at'])
        ->and(array_column($table['rows'], 'name'))->toBe(['Zephyr', 'Acme'])
        ->and($table['reorder'])->toBe(['url' => '/shop/brands/reorder'])
        ->and($table)->not->toHaveKey('headerActions')
        ->and(array_map(fn (array $action): string => $action['props']['label'], shopHeaderActions('/shop/brands')))->toBe(['Export brands', 'New brand'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['toolbarActions']))->toBe(['Delete selected']);
});

it('hides the website action for a brand without one and offers one visibility toggle per row', function () {
    Brand::factory()->create(['name' => 'Acme', 'is_visible' => true, 'sort' => 1]);
    Brand::factory()->create(['name' => 'Bare', 'website' => null, 'is_visible' => false, 'sort' => 2]);

    $table = shopBrandsTable();

    expect(array_map(fn (array $action): string => $action['props']['label'], $table['recordActions']))->toBe(['Visit website', 'Toggle visibility', 'Edit'])
        ->and(array_map(fn (array $action): ?string => $action['props']['tooltip'] ?? null, $table['recordActions']))->toBe(['Open brand website', null, null])
        ->and(array_map(fn (array $action): ?bool => $action['props']['iconButton'] ?? null, $table['recordActions']))->each->toBeNull()
        ->and($table['rows'][0]['_actionProps'])->toBe(['toggle_visibility' => ['icon' => 'eye-off', 'tooltip' => 'Hide brand']])
        ->and($table['rows'][1]['_actionProps'])->toBe(['toggle_visibility' => ['icon' => 'eye', 'tooltip' => 'Show brand']])
        ->and($table['rows'][1]['_hiddenActions'])->toBe(['visit_website']);
});

it('writes a dragged order to sort', function () {
    [$a, $b, $c] = collect([1, 2, 3])->map(fn (int $sort): Brand => Brand::factory()->create(['sort' => $sort]));

    $this->postJson('/shop/brands/reorder', ['keys' => [(string) $c->id, (string) $a->id, (string) $b->id]])->assertOk();

    expect(Brand::query()->orderBy('sort')->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);
});

it('exports the demo\'s columns with its completion body', function () {
    Storage::fake('local');
    User::factory()->create(['email' => 'ada@example.com']);
    Brand::factory()->create(['name' => 'Acme', 'slug' => 'acme', 'website' => 'https://acme.example']);

    $this->get('/shop/brands?as=ada@example.com')->assertOk();
    $this->post(route('brands.export', ['action' => 'export']), ['columnMap' => [
        'id' => ['isEnabled' => false],
        'name' => ['isEnabled' => true, 'label' => 'Name'],
        'slug' => ['isEnabled' => true, 'label' => 'Slug'],
        'website' => ['isEnabled' => true, 'label' => 'Website'],
        'created_at' => ['isEnabled' => false],
        'updated_at' => ['isEnabled' => false],
    ]])->assertRedirect();

    $export = Export::query()->sole();
    $disk = $export->getFileDisk();
    $rows = collect($disk->files($export->getFileDirectory()))->filter(fn (string $file): bool => str_ends_with($file, '.csv'))->sort()->map(fn (string $file): string => (string) $disk->get($file))->implode('');

    expect($rows)->toContain('Name,Slug,Website')->toContain('Acme,acme,https://acme.example')
        ->and($export->getExporter([], [])::getCompletedNotificationBody($export->refresh()))->toBe('Your brand export has completed and 1 row exported.');
});

it('creates a brand, refusing a taken slug and a website that is not a url', function () {
    Brand::factory()->create(['slug' => 'acme']);

    expect(shopFieldNames(shopProps('/shop/brands/create')['envelope']['schema']))->toBe(['name', 'slug', 'website', 'is_visible', 'description']);

    $this->post('/shop/brands', ['name' => 'Acme', 'slug' => 'acme', 'website' => 'not a url'])->assertSessionHasErrors(['slug', 'website']);
    $this->post('/shop/brands', ['name' => 'Northwind', 'slug' => 'northwind', 'website' => 'https://northwind.example', 'is_visible' => true])->assertSessionHasNoErrors();

    expect(Brand::query()->where('slug', 'northwind')->exists())->toBeTrue();
});

it('updates and deletes a brand, and draws the website action in the edit header only when it has one', function () {
    $brand = Brand::factory()->create(['slug' => 'acme', 'website' => 'https://acme.example']);
    $bare = Brand::factory()->create(['website' => null]);
    $headerLabels = fn (Brand $brand): array => array_map(
        fn (array $action): string => $action['props']['label'],
        findFirstNodeOfType(shopProps("/shop/brands/{$brand->id}/edit")['envelope']['schema'], 'flex')['children'][1]['children'],
    );

    expect($headerLabels($brand))->toBe(['Visit website', 'Delete'])
        ->and($headerLabels($bare))->toBe(['Delete']);

    $this->put("/shop/brands/{$brand->id}", ['name' => 'Acme two', 'slug' => 'acme', 'website' => 'https://acme.example'])->assertSessionHasNoErrors();
    $this->delete("/shop/brands/{$bare->id}")->assertRedirect('/shop/brands');

    expect($brand->fresh()->name)->toBe('Acme two')->and($bare->fresh())->toBeNull();
});

it('toggles a brand\'s visibility and deletes a selection', function () {
    [$a, $b] = Brand::factory()->count(2)->create(['is_visible' => true]);

    $this->post("/shop/brands/_oriel/call/toggle_visibility/{$a->id}")->assertRedirect();
    $this->post('/shop/brands/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $b->id]])->assertRedirect();

    expect(Brand::query()->pluck('is_visible', 'id')->all())->toBe([$a->id => false]);
});

it('answers 403 on the list for a reader viewAny refuses', function () {
    $this->actingAs(User::factory()->create());
    $this->get('/shop/brands')->assertOk();

    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);

    $this->get('/shop/brands')->assertForbidden();
});

it('manages the brand\'s products with the product form, less the brand', function () {
    $brand = Brand::factory()->create();
    Product::factory()->create(['brand_id' => $brand->id, 'name' => 'Ours']);
    Product::factory()->create(['name' => 'Theirs']);

    $table = shopManager("/shop/brands/{$brand->id}/edit", 'products')[0]['props'];
    $create = $table['headerActions'][0];

    expect(array_column($table['rows'], 'name'))->toBe(['Ours'])
        ->and([$table['emptyStateHeading'], $table['emptyStateDescription']])->toBe(['No products', 'Create a product to get started.'])
        ->and(array_column($table['columns'], 'key'))->toContain('sku')
        ->and(shopFieldNames($create))->not->toContain('brand_id')->toContain('productCategories')
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['recordActions']))->toBe(['Delete']);

    $this->post("/shop/brands/{$brand->id}/products", [
        'name' => 'Trail runner', 'slug' => 'trail-runner', 'price' => '10', 'old_price' => '12', 'cost' => '5',
        'sku' => 'TR-9', 'barcode' => '123', 'qty' => 1, 'security_stock' => 0, 'published_at' => '2026-11-01',
        'productCategories' => [ProductCategory::factory()->create()->id],
    ])->assertSessionHasNoErrors();

    expect($brand->products()->pluck('name')->sort()->values()->all())->toBe(['Ours', 'Trail runner']);
});

it('attaches, creates, edits, detaches and deletes the brand\'s addresses, the country an enum', function () {
    $brand = Brand::factory()->create();
    $loose = Address::factory()->create(['street' => '1 Loose Lane', 'country' => 'GB']);

    $this->post("/shop/brands/{$brand->id}/addresses/attach", ['recordId' => $loose->id])->assertRedirect();
    $this->post("/shop/brands/{$brand->id}/addresses", ['street' => '2 New Road', 'city' => 'Leeds', 'country' => 'GB'])->assertSessionHasNoErrors();
    $this->post("/shop/brands/{$brand->id}/addresses", ['street' => '3 Bad Road', 'country' => 'XX'])->assertSessionHasErrors('country');

    $created = $brand->addresses()->where('street', '2 New Road')->sole();
    $table = shopManager("/shop/brands/{$brand->id}/edit", 'addresses')[0]['props'];
    $country = findFirstNodeNamed($table['headerActions'][1], 'select', 'country');

    expect($created->country)->toBe(CountryCode::Gb)
        ->and(array_column($table['columns'], 'key'))->toBe(['street', 'zip', 'city', 'country'])
        ->and($table['rows'][0]['country'])->toBe('United Kingdom')
        ->and($table['rows'][0]['_recordAction'])->toBe('edit')
        ->and(array_column($country['props']['options'], 'label'))->toContain('United Kingdom', 'United States');

    $this->put("/shop/brands/{$brand->id}/addresses/{$created->id}", ['street' => '2 New Road', 'city' => 'York', 'country' => 'GB'])->assertSessionHasNoErrors();
    $this->delete("/shop/brands/{$brand->id}/addresses/{$loose->id}/detach")->assertRedirect();
    $this->delete("/shop/brands/{$brand->id}/addresses/{$created->id}")->assertRedirect();

    expect($brand->addresses()->count())->toBe(0)
        ->and(Address::query()->pluck('street')->all())->toBe(['1 Loose Lane']);
});

it('draws the brand\'s two managers as tabs kept in the relation parameter', function () {
    $brand = Brand::factory()->create();

    $tabs = findFirstNodeOfType(shopProps("/shop/brands/{$brand->id}/edit")['envelope']['schema'], 'tabs');

    expect($tabs['props']['tabQueryStringKey'])->toBe('relation')
        ->and(array_map(fn (array $tab): array => [$tab['props']['label'], $tab['children'][0]['props']['name']], $tabs['children']))->toBe([['Products', 'products'], ['Addresses', 'addresses']]);
});

it('offers the demo\'s export columns under their labels', function () {
    $export = shopHeaderActions('/shop/brands')[0];

    expect(collect($export['children'][0]['children'])->map(fn (array $flex): string => $flex['children'][1]['props']['default'])->all())
        ->toBe(['ID', 'Name', 'Slug', 'Website', 'Created at', 'Last modified at']);
});
