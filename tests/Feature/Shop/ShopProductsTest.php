<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Comment;
use App\Models\Shop\Brand;
use App\Models\Shop\Customer;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use App\Models\User;
use App\Resources\Shop\ProductResource;
use App\Support\DemoNotifiable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Page;

// The Shop products resource at the envelope layer: what each page sends and what each route writes.

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

/** @return array<string, mixed> The products table's props for a query string. */
function shopProductsTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/shop/products'.$query)['envelope']['schema'], 'table')['props'];
}

/** @return array<string, mixed> A valid create or update body. */
function shopProductPayload(array $overrides = []): array
{
    return [
        'name' => 'Trail runner',
        'slug' => 'trail-runner',
        'description' => '<p>Light and quick.</p>',
        'price' => '120.00',
        'old_price' => '150.00',
        'cost' => '60.00',
        'sku' => 'TR-001',
        'barcode' => '4006381333931',
        'qty' => 12,
        'security_stock' => 3,
        'backorder' => false,
        'requires_shipping' => true,
        'type' => 'deliverable',
        'weight_value' => '0.4',
        'weight_unit' => 'kg',
        'is_visible' => true,
        'published_at' => '2026-11-01',
        'productCategories' => [ProductCategory::factory()->create()->id],
        ...$overrides,
    ];
}

it('lists the demo\'s columns, query builder constraints and collapsible filter layout, sorted by name', function () {
    Product::factory()->create();

    $table = shopProductsTable();

    expect(array_column($table['columns'], 'key'))->toBe(['images', 'name', 'brand.name', 'is_visible', 'price', 'sku', 'qty', 'security_stock', 'published_at'])
        ->and($table['filtersLayout'])->toBe('above-content-collapsible')
        ->and($table['filters'][0]['type'])->toBe('query-builder')
        ->and(array_column($table['filters'][0]['schema'][0]['props']['constraints'], 'name'))->toBe([
            'name', 'slug', 'sku', 'barcode', 'description', 'old_price', 'price', 'cost', 'qty', 'security_stock',
            'is_visible', 'featured', 'backorder', 'requires_shipping', 'published_at',
        ])
        ->and($table['sort'])->toMatchArray(['column' => 'name'])
        ->and($table['pagination']['pageOptions'])->toBe([5, 10, 25, 50])
        ->and($table['emptyStateHeading'])->toBe('No products');
});

