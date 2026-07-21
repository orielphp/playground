<?php

use App\Models\Project;
use App\Resources\ProjectResource;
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
