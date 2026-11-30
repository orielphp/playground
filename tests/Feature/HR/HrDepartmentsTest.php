<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use Oriel\Oriel\Page;

// The HR departments resource at the envelope layer: a manage records list whose create, edit and
// row writes are modals posting to the list's own routes.

/** @return array<string, mixed> The departments table's props. */
function hrDepartmentsTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/hr/departments'.$query)['envelope']['schema'], 'table')['props'];
}

it('lists the demo\'s columns by name, tints a row over its headcount limit and opens Edit on a row click', function () {
    $engineering = Department::factory()->create(['name' => 'Engineering', 'headcount_limit' => 1, 'budget' => 1250000, 'is_active' => true]);
    Department::factory()->create(['name' => 'Platform', 'parent_id' => $engineering->id, 'headcount_limit' => 0, 'is_active' => false]);
    $design = Department::factory()->create(['name' => 'Design', 'headcount_limit' => 2]);
    Employee::factory()->count(2)->create(['department_id' => $engineering->id]);
    // At its limit, not over it: no tint.
    Employee::factory()->count(2)->create(['department_id' => $design->id]);

    $table = hrDepartmentsTable();
    [$design, $engineeringRow, $platform] = $table['rows'];

    expect(array_column($table['columns'], 'key'))->toBe(['name', 'parent.name', 'employees_count', 'budget', 'color', 'is_active'])
        ->and(array_column($table['columns'], 'label'))->toBe(['Name', 'Parent', 'Headcount', 'Budget', 'Color', 'Active'])
        ->and(array_column($table['rows'], 'name'))->toBe(['Design', 'Engineering', 'Platform'])
        ->and([$engineeringRow['parent.name'], $platform['parent.name']])->toBe([null, 'Engineering'])
        ->and(collect($table['columns'])->firstWhere('key', 'parent.name')['placeholder'])->toBe('Top level')
        ->and([$engineeringRow['employees_count'], $engineeringRow['budget']])->toBe([2, '$1,250,000.00'])
        ->and($engineeringRow['_class'] ?? null)->toBe('bg-destructive/10')
        ->and($design)->not->toHaveKey('_class')
        ->and($platform)->not->toHaveKey('_class')
        ->and(array_column($table['rows'], '_recordAction'))->toBe(['edit', 'edit', 'edit'])
        ->and(array_column($table['rows'], '_url'))->toBe([])
        ->and($table['pagination']['pageOptions'])->toBe([5, 10, 25, 50])
        ->and($table['emptyStateHeading'])->toBe('No departments');
});

it('draws no breadcrumbs, as v5\'s manage records page, where the employees list draws its trail', function () {
    expect(shopProps('/hr/departments')['orielBreadcrumbs'])->toBe([])
        ->and(array_column(shopProps('/hr/employees')['orielBreadcrumbs'], 'label'))->toBe(['Employees', 'List']);
});

it('draws the row menu with the demo\'s one toggle_active labelled per record, and Delete selected as the only bulk action', function () {
    Department::factory()->create(['name' => 'Active one', 'is_active' => true]);
    Department::factory()->create(['name' => 'Inactive one', 'is_active' => false]);

    $table = hrDepartmentsTable();
    $menu = $table['recordActions'][0]['children'];

    expect(array_column($menu, 'key'))->toBe(['edit', 'adjust_budget', 'toggle_active', 'replicate', 'delete'])
        ->and($menu[2]['props']['action'])->toBe('/hr/departments/_oriel/call/toggle_active/{key}')
        // As the demo's toggle_active: the label, icon and colour follow each record.
        ->and(array_column(array_column($table['rows'], '_actionProps'), 'toggle_active'))->toBe([
            ['label' => 'Deactivate', 'color' => 'danger', 'icon' => 'x'],
            ['label' => 'Activate', 'color' => 'success', 'icon' => 'check'],
        ])
        ->and(array_column($table['rows'], '_hiddenActions'))->toBe([])
        // The demo's toggle runs at once, with no confirmation, where Replicate and Delete confirm.
        ->and(array_map(fn (array $action): bool => $action['props']['confirm'] ?? false, $menu))->toBe([false, false, false, true, true])
        ->and(array_map(fn (array $action): string => $action['props']['label'], $table['toolbarActions']))->toBe(['Delete selected']);
});

