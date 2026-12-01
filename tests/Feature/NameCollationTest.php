<?php

use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Models\Shop\Brand;
use App\Models\Shop\Customer;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use Illuminate\Database\Eloquent\Model;

// The demo's MySQL compares names ignoring case, where SQLite compares bytes: each showcase name and
// title column is declared NOCASE, so "Accessibility" sorts before "APIs" as it does in the demo.

it('orders a showcase name or title ignoring case', function (string $model, string $column) {
    /** @var class-string<Model> $model */
    foreach (['APIs', 'apple', 'Accessibility'] as $value) {
        $model::factory()->create([$column => $value]);
    }

    expect($model::query()->whereIn($column, ['APIs', 'apple', 'Accessibility'])->orderBy($column)->pluck($column)->all())
        ->toBe(['Accessibility', 'APIs', 'apple']);
})->with([
    'shop products' => [Product::class, 'name'],
    'shop brands' => [Brand::class, 'name'],
    'shop categories' => [ProductCategory::class, 'name'],
    'shop customers' => [Customer::class, 'name'],
    'hr departments' => [Department::class, 'name'],
    'hr employees' => [Employee::class, 'name'],
    'hr projects' => [Project::class, 'name'],
    'hr tasks' => [Task::class, 'title'],
    'blog authors' => [Author::class, 'name'],
    'blog categories' => [PostCategory::class, 'name'],
    'blog posts' => [Post::class, 'title'],
]);

it('lists the blog categories by name as the demo does, Accessibility before APIs', function () {
    PostCategory::factory()->create(['name' => 'APIs', 'slug' => 'apis']);
    PostCategory::factory()->create(['name' => 'Accessibility', 'slug' => 'accessibility']);

    $table = findFirstNodeOfType(shopProps('/blog/categories')['envelope']['schema'], 'table')['props'];

    expect(array_column($table['rows'], 'name'))->toBe(['Accessibility', 'APIs']);
});
