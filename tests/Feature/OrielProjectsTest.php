<?php

use App\Models\Project;
use App\Models\User;
use App\Resources\ProjectResource;
use App\Support\StackOptions;
use Inertia\Testing\AssertableInertia;

/**
 * ADR-0029: the Projects resource end to end at the envelope layer. The
 * screens are served by the generic shipped pages, so these tests are the
 * proof the one-class collapse produces the same wire shapes a hand-built
 * page would. Helpers carry a project prefix to avoid Pest global redeclares.
 */

/**
 * The first node of a given type in a wire tree, or null. A project-prefixed
 * twin of OrielUsersTest's projectFindNode(): Pest loads test files independently,
 * so a helper defined in another file is not available here.
 *
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function projectFindNode(array $node, string $type): ?array
{
    if (($node['type'] ?? null) === $type) {
        return $node;
    }

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = projectFindNode($child, $type);

            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

/** @return array<string, mixed> The Inertia props of a resource screen. */
function projectPageProps(string $url): array
{
    $captured = null;

    test()->get($url)
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props'];
        });

    return $captured;
}

it('builds the page urls through getUrl', function () {
    $project = Project::factory()->create();

    expect(ProjectResource::getUrl())->toBe('/oriel-projects')
        ->and(ProjectResource::getUrl('create'))->toBe('/oriel-projects/create')
        ->and(ProjectResource::getUrl('edit', ['record' => $project]))->toBe("/oriel-projects/{$project->id}/edit");
});

it('serves the index envelope from the resource table with the R5 defaults', function () {
    $project = Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active']);

    $props = projectPageProps('/oriel-projects');

    expect($props['title'])->toBe('Projects');

    $schema = $props['envelope']['schema'];
    $table = projectFindNode($schema, 'table');

    expect($table['props']['id'])->toBe('projects')
        ->and(collect($table['props']['columns'])->pluck('key')->all())->toBe(['name', 'status', 'due_date'])
        // The auto record URL (author never called recordUrl) points at edit.
        ->and($table['props']['rows'][0]['_url'])->toBe("/oriel-projects/{$project->id}/edit")
        // The status badge decorates the cell per ADR-0024.
        ->and($table['props']['rows'][0]['status'])->toBe(['value' => 'active', 'color' => 'success']);

    // The auto Create action (author declared no toolbar actions).
    $toolbar = $table['props']['toolbarActions'];

    expect($toolbar)->toHaveCount(1)
        ->and($toolbar[0]['props']['label'])->toBe('New project')
        ->and($toolbar[0]['props']['url'])->toBe('/oriel-projects/create');

    // The opt-in Delete row action rides the destroy route.
    $delete = $table['props']['recordActions'][0]['props'];

    expect($delete['label'])->toBe('Delete')
        ->and($delete['action'])->toBe('/oriel-projects/{key}')
        ->and($delete['method'])->toBe('delete')
        ->and($delete['color'])->toBe('danger')
        ->and($delete['confirm'])->toBeTrue();
});

it('serves the create envelope with the pre-configured form and the ADR-0028 dressing', function () {
    $props = projectPageProps('/oriel-projects/create');

    expect($props['title'])->toBe('Create project');

    $schema = $props['envelope']['schema'];
    $form = projectFindNode($schema, 'form');

    expect($form['props']['action'])->toBe('/oriel-projects')
        ->and($form['props'])->not->toHaveKey('method')
        ->and($form['props']['submitLabel'])->toBe('Create');

    // The form dressing survives the resource path: a two-column grid holding
    // two sections, with the fields inside.
    $grid = projectFindNode($form, 'grid');

    expect($grid)->not->toBeNull()
        ->and(projectFindNode($grid, 'section'))->not->toBeNull()
        ->and(projectFindNode($form, 'select')['props']['default'])->toBe('planned')
        ->and(projectFindNode($form, 'date-picker')['props'])->toMatchArray(['native' => false, 'captionLayout' => 'month-and-year']);
});