it('gives the description v5\'s Attach files, storing an image on the public disk and refusing a file that is not one', function () {
    $editor = findFirstNodeNamed(shopProps('/shop/products/create')['envelope']['schema'], 'rich-editor', 'description');

    expect($editor['props'])->not->toHaveKey('toolbarButtons')
        ->and($editor['props']['fileAttachmentsUrl'])->toBe('/shop/products/attachments');

    $answer = $this->post('/shop/products/attachments', ['file' => UploadedFile::fake()->image('diagram.png')])->assertOk()->json();

    expect($answer['url'])->toContain('/storage/shop/attachments/');
    Storage::disk('public')->assertExists('shop/attachments/'.basename((string) parse_url($answer['url'], PHP_URL_PATH)));

    $this->post('/shop/products/attachments', ['file' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain')])->assertSessionHasErrors('file');
});

it('refuses a description attachment without a CSRF token once the middleware is really running', function () {
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    $this->post('/shop/products/attachments', ['file' => UploadedFile::fake()->image('diagram.png')])->assertStatus(419);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('draws the row menu with one visibility toggle per record and the bulk actions', function () {
    $shown = Product::factory()->create(['name' => 'Alpha', 'is_visible' => true]);
    $hidden = Product::factory()->create(['name' => 'Beta', 'is_visible' => false]);

    $table = shopProductsTable();
    $menu = $table['recordActions'][0];

    expect(array_map(fn (array $action): ?string => $action['props']['label'] ?? null, $menu['children']))->toBe(['Edit', null, 'Adjust price', 'Adjust stock', 'Delete'])
        ->and($table['rows'][0]['_actionProps'])->toBe(['toggle_visibility' => ['label' => 'Hide', 'icon' => 'eye-off'], 'delete' => ['modal' => ['heading' => 'Delete Alpha']]])
        ->and($table['rows'][1]['_actionProps'])->toBe(['toggle_visibility' => ['label' => 'Show', 'icon' => 'eye'], 'delete' => ['modal' => ['heading' => 'Delete Beta']]])
        ->and($menu['children'][2]['props']['modal'])->toMatchArray(['icon' => 'dollar-sign', 'iconColor' => 'warning'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['toolbarActions']))->toBe(['Toggle visibility', 'Delete selected']);
});

it('counts the header stats over the filtered rows', function () {
    Product::factory()->create(['name' => 'Alpha boot', 'qty' => 4, 'price' => 10]);
    Product::factory()->create(['name' => 'Beta sock', 'qty' => 6, 'price' => 30]);

    $values = fn (array $stats): array => array_map(fn (array $stat): string => (string) $stat['props']['value'], $stats);

    expect($values(shopHeaderWidgets('/shop/products')))->toBe(['2', '10', '$20.00'])
        ->and($values(shopHeaderWidgets('/shop/products?search=boot')))->toBe(['1', '4', '$10.00'])
        ->and($values(shopHeaderWidgetsAfterTableVisit('/shop/products?search=boot')))->toBe(['1', '4', '$10.00']);
});

it('warns above the records about stock below safety, and draws nothing when none is', function () {
    Product::factory()->create(['qty' => 20, 'security_stock' => 5]);

    expect(findFirstNodeOfType(shopProps('/shop/products')['envelope']['schema'], 'callout'))->toBeNull();

    Product::factory()->create(['qty' => 1, 'security_stock' => 5]);

    expect(findFirstNodeOfType(shopProps('/shop/products')['envelope']['schema'], 'callout')['props'])
        ->toMatchArray(['heading' => 'One product is below its safety stock.', 'status' => 'warning']);
});

it('draws the form in the demo\'s order, with the type and dimension fields beside it', function () {
    expect(shopFieldNames(shopProps('/shop/products/create')['envelope']['schema']))->toBe([
        'name', 'slug', 'description', 'images', 'price', 'old_price', 'cost', 'sku', 'barcode', 'qty', 'security_stock',
        'backorder', 'requires_shipping', 'type',
        'weight_value', 'weight_unit', 'volume_value', 'volume_unit', 'height_value', 'height_unit', 'width_value', 'width_unit', 'depth_value', 'depth_unit',
        'is_visible', 'published_at', 'brand_id', 'productCategories',
    ]);
});

it('labels the categories select as v5 labels the demo\'s productCategories, and the brand select Brand', function () {
    $schema = shopProps('/shop/products/create')['envelope']['schema'];

    expect(findFirstNodeNamed($schema, 'select', 'productCategories')['props']['label'])->toBe('Product categories')
        ->and(findFirstNodeNamed($schema, 'select', 'brand_id')['props']['label'])->toBe('Brand');
});

it('creates a product with its categories and claimed images', function () {
    $token = $this->post(route('shop.products.images'), ['field' => 'images', 'file' => UploadedFile::fake()->image('front.jpg')], ['Accept' => 'application/json'])
        ->assertOk()
        ->json('value');
    $brand = Brand::factory()->create();

    $this->post('/shop/products', shopProductPayload(['brand_id' => $brand->id, 'images' => [$token]]))->assertRedirect();

    $product = Product::query()->sole();

    expect($product->only(['name', 'slug', 'price', 'brand_id', 'type']))->toEqual(['name' => 'Trail runner', 'slug' => 'trail-runner', 'price' => 120, 'brand_id' => $brand->id, 'type' => 'deliverable'])
        ->and($product->productCategories)->toHaveCount(1)
        ->and($product->images)->toHaveCount(1)
        ->and($product->images[0])->toStartWith('shop/products/');

    Storage::disk('public')->assertExists($product->images[0]);
});

it('refuses an image that is not a JPEG at the upload route', function () {
    $this->post(route('shop.products.images'), ['field' => 'images', 'file' => UploadedFile::fake()->image('front.png')], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});

it('refuses a taken sku, a price with three decimals and no category', function () {
    Product::factory()->create(['sku' => 'TR-001']);

    $this->post('/shop/products', shopProductPayload(['price' => '1.005', 'productCategories' => []]))
        ->assertSessionHasErrors(['sku', 'price', 'productCategories']);

    expect(Product::query()->count())->toBe(1);
});

it('updates a product, keeping its own slug and sku', function () {
    $product = Product::factory()->create(['slug' => 'trail-runner', 'sku' => 'TR-001']);

    $this->put("/shop/products/{$product->id}", shopProductPayload(['name' => 'Trail runner 2']))->assertSessionHasNoErrors();

    expect($product->fresh()->name)->toBe('Trail runner 2');
});

it('deletes a product from its edit page header', function () {
    $product = Product::factory()->create();

    expect(findFirstNodeOfType(shopProps("/shop/products/{$product->id}/edit")['envelope']['schema'], 'action')['props']['label'])->toBe('Delete');

    $this->delete("/shop/products/{$product->id}")->assertRedirect('/shop/products');

    expect(Product::query()->count())->toBe(0);
});

it('toggles visibility, adjusts the price and refuses a negative stock', function () {
    $product = Product::factory()->create(['is_visible' => true, 'qty' => 5]);

    $this->post("/shop/products/_oriel/call/toggle_visibility/{$product->id}")->assertRedirect();
    $this->post("/shop/products/_oriel/call/adjust_price/{$product->id}", ['price' => '99.50', 'old_price' => '120'])->assertRedirect();
    $this->post("/shop/products/_oriel/call/adjust_stock/{$product->id}", ['qty' => -1])->assertSessionHasErrors('qty');
    $this->post("/shop/products/_oriel/call/adjust_price/{$product->id}", ['price' => ''])->assertSessionHasErrors('price');
    $this->post("/shop/products/_oriel/call/adjust_stock/{$product->id}", ['qty' => 40])->assertSessionHasNoErrors()
        // The demo's adjust actions send no toast.
        ->assertSessionMissing('oriel::notifications');

    expect($product->fresh()->only(['is_visible', 'price', 'old_price', 'qty']))->toEqual(['is_visible' => false, 'price' => 99.5, 'old_price' => 120, 'qty' => 40]);
});

it('sets the visibility of a selection and deletes a selection', function () {
    [$a, $b, $c] = Product::factory()->count(3)->create(['is_visible' => true]);

    $this->post('/shop/products/_oriel/call/toggle_visibility?bulk=1', ['mode' => 'explicit', 'records' => [(string) $a->id, (string) $b->id], 'is_visible' => '0'])->assertRedirect();

    expect(Product::query()->where('is_visible', false)->orderBy('id')->pluck('id')->all())->toBe([$a->id, $b->id]);

    $this->post('/shop/products/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $c->id]])->assertRedirect();

    expect(Product::query()->orderBy('id')->pluck('id')->all())->toBe([$a->id, $b->id]);
});

it('answers 403 on the list for a reader viewAny refuses, and 200 otherwise', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/shop/products')->assertOk();

    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);

    $this->get('/shop/products')->assertForbidden();
});

it('finds a product by its brand in global search and names the brand', function () {
    $product = Product::factory()->create(['brand_id' => Brand::factory()->create(['name' => 'Northwind'])->id]);

    expect(ProductResource::getGlobalSearchResultDetails($product))->toBe(['Brand' => 'Northwind'])
        ->and(ProductResource::getGloballySearchableAttributes())->toBe(['name', 'sku', 'brand.name']);
});

it('lists a product\'s comments on its edit page, a row opening View, and creates one from the header with a database notification', function () {
    $reader = User::factory()->create(['email' => DemoNotifiable::EMAIL]);
    $product = Product::factory()->create(['name' => 'Trail runner']);
    $customer = Customer::factory()->create(['name' => 'Grace Hopper']);
    Comment::factory()->create(['commentable_id' => $product->id, 'title' => 'Fits well', 'customer_id' => $customer->id]);

    $table = shopManager("/shop/products/{$product->id}/edit", 'comments')[0]['props'];

    expect(array_column($table['columns'], 'key'))->toBe(['title', 'customer.name', 'is_visible'])
        ->and($table['rows'][0]['title'])->toBe('Fits well')
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['recordActions']))->toBe(['View', 'Edit', 'Delete'])
        ->and($table['rows'][0]['_recordAction'])->toBe('view')
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['headerActions']))->toBe(['New comment'])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['toolbarActions']))->toBe(['Delete selected'])
        ->and($table['pagination']['pageOptions'])->toBe([5, 10, 25, 50])
        ->and(findFirstNodeNamed($table['headerActions'][0], 'rich-editor', 'content')['props']['fileAttachmentsUrl'])->toBe('/shop/products/attachments');

    $optionsUrl = findFirstNodeNamed($table['headerActions'][0], 'select', 'customer_id')['props']['optionsUrl'];
    expect(json_encode($this->getJson($optionsUrl.'?search=Grace')->assertOk()->json()))->toContain('Grace Hopper');

    $this->post("/shop/products/{$product->id}/comments", ['title' => 'Great grip', 'customer_id' => $customer->id, 'is_visible' => true, 'content' => '<p>Yes.</p>'])->assertRedirect();

    expect($product->comments()->pluck('title')->all())->toContain('Great grip')
        ->and($reader->notifications()->sole()->data)->toMatchArray(['title' => 'New comment', 'body' => 'Grace Hopper commented on product (Trail runner).']);
});