it('heads the Edit, Replicate and Delete modals with the department\'s name, as v5\'s record actions do', function () {
    Department::factory()->create(['name' => 'Design']);
    Department::factory()->create(['name' => 'Research']);

    $rows = hrDepartmentsTable()['rows'];

    foreach (['edit' => 'Edit', 'replicate' => 'Replicate', 'delete' => 'Delete'] as $key => $verb) {
        expect(array_map(fn (array $row): ?string => $row['_actionProps'][$key]['modal']['heading'] ?? null, $rows))->toBe(["{$verb} Design", "{$verb} Research"]);
    }
});

it('heads the list with New department, whose modal draws the demo\'s form and Create & create another', function () {
    $create = shopHeaderActions('/hr/departments')[0];

    expect(array_map(fn (array $action): string => $action['props']['label'], shopHeaderActions('/hr/departments')))->toBe(['New department'])
        ->and(shopFieldNames($create))->toBe(['name', 'slug', 'parent_id', 'description', 'budget', 'headcount_limit', 'color', 'is_active'])
        ->and($create['props']['modal'])->toMatchArray(['heading' => 'Create Department', 'width' => '4xl', 'submitLabel' => 'Create'])
        ->and($create['slots']['modal-footer-actions'][0]['props'])->toMatchArray(['label' => 'Create & create another', 'keepsModalOpen' => true])
        ->and(findFirstNodeNamed($create, 'text-input', 'budget')['props'])->toMatchArray(['prefix' => '$', 'default' => 0])
        ->and(findFirstNodeNamed($create, 'toggle', 'is_active')['props']['default'])->toBeTrue();
});