it('serves the edit envelope prefilled from the record, including the tags array', function () {
    $project = Project::factory()->create([
        'name' => 'Renderer audit',
        'status' => 'done',
        'due_date' => '2026-09-15',
        'description' => 'Sweep the adapters.',
        'tags' => ['vue', 'wire'],
    ]);

    $props = projectPageProps("/oriel-projects/{$project->id}/edit");

    expect($props['title'])->toBe('Edit project');

    $form = projectFindNode($props['envelope']['schema'], 'form');

    expect($form['props']['action'])->toBe("/oriel-projects/{$project->id}")
        ->and($form['props']['method'])->toBe('put')
        ->and($form['props']['submitLabel'])->toBe('Save changes')
        ->and(projectFindNode($form, 'text-input')['props']['default'])->toBe('Renderer audit')
        ->and(projectFindNode($form, 'select')['props']['default'])->toBe('done')
        ->and(projectFindNode($form, 'date-picker')['props']['default'])->toBe('2026-09-15')
        ->and(projectFindNode($form, 'textarea')['props']['default'])->toBe('Sweep the adapters.')
        ->and(projectFindNode($form, 'tags-input')['props']['default'])->toBe(['vue', 'wire']);
});

it('404s on a missing record', function () {
    $this->get('/oriel-projects/999/edit')->assertNotFound();
});

it('rejects an invalid store through the FormRequest and creates nothing', function () {
    $response = $this->from('/oriel-projects/create')->post('/oriel-projects', [
        'name' => 'X',
        'status' => 'bogus',
    ]);

    $response->assertRedirect('/oriel-projects/create');
    $response->assertSessionHasErrors(['name', 'status']);

    expect(Project::query()->count())->toBe(0);
});

it('stores a valid project, flashes Created, and redirects to its edit page', function () {
    $response = $this->post('/oriel-projects', [
        'name' => 'New initiative',
        'status' => 'planned',
        'tags' => ['demo'],
    ]);

    $project = Project::query()->firstOrFail();

    $response->assertRedirect("/oriel-projects/{$project->id}/edit");
    $response->assertSessionHas('oriel::notifications', function (array $notifications): bool {
        return $notifications[0]['title'] === 'Created' && $notifications[0]['status'] === 'success';
    });

    expect($project->tags)->toBe(['demo']);
});

it('updates through the FormRequest, flashes Saved, and redirects to the index', function () {
    $project = Project::factory()->create(['name' => 'Before', 'status' => 'planned']);

    $response = $this->put("/oriel-projects/{$project->id}", [
        'name' => 'After',
        'status' => 'active',
        'tags' => ['sdui'],
    ]);

    $response->assertRedirect('/oriel-projects');
    $response->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Saved');

    expect($project->refresh()->name)->toBe('After')
        ->and($project->tags)->toBe(['sdui']);
});

it('destroys a project, flashes Deleted, and redirects to the index', function () {
    $project = Project::factory()->create();

    $response = $this->delete("/oriel-projects/{$project->id}");

    $response->assertRedirect('/oriel-projects');
    $response->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Deleted');

    expect(Project::query()->count())->toBe(0);
});