it('draws a comment\'s view modal against the row it names', function () {
    $product = Product::factory()->create();
    $comment = Comment::factory()->create(['commentable_id' => $product->id, 'title' => 'Fits well', 'content' => '<p>Runs <strong>small</strong>.</p>', 'customer_id' => Customer::factory()->create(['name' => 'Grace Hopper'])->id]);

    $answer = $this->post("/shop/products/{$product->id}/edit/".Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'view', Page::REACTIVE_REGION_KEY => 'comments', Page::REACTIVE_RECORD_KEY => (string) $comment->id],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(json_encode($answer))->toContain('Fits well')->toContain('Grace Hopper')->toContain('Public visibility')->toContain('<strong>small<\/strong>');
});

it('deletes a comment through the product\'s manager', function () {
    $product = Product::factory()->create();
    $comment = Comment::factory()->create(['commentable_id' => $product->id]);

    $this->delete("/shop/products/{$product->id}/comments/{$comment->id}")->assertRedirect();

    expect(Comment::query()->count())->toBe(0);
});

it('draws a product\'s first image as its thumbnail, and nothing for one without images', function () {
    Storage::disk('public')->put('shop/products/front.jpg', 'front');
    Storage::disk('public')->put('shop/products/back.jpg', 'back');
    Product::factory()->create(['name' => 'Alpha', 'images' => ['shop/products/front.jpg', 'shop/products/back.jpg']]);
    Product::factory()->create(['name' => 'Beta', 'images' => []]);

    $rows = shopProductsTable()['rows'];

    expect($rows[0]['images'])->toMatchArray(['alt' => 'Edit Alpha'])
        ->and($rows[0]['images']['value'])->toEndWith('/shop/products/front.jpg')
        ->and($rows[1]['images']['value'])->toBeNull();
});

