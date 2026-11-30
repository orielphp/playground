<?php

use App\Models\Blog\Post;
use App\Models\HR\Employee;
use App\Models\HR\Expense;
use App\Models\HR\LeaveRequest;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Models\HR\Timesheet;
use App\Models\Shop\Brand;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Models\Shop\ProductCategory;
use Illuminate\Database\Eloquent\Model;

// The showcase lists' row Delete is v5's bare DeleteAction running on the list's own call route. The
// demo stubs it with a toast; the playground deletes for real, its recorded choice.

dataset('showcase row deletes', [
    'products' => ['/shop/products', fn (): Model => Product::factory()->create()],
    'orders' => ['/shop/orders', fn (): Model => Order::factory()->create()],
    'employees' => ['/hr/employees', fn (): Model => Employee::factory()->create()],
    'leave requests' => ['/hr/leave-requests', fn (): Model => LeaveRequest::factory()->create()],
    'expenses' => ['/hr/expenses', fn (): Model => Expense::factory()->create()],
    'projects' => ['/projects', fn (): Model => Project::factory()->create()],
    'tasks' => ['/tasks', fn (): Model => Task::factory()->create()],
    'posts' => ['/blog/posts', fn (): Model => Post::factory()->create()],
]);

it('points the row Delete at the list\'s call route, and deletes the row from it back to the list', function (string $list, Closure $make) {
    $record = $make();
    $keep = $make();

    $find = function (array $nodes) use (&$find): ?array {
        foreach ($nodes as $node) {
            if (($node['key'] ?? null) === 'delete') {
                return $node;
            }

            if (($found = $find($node['children'] ?? [])) !== null) {
                return $found;
            }
        }

        return null;
    };
    $delete = $find(findFirstNodeOfType(shopProps($list)['envelope']['schema'], 'table')['props']['recordActions']);

    expect($delete['props']['action'])->toBe("{$list}/_oriel/call/delete/{key}")
        ->and($delete['props'])->not->toHaveKey('method');

    $this->from($list)->post("{$list}/_oriel/call/delete/{$record->getKey()}")
        ->assertRedirect($list)
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Deleted');

    expect($record::query()->find($record->getKey()))->toBeNull()
        ->and($keep::query()->find($keep->getKey()))->not->toBeNull();
})->with('showcase row deletes');

dataset('showcase edit page deletes', [
    'brand' => ['/shop/brands', fn (): Model => Brand::factory()->create()],
    'product category' => ['/shop/categories', fn (): Model => ProductCategory::factory()->create()],
    'customer' => ['/shop/customers', fn (): Model => Customer::factory()->create()],
    'order' => ['/shop/orders', fn (): Model => Order::factory()->create()],
    'product' => ['/shop/products', fn (): Model => Product::factory()->create()],
    'employee' => ['/hr/employees', fn (): Model => Employee::factory()->create()],
    'expense' => ['/hr/expenses', fn (): Model => Expense::factory()->create()],
    'leave request' => ['/hr/leave-requests', fn (): Model => LeaveRequest::factory()->create()],
    'project' => ['/projects', fn (): Model => Project::factory()->create()],
    'task' => ['/tasks', fn (): Model => Task::factory()->create()],
    'timesheet' => ['/timesheets', fn (): Model => Timesheet::factory()->create()],
    'post' => ['/blog/posts', fn (): Model => Post::factory()->create()],
]);

it('deletes from the edit page\'s header Delete and lands on the list, not on the deleted record', function (string $list, Closure $make) {
    $record = $make();
    $edit = "{$list}/{$record->getKey()}/edit";
    $delete = collect(shopHeaderActions($edit))->firstWhere('key', 'delete');

    // The demo's bare DeleteAction, run on the edit page's own call route.
    expect($delete['props']['action'] ?? null)->toBe("{$edit}/_oriel/call/delete")
        ->and($delete['props'])->not->toHaveKey('method');

    $this->from($edit)->post($delete['props']['action'])
        ->assertRedirect($list)
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Deleted');

    expect($record::query()->find($record->getKey()))->toBeNull();
})->with('showcase edit page deletes');

it('restores a trashed record from its edit page and stays, and force deletes one and lands on the list', function (string $list, Closure $make) {
    $restored = $make();
    $restored->delete();
    $edit = "{$list}/{$restored->getKey()}/edit";
    $actions = collect(shopHeaderActions($edit))->keyBy('key');

    expect($actions['restore']['props']['action'] ?? null)->toBe("{$edit}/_oriel/call/restore")
        ->and($actions['forceDelete']['props']['action'] ?? null)->toBe("{$edit}/_oriel/call/forceDelete");

    $this->from($edit)->post("{$edit}/_oriel/call/restore")->assertRedirect($edit);

    expect($restored::query()->find($restored->getKey()))->not->toBeNull();

    $gone = $make();
    $gone->delete();
    $goneEdit = "{$list}/{$gone->getKey()}/edit";

    $this->from($goneEdit)->post("{$goneEdit}/_oriel/call/forceDelete")->assertRedirect($list);

    expect($gone::withTrashed()->find($gone->getKey()))->toBeNull();
})->with([
    'customer' => ['/shop/customers', fn (): Model => Customer::factory()->create()],
    'order' => ['/shop/orders', fn (): Model => Order::factory()->create()],
    'employee' => ['/hr/employees', fn (): Model => Employee::factory()->create()],
    'project' => ['/projects', fn (): Model => Project::factory()->create()],
]);