/**
 * A field node by name anywhere in a wire tree (ADR-0031 tests need the
 * second and third selects, which the first-of-type finder cannot reach).
 *
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function projectFindField(array $node, string $name): ?array
{
    if (($node['props']['name'] ?? null) === $name) {
        return $node;
    }

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = projectFindField($child, $name);

            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

it('serializes the stack multiple select with the generic optionsUrl and the combobox chrome (ADR-0031)', function () {
    $props = projectPageProps('/oriel-projects/create');
    $stack = projectFindField($props['envelope']['schema'], 'stack');

    expect($stack['props']['multiple'])->toBeTrue()
        ->and($stack['props']['optionsUrl'])->toBe('/oriel-projects-stack-options')
        ->and($stack['props']['searchDebounce'])->toBe(300)
        ->and(collect($stack['props']['options'])->pluck('value')->all())->toBe(['laravel', 'vue', 'inertia', 'tailwind', 'pest'])
        ->and($stack['props']['translations'])->toMatchArray([
            'search_prompt' => 'Start typing to search…',
            'loading' => 'Loading…',
            'no_results' => 'No results found',
            'no_options' => 'No options',
            'remove' => 'Remove :label',
        ]);
});

it('serializes the owner relationship select with the resource options route and the truncated preload (ADR-0031)', function () {
    User::factory()->count(7)->create();

    $props = projectPageProps('/oriel-projects/create');
    $owner = projectFindField($props['envelope']['schema'], 'owner_id');

    expect($owner['props']['searchable'])->toBeTrue()
        ->and($owner['props']['optionsUrl'])->toBe('/oriel-projects/options/owner_id')
        // optionsLimit(5) caps the preload below the seven users.
        ->and($owner['props']['options'])->toHaveCount(5)
        ->and($owner['props'])->not->toHaveKey('selectedOptions');
});

it('guarantees the edit value beyond the truncated preload through selectedOptions (ADR-0031 D5)', function () {
    User::factory()->count(6)->create();
    $owner = User::factory()->create(['name' => 'Amara Okafor']);
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    $props = projectPageProps("/oriel-projects/{$project->id}/edit");
    $field = projectFindField($props['envelope']['schema'], 'owner_id');

    expect($field['props']['default'])->toBe($owner->id)
        ->and(collect($field['props']['options'])->pluck('value')->all())->not->toContain($owner->id)
        ->and($field['props']['selectedOptions'])->toBe([['value' => $owner->id, 'label' => 'Amara Okafor']]);
});

it('serves the stack options endpoint as pairs respecting its query (ADR-0031 D1)', function () {
    $this->getJson('/oriel-projects-stack-options?search=lara')
        ->assertOk()
        ->assertExactJson([['value' => 'laravel', 'label' => 'Laravel']]);

    $this->getJson('/oriel-projects-stack-options')
        ->assertOk()
        ->assertJsonCount(count(StackOptions::ALL));
});

it('serves the resource options route for the owner search and 404s the rest (ADR-0031 D2)', function () {
    User::factory()->create(['name' => 'Grace Hopper']);
    User::factory()->create(['name' => 'Ada Lovelace']);

    $grace = User::query()->where('name', 'Grace Hopper')->firstOrFail();

    $this->getJson('/oriel-projects/options/owner_id?search=grace')
        ->assertOk()
        ->assertExactJson([['value' => $grace->id, 'label' => 'Grace Hopper']]);

    // Unknown fields and fields without an async surface 404.
    $this->getJson('/oriel-projects/options/nope')->assertNotFound();
    $this->getJson('/oriel-projects/options/name')->assertNotFound();
});

it('rejects an owner outside users and a stack member outside the catalogue (ADR-0031 SECURITY PIN)', function () {
    $project = Project::factory()->create();

    $response = $this->from("/oriel-projects/{$project->id}/edit")->put("/oriel-projects/{$project->id}", [
        'name' => 'Valid name',
        'status' => 'planned',
        'owner_id' => 9999,
        'stack' => ['laravel', 'not-a-technology'],
    ]);

    $response->assertSessionHasErrors(['owner_id', 'stack.1']);
    $response->assertSessionDoesntHaveErrors(['stack.0']);

    expect($project->refresh()->owner_id)->toBeNull();
});

it('stores owner and stack when they pass the FormRequest', function () {
    $owner = User::factory()->create();

    $this->post('/oriel-projects', [
        'name' => 'Stacked project',
        'status' => 'planned',
        'owner_id' => $owner->id,
        'stack' => ['laravel', 'vue'],
    ])->assertSessionHasNoErrors();

    $project = Project::query()->firstOrFail();

    expect($project->owner_id)->toBe($owner->id)
        ->and($project->stack)->toBe(['laravel', 'vue']);
});