it('opens Adjust price and Adjust stock with the clicked row\'s own values, read by the demo\'s fillForm() on the mount naming the row', function () {
    Product::factory()->create(['name' => 'Alpha', 'price' => 12, 'old_price' => 15, 'qty' => 3]);
    $product = Product::factory()->create(['name' => 'Beta', 'price' => 299, 'old_price' => 349.5, 'qty' => 41]);

    $actions = collect(shopProductsTable()['recordActions'][0]['children'])->keyBy('key');

    // No data rides the table's one description of each action, and nothing is fetched from a url.
    expect($actions['adjust_price']['props']['modal'])->not->toHaveKey('prefill')
        ->and($actions['adjust_stock']['props']['modal'])->not->toHaveKey('prefill')
        ->and($actions['adjust_price']['props']['action'])->toBe('/shop/products/_oriel/call/adjust_price/{key}')
        ->and($actions['adjust_stock']['props']['action'])->toBe('/shop/products/_oriel/call/adjust_stock/{key}')
        ->and(actionModalFill('/shop/products', 'adjust_price', $product))->toEqual(['price' => 299, 'old_price' => 349.5])
        ->and(actionModalFill('/shop/products', 'adjust_stock', $product))->toEqual(['qty' => 41]);
});

it('sends each stored image to the edit page\'s images field as a JPEG with its public url, so the tile draws a preview', function () {
    foreach (['front', 'back'] as $name) {
        Storage::disk('public')->put("shop/products/{$name}.jpg", UploadedFile::fake()->image("{$name}.jpg")->getContent());
    }

    $product = Product::factory()->create(['images' => ['shop/products/front.jpg', 'shop/products/back.jpg']]);

    $files = findNode(shopProps("/shop/products/{$product->id}/edit")['envelope']['schema'], 'file-upload')['props']['files'];

    expect(array_column($files, 'mime'))->toBe(['image/jpeg', 'image/jpeg'])
        ->and(array_column($files, 'name'))->toBe(['front.jpg', 'back.jpg'])
        ->and(array_map(fn (array $file): string => (string) parse_url($file['url'], PHP_URL_PATH), $files))->toBe(['/storage/shop/products/front.jpg', '/storage/shop/products/back.jpg']);
});