it('fills the slug from the name as the create modal\'s name blurs', function () {
    $answer = $this->post('/hr/departments/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => ['name' => 'Test Dept', 'slug' => null], 'updated' => 'name', 'action' => 'create'],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(findFirstNodeNamed($answer, 'text-input', 'slug')['props']['default'])->toBe('test-dept')
        ->and($answer['props']['reactiveWrites'])->toBe(['slug']);
});

it('offers only top level departments as a parent', function () {
    $top = Department::factory()->create(['name' => 'Engineering']);
    Department::factory()->create(['name' => 'Platform', 'parent_id' => $top->id]);

    $options = findFirstNodeNamed(shopHeaderActions('/hr/departments')[0], 'select', 'parent_id')['props']['options'];

    expect(array_column($options, 'label'))->toBe(['Engineering']);
});

it('creates a department, refusing a taken slug and a parent that is not top level', function () {
    $top = Department::factory()->create(['name' => 'Engineering', 'slug' => 'engineering']);
    $child = Department::factory()->create(['parent_id' => $top->id]);
    $valid = ['name' => 'Research', 'slug' => 'research', 'budget' => '1000', 'headcount_limit' => 3, 'is_active' => true];

    $this->post('/hr/departments/_oriel/call/create', [...$valid, 'slug' => 'engineering'])->assertSessionHasErrors('slug');
    $this->post('/hr/departments/_oriel/call/create', [...$valid, 'parent_id' => $child->id])->assertSessionHasErrors('parent_id');
    $this->post('/hr/departments/_oriel/call/create', [...$valid, 'budget' => '-1'])->assertSessionHasErrors('budget');
    $this->post('/hr/departments/_oriel/call/create', [...$valid, 'slug' => 'research-two', 'parent_id' => null])->assertSessionHasNoErrors();
    $this->post("/hr/departments/_oriel/call/edit/{$top->id}", ['name' => 'Engineering', 'slug' => 'engineering', 'budget' => '1', 'headcount_limit' => 1, 'parent_id' => $top->id])->assertSessionHasErrors('parent_id');
    $this->post('/hr/departments/_oriel/call/create', [...$valid, 'parent_id' => $top->id])->assertSessionHasNoErrors()->assertRedirect();

    expect(Department::query()->where('slug', 'research')->sole()->only(['name', 'parent_id', 'headcount_limit']))->toBe(['name' => 'Research', 'parent_id' => $top->id, 'headcount_limit' => 3]);
});

it('keeps the slug field\'s own required and length rules beside its uniqueness, and lets a department keep its own slug', function () {
    $department = Department::factory()->create(['name' => 'Design', 'slug' => 'design']);
    $valid = ['name' => 'Research', 'slug' => 'research', 'budget' => '1000', 'headcount_limit' => 3, 'is_active' => true];

    $this->post('/hr/departments/_oriel/call/create', [...$valid, 'slug' => null])->assertSessionHasErrors(['slug' => 'The slug field is required.']);
    $this->post('/hr/departments/_oriel/call/create', [...$valid, 'slug' => str_repeat('a', 256)])->assertSessionHasErrors(['slug' => 'The slug field must not be greater than 255 characters.']);
    $this->post('/hr/departments/_oriel/call/create', [...$valid, 'slug' => 'design'])->assertSessionHasErrors(['slug' => 'The slug has already been taken.']);
    $this->post("/hr/departments/_oriel/call/edit/{$department->id}", [...$valid, 'name' => 'Design', 'slug' => 'design'])->assertSessionHasNoErrors();

    expect(Department::query()->count())->toBe(1);
});

it('opens Edit and Adjust budget with the row\'s values and writes them, Adjust budget through the demo\'s fillForm() and closure', function () {
    $department = Department::factory()->create(['name' => 'Design', 'slug' => 'design', 'budget' => 500, 'headcount_limit' => 4]);

    expect(actionModalFill('/hr/departments', 'edit', $department))->toMatchArray(['name' => 'Design', 'slug' => 'design', 'headcount_limit' => 4]);
    expect(actionModalFill('/hr/departments', 'adjust_budget', $department))->toBe(['budget' => '500.00']);

    $this->post("/hr/departments/_oriel/call/edit/{$department->id}", ['name' => 'Product design', 'slug' => 'design', 'budget' => '600', 'headcount_limit' => 5, 'is_active' => true])->assertSessionHasNoErrors();
    $this->post("/hr/departments/_oriel/call/adjust_budget/{$department->id}", ['budget' => '750.50'])->assertSessionHasNoErrors()
        // The demo's Adjust budget sends no toast.
        ->assertSessionMissing('oriel::notifications');
    $this->post("/hr/departments/_oriel/call/adjust_budget/{$department->id}", ['budget' => '-5'])->assertSessionHasErrors('budget');

    expect($department->fresh()->only(['name', 'slug', 'budget', 'headcount_limit']))->toBe(['name' => 'Product design', 'slug' => 'design', 'budget' => '750.50', 'headcount_limit' => 5]);
});

it('toggles a department active and back with the one toggle_active, as the demo\'s flips it, with no toast', function () {
    $department = Department::factory()->create(['is_active' => true]);

    $this->post("/hr/departments/_oriel/call/toggle_active/{$department->id}")->assertRedirect()->assertSessionMissing('oriel::notifications');
    expect($department->fresh()->is_active)->toBeFalse();

    $this->post("/hr/departments/_oriel/call/toggle_active/{$department->id}")->assertRedirect();
    expect($department->fresh()->is_active)->toBeTrue();
});

it('replicates a department under a fresh slug, and deletes one and a selection', function () {
    $department = Department::factory()->create(['name' => 'Design', 'slug' => 'design', 'budget' => 900]);
    $other = Department::factory()->create();

    $this->post("/hr/departments/_oriel/call/replicate/{$department->id}")->assertRedirect();

    $copy = Department::query()->where('name', 'Design')->whereKeyNot($department->id)->sole();
    expect($copy->slug)->toMatch('/^design-[a-z0-9]{5}$/')->and($copy->budget)->toBe('900.00');

    $this->post("/hr/departments/_oriel/call/delete/{$department->id}")->assertRedirect();
    $this->post('/hr/departments/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $other->id]])->assertRedirect();

    expect(Department::query()->pluck('id')->all())->toBe([$copy->id]);
});

it('links a department search result to the list addressing its view action, which opens nothing, as the demo\'s table has no view action, while edit opens', function () {
    $department = Department::factory()->create(['name' => 'Design Studio']);

    $groups = collect($this->getJson('/oriel/search?search=design')->assertOk()->json('groups'))->keyBy('label');

    expect($groups['Departments']['results'][0])->toMatchArray(['title' => 'Design Studio', 'url' => "/hr/departments?tableAction=view&tableActionRecord={$department->id}"])
        ->and(hrDepartmentsTable("?tableAction=view&tableActionRecord={$department->id}"))->not->toHaveKey('mountedRecordAction')
        ->and(hrDepartmentsTable("?tableAction=edit&tableActionRecord={$department->id}")['mountedRecordAction']['action'])->toBe('edit');
});

it('deactivates a department through the row toggle at once, writing only that row', function () {
    $design = Department::factory()->create(['name' => 'Design', 'is_active' => true]);
    $research = Department::factory()->create(['name' => 'Research', 'is_active' => true]);

    $this->post("/hr/departments/_oriel/call/toggle_active/{$design->id}")->assertRedirect();

    expect($design->fresh()->is_active)->toBeFalse()
        ->and($research->fresh()->is_active)->toBeTrue();
});