it('stacks the products list and the comments table into label and value blocks on a phone', function () {
    $product = Product::factory()->create();

    expect(shopProductsTable()['stackedOnMobile'] ?? null)->toBeTrue()
        ->and(shopProps("/shop/products/{$product->id}/edit")['regions']['comments'][0]['props']['stackedOnMobile'] ?? null)->toBeTrue();
});

it('opens the create form with Deliverable chosen, the type the seeder gives every product', function () {
    expect(findFirstNodeNamed(shopProps('/shop/products/create')['envelope']['schema'], 'radio', 'type')['props']['default'])->toBe('deliverable');
});

it('counts the products below their safety stock once a request for the badge and the callout', function () {
    Product::factory()->create(['qty' => 1, 'security_stock' => 5]);

    $queries = queriesDuring(fn () => $this->get('/shop/products')->assertOk());

    expect(array_values(array_filter(queriesOn($queries, 'shop_products'), fn (string $sql): bool => str_contains($sql, '"qty" < "security_stock"'))))
        ->toBe(['select count(*) as "aggregate" from "shop_products" where "qty" < "security_stock"']);
});

it('counts the stats over the table\'s search', function () {
    Product::factory()->create(['name' => 'Alpha', 'qty' => 3, 'price' => 10]);
    Product::factory()->create(['name' => 'Beta', 'qty' => 7, 'price' => 30]);

    $stats = fn (string $query): array => array_map(fn (array $stat): mixed => $stat['props']['value'], shopHeaderWidgetsAfterTableVisit('/shop/products'.$query));

    expect($stats(''))->toBe([2, 10, '$20.00'])
        ->and($stats('?search=Alpha'))->toBe([1, 3, '$10.00']);
});
