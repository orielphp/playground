<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Resources\ProjectResource;
use App\Support\StackOptions;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The Projects resource end to end at the envelope layer. The screens are served by the generic
 * shipped pages, so these tests are the proof the one-class collapse produces the same wire shapes
 * a hand-built page would. Helpers carry a project prefix to avoid Pest global redeclares.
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

/** @return array<string, mixed> The index table's own props, for a given query string. */
function projectsTableProps(string $query = ''): array
{
    $schema = projectPageProps('/oriel-projects'.$query)['envelope']['schema'];

    return projectFindNode($schema, 'table')['props'];
}

it('builds the page urls through getUrl', function () {
    $project = Project::factory()->create();

    expect(ProjectResource::getUrl())->toBe('/oriel-projects')
        ->and(ProjectResource::getUrl('create'))->toBe('/oriel-projects/create')
        ->and(ProjectResource::getUrl('view', ['record' => $project]))->toBe("/oriel-projects/{$project->id}")
        ->and(ProjectResource::getUrl('edit', ['record' => $project]))->toBe("/oriel-projects/{$project->id}/edit");
});

// The view page's envelope, the view-over-edit precedence, and the no-leak property proven over a
// real record rather than a fixture.
it('serves the view envelope with every entry type resolved', function () {
    $owner = User::factory()->create(['name' => 'Ada Lovelace']);
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'status' => 'active',
        'colour' => '#3b82f6',
        'is_featured' => true,
        'budget' => 1200,
        'owner_id' => $owner->id,
        'tags' => ['sdui', 'protocol', 'vue', 'php'],
    ]);

    $props = projectPageProps("/oriel-projects/{$project->id}");
    $schema = $props['envelope']['schema'];
    $infolist = projectFindNode($schema, 'infolist');

    expect($props['title'])->toBe('View Wire protocol v2')
        ->and($infolist)->not->toBeNull()
        ->and(projectFindNode($schema, 'icon-entry')['props']['value']['icon'])->toBe('circle-check')
        ->and(projectFindNode($schema, 'color-entry')['props']['value']['value'])->toBe('#3b82f6')
        // The dot path resolved through the relation, server side.
        ->and(projectFindNode($schema, 'image-entry')['props']['label'])->toBe('Owner avatar');
});

// The wire half of tests/js/ownerIcon.test.ts, which draws these props.
it('sends the owner entry with the user icon and its copy chrome', function () {
    $project = Project::factory()->create(['owner_id' => User::factory()->create(['name' => 'Ada Lovelace'])->id]);

    $entries = [];
    $walk = function (array $node) use (&$walk, &$entries): void {
        if (($node['type'] ?? null) === 'text-entry') {
            $entries[$node['props']['label'] ?? ''] = $node['props'];
        }

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            array_map($walk, $children);
        }
    };
    $walk(projectPageProps("/oriel-projects/{$project->id}")['envelope']['schema']);

    expect($entries['Owner'])->toMatchArray(['value' => 'Ada Lovelace', 'icon' => 'user', 'copyable' => true, 'copyMessage' => 'Owner name copied']);
});

it('links list rows to the view page rather than the edit page', function () {
    $project = Project::factory()->create();

    $table = projectFindNode(projectPageProps('/oriel-projects')['envelope']['schema'], 'table');

    expect($table['props']['rows'][0]['_url'])->toBe("/oriel-projects/{$project->id}");
});

it('404s the view page for a project that does not exist', function () {
    test()->get('/oriel-projects/999999')->assertNotFound();
});

// The no-leak pin on a real record: an attribute no entry names cannot appear in the envelope. The
// positive control is not optional here, because "code is absent" would pass just as well on a
// view page that rendered nothing at all.
it('never ships a project attribute that no entry names', function () {
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'code' => 'TOP-SECRET-CODE',
    ]);

    $payload = json_encode(projectPageProps("/oriel-projects/{$project->id}"), JSON_THROW_ON_ERROR);

    expect($payload)->toContain('Wire protocol v2')
        ->and($payload)->not->toContain('TOP-SECRET-CODE')
        ->and($payload)->not->toContain('archived_at');
});

it('serves the index envelope from the resource table with the R5 defaults', function () {
    $project = Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active']);

    $props = projectPageProps('/oriel-projects');

    expect($props['title'])->toBe('Projects');

    $schema = $props['envelope']['schema'];
    $table = projectFindNode($schema, 'table');

    expect($table['props']['id'])->toBe('projects')
        ->and(collect($table['props']['columns'])->pluck('key')->all())
        // money() on budget stays keyed `budget`, the second money column is keyed off a JSON path
        // because a duplicate column key is refused outright, the stacked avatar row is an
        // ImageColumn over a list-valued accessor, and `tasks_count` is not the author's choice at
        // all: it is the name Laravel writes a relationship count to.
        ->toBe(['name', 'is_featured', 'status', 'reviewer_id', 'code', 'budget', 'collaborator_avatars', 'metadata.retainer_cents', 'colour', 'due_date', 'tasks_count', 'owner.name', 'metadata.region', 'archived_at'])
        // The auto record URL (author never called recordUrl) points at view, v5's ['view',
        // 'edit'] precedence.
        ->and($table['props']['rows'][0]['_url'])->toBe("/oriel-projects/{$project->id}")
        // status is an editable SelectColumn, so its cell carries the raw stored value (never the
        // label) plus its per-record tooltip, and this row's own option list, which for an active
        // project is active and done: the transitions are read off the record, so this cell cannot
        // offer planned and the server will not accept it.
        ->and($table['props']['rows'][0]['status'])
        ->toBe([
            'value' => 'active',
            'tooltip' => 'In flight right now',
            'options' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'done', 'label' => 'Done'],
            ],
        ]);

    // The Create action is the page's header action beside the heading, so the resource does not
    // restate it on the toolbar. The toolbar keeps the selection-carrying plain action.
    $header = $schema['children'][0];
    $create = projectFindNode($header, 'action');

    expect($header['type'])->toBe('flex')
        // grow: false, as each action of the header's wrapping actions row (core ADR-0146 amendment of 2026-12-01).
        ->and($create['props'])->toBe(['label' => 'New project', 'url' => '/oriel-projects/create', 'grow' => false]);

    $toolbar = $table['props']['toolbarActions'];

    // Five: the plain action, the three soft-delete bulk twins and the export of the selection.
    expect($toolbar)->toHaveCount(5)
        ->and($toolbar[0]['props']['label'])->toBe('Archive selected')
        ->and($toolbar[0]['props']['accessesSelectedRecords'])->toBeTrue()
        // `selectable` is absent rather than true: the key only rides the wire when no bulk action
        // exists, and this table has three. The selectable-without-bulk-action illustration is
        // app/Tables/QueryBuilderProjectsTable.php, and the rule itself is pinned both ways in
        // ../oriel/tests/TableSelectionTest.php.
        ->and($table['props'])->not->toHaveKey('selectable')
        ->and(array_column(array_column(array_slice($toolbar, 1), 'props'), 'label'))
        ->toBe(['Restore selected', 'Force delete selected', 'Delete selected', 'Export projects']);

    // The three soft-delete row presets, in declaration order. Their labels, colours, verbs and
    // confirmations come from the presets rather than from this resource, so what is pinned here
    // is that the resource wired the endpoints and that each preset carries the key a row names it
    // by.
    $rowActions = $table['props']['recordActions'];

    expect(array_column($rowActions, 'key'))->toBe(['restore', 'forceDelete', 'delete'])
        ->and($rowActions[0]['props']['action'])->toBe('/oriel-projects/{key}/restore')
        ->and($rowActions[1]['props']['action'])->toBe('/oriel-projects/{key}/force')
        ->and($rowActions[2]['props']['action'])->toBe('/oriel-projects/{key}')
        ->and($rowActions[2]['props']['label'])->toBe('Delete')
        ->and($rowActions[2]['props']['method'])->toBe('delete')
        ->and($rowActions[2]['props']['color'])->toBe('danger')
        ->and($rowActions[2]['props']['confirm'])->toBeTrue();

    // The per-record half, which is the capability rather than the wiring: the
    // seeded project is LIVE, so it hides the two trash-only actions and keeps
    // Delete. The trashed direction is the positive control in the
    // soft-delete feature test below.
    expect($table['props']['rows'][0]['_hiddenActions'])->toBe(['restore', 'forceDelete']);
});

// The jsonPath() demo. metadata is cast through AsArrayObject, a class cast Model::hasCast()
// cannot recognise by name, so metadata.region needs the column's own jsonPath() declaration to
// sort or search rather than the cast inference every other JSON column here relies on.

it('sorts metadata.region by the extracted value, proving the path reached json_extract', function () {
    // Three distinct, deterministic regions rather than the factory's random
    // pick, so the sort assertion cannot pass by accident.
    Project::factory()->create(['name' => 'Region sort C', 'metadata' => ['region' => 'us-east']]);
    Project::factory()->create(['name' => 'Region sort A', 'metadata' => ['region' => 'ap-south']]);
    Project::factory()->create(['name' => 'Region sort B', 'metadata' => ['region' => 'eu-west']]);

    $rows = projectsTableProps('?sort=metadata.region')['rows'];

    // Alphabetical by the extracted region, which is only possible if the
    // path compiled to json_extract rather than being read as a two-part
    // column name (it would have thrown before reaching the database).
    expect(array_column($rows, 'metadata.region'))->toBe(['ap-south', 'eu-west', 'us-east']);
});

it('searches metadata.region by its text', function () {
    Project::factory()->create(['name' => 'Region search 1', 'metadata' => ['region' => 'ap-south']]);
    Project::factory()->create(['name' => 'Region search 2', 'metadata' => ['region' => 'eu-west']]);

    $rows = projectsTableProps('?search=ap-south')['rows'];

    expect(array_column($rows, 'metadata.region'))->toBe(['ap-south']);
});

it('refuses to sort or search metadata.region without jsonPath, naming it as the escape hatch', function () {
    // The control: the SAME path column, minus jsonPath(), built as a
    // throwaway table over the real model rather than the shipped resource
    // (which never omits it). AsArrayObject is invisible to hasCast(), so the
    // inference that lets checklist.* sort and search refuses this one.
    app()->instance('request', Request::create('/'));

    $table = Table::make('projects-jsonpath-control')
        ->query(Project::query())
        ->columns([TextColumn::make('metadata.region')->sortable()]);

    expect(fn () => $table->toNode())
        ->toThrow(InvalidArgumentException::class, 'jsonPath()');
});

it('serves the create envelope with the pre-configured form and the ADR-0028 dressing', function () {
    $props = projectPageProps('/oriel-projects/create');

    expect($props['title'])->toBe('Create Project');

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

    expect($props['title'])->toBe('Edit Renderer audit');

    $form = projectFindNode($props['envelope']['schema'], 'form');

    expect($form['props']['action'])->toBe("/oriel-projects/{$project->id}")
        ->and($form['props']['method'])->toBe('put')
        ->and($form['props']['submitLabel'])->toBe('Save changes')
        ->and(projectFindNode($form, 'text-input')['props']['default'])->toBe('Renderer audit')
        ->and(projectFindNode($form, 'select')['props']['default'])->toBe('done')
        ->and(projectFindNode($form, 'date-picker')['props']['default'])->toBe('2026-09-15')
        // `description` is a markdown editor. What this pins is the fill: a text column's value
        // reaches the field as its default. (The form also contains textareas, inside the
        // Builder's blocks, so searching for one here would silently find the wrong node and read
        // no default at all.)
        ->and(projectFindNode($form, 'markdown-editor')['props']['default'])->toBe('Sweep the adapters.')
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

it('stores a valid project, flashes Created, and redirects to its view page', function () {
    $response = $this->post('/oriel-projects', [
        'name' => 'New initiative',
        'status' => 'planned',
        'tags' => ['demo'],
    ]);

    $project = Project::query()->firstOrFail();

    $response->assertRedirect("/oriel-projects/{$project->id}");
    $response->assertSessionHas('oriel::notifications', function (array $notifications): bool {
        return $notifications[0]['title'] === 'Created' && $notifications[0]['status'] === 'success';
    });

    expect($project->tags)->toBe(['demo']);
});

it('updates through the FormRequest, flashes Saved, and stays on its edit page', function () {
    $project = Project::factory()->create(['name' => 'Before', 'status' => 'planned']);

    $response = $this->put("/oriel-projects/{$project->id}", [
        'name' => 'After',
        'status' => 'active',
        'tags' => ['sdui'],
    ]);

    $response->assertRedirect("/oriel-projects/{$project->id}/edit");
    $response->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Saved');

    expect($project->refresh()->name)->toBe('After')
        ->and($project->tags)->toBe(['sdui']);
});

it('destroys a project, flashes Deleted, and redirects to the index', function () {
    $project = Project::factory()->create();

    $response = $this->delete("/oriel-projects/{$project->id}");

    $response->assertRedirect('/oriel-projects');
    $response->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Deleted');

    // Soft delete: `Project::query()->count()` is 0 either way, because the trait's global scope
    // hides the row, so that alone says nothing. The row still exists and carries a deleted_at,
    // which is the property that is true.
    expect(Project::query()->count())->toBe(0)
        ->and(Project::query()->withTrashed()->count())->toBe(1)
        ->and(Project::query()->withTrashed()->find($project->id)?->trashed())->toBeTrue();

    $this->assertSoftDeleted('projects', ['id' => $project->id]);
});

/**
 * A field node by name anywhere in a wire tree (the select tests need the second and third
 * selects, which the first-of-type finder cannot reach).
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

// The owner relationship select is lazy. The core suite's own searchable-relationship tests call
// searchResults() or read the injected url, so these are the pins that read the serialized
// options.
it('serializes the owner relationship select LAZILY, with the route and no options (ADR-0061 D1)', function () {
    User::factory()->count(7)->create();

    $props = projectPageProps('/oriel-projects/create');
    $owner = projectFindField($props['envelope']['schema'], 'owner_id');

    expect($owner['props']['searchable'])->toBeTrue()
        ->and($owner['props']['optionsUrl'])->toBe('/oriel-projects/options/owner_id')
        // v5's default: a searchable relationship select carries no option list, and the flag
        // tells the client the endpoint owns the unsearched first page too.
        ->and($owner['props'])->not->toHaveKey('options')
        ->and($owner['props']['lazyOptions'])->toBeTrue()
        ->and($owner['props'])->not->toHaveKey('selectedOptions');
});

it('serializes the reviewer select EAGERLY under preload(), which is the control for the row above (ADR-0061 D1)', function () {
    User::factory()->count(7)->create();

    $props = projectPageProps('/oriel-projects/create');
    $reviewer = projectFindField($props['envelope']['schema'], 'reviewer_id');

    expect($reviewer['props']['searchable'])->toBeTrue()
        // optionsLimit(5) caps the preload below the seven users.
        ->and($reviewer['props']['options'])->toHaveCount(5)
        ->and($reviewer['props'])->not->toHaveKey('lazyOptions');
});

it('guarantees the edit value in the lazy mode through selectedOptions (ADR-0031 D5, ADR-0061 D1)', function () {
    User::factory()->count(6)->create();
    $owner = User::factory()->create(['name' => 'Amara Okafor']);
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    $props = projectPageProps("/oriel-projects/{$project->id}/edit");
    $field = projectFindField($props['envelope']['schema'], 'owner_id');

    // Under lazy loading there is no options list at all, so the selected pair is the only thing
    // that can render the current value, and it is still resolved server-side through a targeted
    // whereIn rather than by a fetch on mount.
    expect($field['props']['default'])->toBe($owner->id)
        ->and($field['props'])->not->toHaveKey('options')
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
    // Explicit emails, because owner_id searches them too and the factory's random address could
    // otherwise hold the term by accident.
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'gh@example.com']);
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'al@example.com']);

    $grace = User::query()->where('name', 'Grace Hopper')->firstOrFail();

    $this->getJson('/oriel-projects/options/owner_id?search=grace')
        ->assertOk()
        ->assertExactJson([['value' => $grace->id, 'label' => 'Grace Hopper']]);

    // Unknown fields and fields without an async surface 404.
    $this->getJson('/oriel-projects/options/nope')->assertNotFound();
    $this->getJson('/oriel-projects/options/name')->assertNotFound();
});

it('ORs the owner search across the declared columns, name and email (ADR-0061 V2)', function () {
    User::factory()->create(['name' => 'Alan Turing', 'email' => 'alan@example.com']);
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'gh@example.com']);

    $alan = User::query()->where('name', 'Alan Turing')->firstOrFail();

    // "alan@" is in Alan's EMAIL and in nobody's name, so this result can only come from the
    // second declared column.
    $this->getJson('/oriel-projects/options/owner_id?search=alan%40')
        ->assertOk()
        ->assertExactJson([['value' => $alan->id, 'label' => 'Alan Turing']]);

    // The positive control for the first column: the same field still matches a
    // name, so the OR is a union rather than a swap.
    $this->getJson('/oriel-projects/options/owner_id?search=Turing')
        ->assertOk()
        ->assertExactJson([['value' => $alan->id, 'label' => 'Alan Turing']]);

    // The reviewer select declares no columns, so it keeps the title-attribute
    // fallback and cannot see an email at all. This is what makes the pair above
    // a real reading rather than "any search finds anything".
    $this->getJson('/oriel-projects/options/reviewer_id?search=alan%40')
        ->assertOk()
        ->assertExactJson([]);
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

it('emits the editable block only for columns the author declared editable', function (): void {
    Project::factory()->create();

    $table = projectFindNode(projectPageProps('/oriel-projects')['envelope']['schema'], 'table');
    $columns = collect($table['props']['columns'])->keyBy('key');

    // The three editable types, each carrying its endpoint and method.
    expect($columns['is_featured']['type'])->toBe('toggle')
        // The `name` is what makes reka's switch emit a hidden native input at all.
        ->and($columns['is_featured']['editable'])
        ->toBe(['url' => '/oriel-projects/{key}/cell', 'method' => 'patch', 'name' => 'is_featured'])
        ->and($columns['status']['type'])->toBe('select')
        // The options live on the cells, so the column carries the marker and no list at all.
        ->and($columns['status']['optionsPerRecord'])->toBeTrue()
        ->and($columns['status'])->not->toHaveKey('options')
        ->and($columns['status']['selectablePlaceholder'])->toBeFalse()
        // The lazy sibling adds the endpoint, still with no list on the wire.
        ->and($columns['reviewer_id']['optionsUrl'])->toBe('/oriel-projects/{key}/reviewer-options')
        ->and($columns['reviewer_id']['optionsPerRecord'])->toBeTrue()
        ->and($columns['reviewer_id'])->not->toHaveKey('options')
        ->and($columns['code']['type'])->toBe('text-input')
        ->and($columns['code']['placeholder'])->toBe('AB-123');

    // A plain display column carries no endpoint at all.
    expect($columns['name'])->not->toHaveKey('editable')
        ->and($columns['due_date'])->not->toHaveKey('editable');

    // The declared rules never reach the wire.
    expect(json_encode($table['props']['columns']))->not->toContain('max:8');
});

it('emits the cell link and the cell action, and keeps the row anchor off both', function (): void {
    $owner = User::factory()->create(['name' => 'Ada Lovelace']);
    Project::factory()->create(['owner_id' => $owner->id]);

    $table = projectFindNode(projectPageProps('/oriel-projects')['envelope']['schema'], 'table');
    $columns = collect($table['props']['columns'])->keyBy('key');
    $row = $table['props']['rows'][0];

    // The per-record url marks its column and resolves on the cell.
    expect($columns['owner.name']['urlPerRecord'])->toBeTrue()
        ->and($columns['owner.name'])->not->toHaveKey('url')
        ->and($row['owner.name']['url'])->toBe('/oriel-users?search=Ada+Lovelace');

    // The cell action is a full Action node with its confirmation chrome.
    expect($columns['archived_at']['action']['type'])->toBe('action')
        ->and($columns['archived_at']['action']['props']['confirm'])->toBeTrue()
        ->and($columns['archived_at']['action']['props']['color'])->toBe('danger');

    // name is the only anchor-eligible column, so the row link still resolves even though two
    // other columns are interactive, and it reaches the view page.
    expect($row['_url'])->toBe('/oriel-projects/'.Project::first()->id);
});

it('omits a per-record cell url for a record whose closure resolves null', function (): void {
    Project::factory()->create(['owner_id' => null]);

    $table = projectFindNode(projectPageProps('/oriel-projects')['envelope']['schema'], 'table');

    // With no decoration the cell collapses to a scalar.
    expect($table['props']['rows'][0]['owner.name'])->toBe('—');
});

it('persists a committed edit and answers with the re-serialized cell', function (): void {
    $project = Project::factory()->create(['status' => 'planned', 'is_featured' => false]);

    $response = $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'status',
        'value' => 'active',
    ]);

    $response->assertOk();

    expect($project->fresh()->status)->toBe('active')
        // The server's cell, decoration recomputed, so the client never has to guess at a value
        // only a server closure can produce. The re-serialized cell carries the options the row
        // offers now, so a project that just became active immediately offers done and no longer
        // offers planned. The client could not have derived that, which is why the response
        // carries a cell rather than an ok.
        ->and($response->json('cell'))->toBe([
            'value' => 'active',
            'tooltip' => 'In flight right now',
            'options' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'done', 'label' => 'Done'],
            ],
        ]);
});

it('persists a toggle edit through the same one endpoint', function (): void {
    $project = Project::factory()->create(['is_featured' => false]);

    $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'is_featured',
        'value' => true,
    ])->assertOk();

    expect($project->fresh()->is_featured)->toBeTrue();
});

// A column the table never declared.
it('rejects an edit naming a column the table does not declare', function (): void {
    $project = Project::factory()->create();

    $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'password',
        'value' => 'hunter2',
    ])->assertStatus(422);

    // And nothing was written: the refusal precedes every write.
    expect($project->fresh()->getAttributes())->not->toHaveKey('password');
});

// A declared column that is not editable. The column name is real and writable at the database
// level, which is exactly why the check has to be against the declared editable set, not the
// schema.
it('rejects an edit naming a declared but non-editable column', function (): void {
    $project = Project::factory()->create(['name' => 'Untouched']);

    $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'name',
        'value' => 'Renamed by the client',
    ])->assertStatus(422);

    expect($project->fresh()->name)->toBe('Untouched');
});

// A select value outside the declared options.
it('rejects a select value the column never offered', function (): void {
    $project = Project::factory()->create(['status' => 'planned']);

    $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'status',
        'value' => 'deleted',
    ])->assertStatus(422);

    expect($project->fresh()->status)->toBe('planned');
});

// An unknown record key. Route model binding is the gate here, which is worth pinning so a
// future refactor away from binding cannot quietly drop it.
it('rejects an edit against a record key that does not exist', function (): void {
    $this->patchJson('/oriel-projects/999999/cell', [
        'key' => '999999',
        'column' => 'status',
        'value' => 'active',
    ])->assertNotFound();
});

it('runs the column rules and answers with an inline notification bag', function (): void {
    $project = Project::factory()->create(['code' => 'AB-123']);

    $response = $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'code',
        'value' => 'WAY-TOO-LONG-FOR-EIGHT',
    ]);

    $response->assertStatus(422);

    expect($project->fresh()->code)->toBe('AB-123')
        ->and($response->json('errors.code'))->not->toBeEmpty()
        // A non-navigating request carries its own notification, because a flash would surface
        // later on an unrelated page.
        ->and($response->json('oriel.notifications.0.status'))->toBe('danger');
});

it('keeps the inline bag out of the flash channel, so the two paths cannot double up', function (): void {
    // The cell edit delivers its notification inline, and the renderer's one seen-id map dedupes
    // across both transports. The half that has to hold on the server is that an inline bag never
    // also flashes: if it did, the same notification would arrive twice with two different ids and
    // no client-side dedupe could tell they were the same thing.
    $project = Project::factory()->create(['code' => 'AB-123']);

    $response = $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'code',
        'value' => 'WAY-TOO-LONG-FOR-EIGHT',
    ]);

    expect($response->json('oriel.notifications'))->toHaveCount(1);

    $this->assertEmpty(session('oriel::notifications', []));
});

/**
 * Laravel disables CSRF verification for the whole testing environment
 * (PreventRequestForgery::runningUnitTests()), and Pest's browser server runs the kernel
 * in-process under the CLI SAPI, so both suites are inside that exemption: a renderer sending
 * no token at all would ship green and 419 on the first real click.
 *
 * These two re-enable the middleware for one request by binding a subclass that reports it is
 * not running unit tests, which is the only mechanism here that exercises the real check. They
 * prove the endpoint's requirement, not the renderer's compliance: the client half is asserted
 * in the renderer's own suite (tests/cellEdit.test.ts), and only live verification covers both
 * at once.
 */
function projectEnforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

it('refuses a cell edit that carries no CSRF token, once the middleware is really running', function (): void {
    projectEnforceCsrf();

    $project = Project::factory()->create(['is_featured' => false]);

    $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'is_featured',
        'value' => true,
    ])->assertStatus(419);

    expect($project->fresh()->is_featured)->toBeFalse();
});

it('accepts the same edit when it carries the token the renderer sends', function (): void {
    projectEnforceCsrf();

    $project = Project::factory()->create(['is_featured' => false]);

    // X-XSRF-TOKEN is the header Inertia's HTTP client sets from the cookie,
    // and Laravel decrypts it before comparing. What the browser's cookie
    // holds is the encrypted, prefixed session token, so that is what this
    // reconstructs rather than a plain X-CSRF-TOKEN shortcut: the header the
    // renderer really sends is the one worth proving.
    $this->startSession();

    $encrypter = app('encrypter');
    $cookieValue = CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token();

    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt($cookieValue, false))
        ->patchJson("/oriel-projects/{$project->id}/cell", [
            'key' => (string) $project->id,
            'column' => 'is_featured',
            'value' => true,
        ])->assertOk();

    expect($project->fresh()->is_featured)->toBeTrue();
});

/**
 * Laravel 13's PreventRequestForgery::handle() passes a request when any of isReading,
 * runningUnitTests, inExceptArray, hasValidOrigin, or tokensMatch says yes, in that order.
 * hasValidOrigin() returns true for a `Sec-Fetch-Site: same-origin` header, which is exactly
 * what a browser sends on the cell edit's own same-origin request, so in a real browser the
 * token is never the thing that admits the call. The two tests above send no Sec-Fetch-Site
 * header at all, so they reach tokensMatch by accident of the test client rather than by
 * construction.
 *
 * These two send `Sec-Fetch-Site: cross-site`, which cannot satisfy hasValidOrigin() under this
 * app's configuration (the framework defaults $allowSameSite and $originOnly to false, and
 * nothing here calls allowSameSite() or useOriginOnly()), so the short-circuit is provably out
 * of the way and tokensMatch() alone decides the outcome.
 *
 * The limit that remains: this proves the endpoint's requirement, not the renderer's
 * compliance. Only live verification covers both halves at once.
 */
function projectCrossSiteCellEdit(Project $project): TestResponse
{
    return test()->withHeader('Sec-Fetch-Site', 'cross-site')
        ->patchJson("/oriel-projects/{$project->id}/cell", [
            'key' => (string) $project->id,
            'column' => 'is_featured',
            'value' => true,
        ]);
}

it('refuses a tokenless cell edit whose origin cannot satisfy the Sec-Fetch-Site short-circuit', function (): void {
    projectEnforceCsrf();

    $project = Project::factory()->create(['is_featured' => false]);

    projectCrossSiteCellEdit($project)->assertStatus(419);

    expect($project->fresh()->is_featured)->toBeFalse();
});

it('accepts the token on its own merits, with the Sec-Fetch-Site short-circuit provably out of the way', function (): void {
    projectEnforceCsrf();

    $project = Project::factory()->create(['is_featured' => false]);

    $this->startSession();

    $encrypter = app('encrypter');
    $cookieValue = CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token();

    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt($cookieValue, false));

    projectCrossSiteCellEdit($project)->assertOk();

    expect($project->fresh()->is_featured)->toBeTrue();
});

it('archives through the cell action as an ordinary Inertia visit', function (): void {
    $project = Project::factory()->create(['archived_at' => null]);

    // A cell action redirects back, unlike the inline edit beside it.
    $this->post("/oriel-projects/{$project->id}/archive")->assertRedirect();

    expect($project->fresh()->archived_at)->not->toBeNull();
});

/** The table node's summaries block for a given index URL. */
function projectSummaries(string $url = '/oriel-projects'): array
{
    $table = projectFindNode(projectPageProps($url)['envelope']['schema'], 'table');

    return $table['props']['summaries'] ?? [];
}

it('totals the budget column over the whole filtered set', function () {
    Project::factory()->create(['name' => 'Apollo', 'status' => 'active', 'budget' => 12000]);
    Project::factory()->create(['name' => 'Borealis', 'status' => 'done', 'budget' => 8400]);
    Project::factory()->create(['name' => 'Dawn', 'status' => 'done', 'budget' => null]);

    $summaries = projectSummaries();

    // One page, so no page row: the total alone.
    expect($summaries)->toHaveCount(1)
        ->and($summaries[0]['heading'])->toBe('Total')
        ->and($summaries[0]['values']['budget'])->toBe([
            ['label' => 'Total', 'value' => '$20,400.00'],
            // The null budget is skipped rather than read as zero, so the mean is
            // over the two present values, not three rows.
            ['label' => 'Average', 'value' => '$10,200.00'],
        ]);
});

it('narrows the summary when a filter narrows the rows', function () {
    Project::factory()->create(['name' => 'Apollo', 'status' => 'active', 'budget' => 12000]);
    Project::factory()->create(['name' => 'Borealis', 'status' => 'done', 'budget' => 8400]);

    // The inheritance pin. Both rows and summary come from the one filteredQuery, so this cannot
    // pass while the footer ignores the filter.
    $unfiltered = projectSummaries();
    $filtered = projectSummaries('/oriel-projects?filter[status][value]=active');

    expect($unfiltered[0]['values']['budget'][0]['value'])->toBe('$20,400.00')
        ->and($filtered[0]['values']['budget'][0]['value'])->toBe('$12,000.00');
});

it('narrows the summary when the search narrows the rows', function () {
    Project::factory()->create(['name' => 'Apollo', 'budget' => 12000]);
    Project::factory()->create(['name' => 'Borealis', 'budget' => 8400]);

    expect(projectSummaries('/oriel-projects?search=Apollo')[0]['values']['budget'][0]['value'])
        ->toBe('$12,000.00');
});

it('emits a page row and a total row once the set spans more than one page', function () {
    Project::factory()->count(3)->create(['budget' => 1000]);

    $summaries = projectSummaries('/oriel-projects?perPage=10&page=1');
    expect($summaries)->toHaveCount(1);

    // perPage is bounded to the declared options, so 25 rows over perPage 10 is
    // what produces a second page here.
    Project::factory()->count(20)->create(['budget' => 1000]);

    $paged = projectSummaries('/oriel-projects?perPage=10&page=1');

    expect($paged)->toHaveCount(2)
        ->and($paged[0]['heading'])->toBe('This page')
        ->and($paged[1]['heading'])->toBe('Total')
        ->and($paged[0]['values']['budget'][0]['value'])->toBe('$10,000.00')
        ->and($paged[1]['values']['budget'][0]['value'])->toBe('$23,000.00');
});

it('serializes the colour column as a named swatch cell', function () {
    Project::factory()->create(['name' => 'Apollo', 'colour' => '#ffffff']);

    $table = projectFindNode(projectPageProps('/oriel-projects')['envelope']['schema'], 'table');
    $column = collect($table['props']['columns'])->firstWhere('key', 'colour');

    expect($column['type'])->toBe('color')
        ->and($column['copyable'])->toBeTrue()
        ->and($column['copyMessage'])->toBe('Copied the colour')
        ->and($table['props']['rows'][0]['colour'])
        ->toBe(['value' => '#ffffff', 'label' => 'Apollo colour, #ffffff']);
});

it('emits the summary and clipboard chrome for this table', function () {
    Project::factory()->create(['budget' => 1000]);

    $table = projectFindNode(projectPageProps('/oriel-projects')['envelope']['schema'], 'table');

    expect($table['props']['translations']['summary'])->toBe('Summary')
        ->and($table['props']['translations']['copy'])->toBe('Copy :label')
        ->and($table['props']['translations']['copyFailed'])->toBe('Could not copy to the clipboard.');
});

it('keeps the row anchor on name, not on the copyable swatch', function () {
    // The copyable colour column is interactive, so eligibility must skip it and land on the first
    // plain text column.
    $columns = ProjectResource::getTable()->toNode()['props']['columns'];
    $colour = collect($columns)->firstWhere('key', 'colour');

    expect($colour['copyable'])->toBeTrue()
        ->and(collect($columns)->first()['key'])->toBe('name');
});

// The relation path the Owner column is keyed on, exercised through the two request parameters
// that reach it. Both assert row order and row membership rather than presence, because the column
// renders identically whether it sorts by the related name or by an opaque foreign key.
it('sorts the projects table through a relation path', function () {
    // Owner names are deliberately crossed against creation order, so a sort
    // that silently fell back to the key or to owner_id would give 1, 2, 3.
    $zara = User::factory()->create(['name' => 'Zara Ahmed']);
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $mo = User::factory()->create(['name' => 'Mo Farah']);

    $first = Project::factory()->create(['owner_id' => $zara->id]);
    $second = Project::factory()->create(['owner_id' => $ada->id]);
    $third = Project::factory()->create(['owner_id' => $mo->id]);

    expect(collect(projectsTableProps('?sort=owner.name')['rows'])->pluck('_key')->all())
        ->toBe([(string) $second->id, (string) $third->id, (string) $first->id]);

    expect(collect(projectsTableProps('?sort=-owner.name')['rows'])->pluck('_key')->all())
        ->toBe([(string) $first->id, (string) $third->id, (string) $second->id]);
});

it('searches the projects table through a relation path', function () {
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $mo = User::factory()->create(['name' => 'Mo Farah']);

    $hers = Project::factory()->create(['name' => 'Wire protocol', 'owner_id' => $ada->id]);
    Project::factory()->create(['name' => 'Renderer sweep', 'owner_id' => $mo->id]);

    // The term matches nothing on the projects table itself, so a match can only
    // have come through the relation.
    expect(collect(projectsTableProps('?search=Lovelace')['rows'])->pluck('_key')->all())
        ->toBe([(string) $hers->id]);
});

/**
 * Two projects whose reviewer sets differ, because each excludes its own owner.
 * A boundary test against rows that offered the same thing would pass with the
 * record ignored, which is the whole failure mode being pinned here.
 */
function seedProjectsWithDistinctOwners(): array
{
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $grace = User::factory()->create(['name' => 'Grace Hopper']);

    return [
        Project::factory()->create(['name' => 'Apollo', 'status' => 'planned', 'owner_id' => $ada->id]),
        Project::factory()->create(['name' => 'Borealis', 'status' => 'active', 'owner_id' => $grace->id]),
        $ada,
        $grace,
    ];
}

it('serves each row its own options, from the column declaration', function (): void {
    [$apollo, $borealis, $ada, $grace] = seedProjectsWithDistinctOwners();

    $forApollo = $this->getJson("/oriel-projects/{$apollo->id}/reviewer-options");
    $forBorealis = $this->getJson("/oriel-projects/{$borealis->id}/reviewer-options");

    $forApollo->assertOk();

    // Apollo's owner is Ada, so Ada is not offered as its reviewer; Borealis
    // offers her, and withholds Grace. The two answers are what makes this
    // per-row rather than one narrower list.
    expect($forApollo->json())->toBe([['value' => $grace->id, 'label' => 'Grace Hopper']])
        ->and($forBorealis->json())->toBe([['value' => $ada->id, 'label' => 'Ada Lovelace']]);
});

it('filters the served options by the search term', function (): void {
    [$apollo] = seedProjectsWithDistinctOwners();

    expect($this->getJson("/oriel-projects/{$apollo->id}/reviewer-options?search=grace")->json())
        ->toHaveCount(1)
        ->and($this->getJson("/oriel-projects/{$apollo->id}/reviewer-options?search=nobody")->json())
        ->toBe([]);
});

// The boundary. Both halves of the same claim: a value that is a real option of the column but not
// of this row is refused, and the row that does offer it accepts it.
it('refuses a status this row was never offered and accepts the one it was', function (): void {
    $planned = Project::factory()->create(['status' => 'planned']);
    $active = Project::factory()->create(['status' => 'active']);

    $this->patchJson("/oriel-projects/{$planned->id}/cell", [
        'key' => (string) $planned->id,
        'column' => 'status',
        'value' => 'done',
    ])->assertStatus(422);

    expect($planned->fresh()->status)->toBe('planned');

    // The positive control: done is refused above because of the ROW, not
    // because the column stopped offering it.
    $this->patchJson("/oriel-projects/{$active->id}/cell", [
        'key' => (string) $active->id,
        'column' => 'status',
        'value' => 'done',
    ])->assertOk();

    expect($active->fresh()->status)->toBe('done');

    // ...and the transition this row DID offer goes through.
    $this->patchJson("/oriel-projects/{$planned->id}/cell", [
        'key' => (string) $planned->id,
        'column' => 'status',
        'value' => 'active',
    ])->assertOk();

    expect($planned->fresh()->status)->toBe('active');
});

it('refuses a lazily-fetched value that belongs to a different row', function (): void {
    [$apollo, $borealis, $ada, $grace] = seedProjectsWithDistinctOwners();

    // Ada is a legitimate option of this column, served to Borealis one test
    // above. She is Apollo's owner, so Apollo never offered her, and the client
    // having fetched her from somewhere is not authority.
    $this->patchJson("/oriel-projects/{$apollo->id}/cell", [
        'key' => (string) $apollo->id,
        'column' => 'reviewer_id',
        'value' => $ada->id,
    ])->assertStatus(422);

    expect($apollo->fresh()->reviewer_id)->toBeNull();

    // The same value, the row that offers it: accepted.
    $this->patchJson("/oriel-projects/{$borealis->id}/cell", [
        'key' => (string) $borealis->id,
        'column' => 'reviewer_id',
        'value' => $ada->id,
    ])->assertOk();

    expect($borealis->fresh()->reviewer_id)->toBe($ada->id);
});

it('names the current reviewer on the cell without serving the list', function (): void {
    [$apollo, , , $grace] = seedProjectsWithDistinctOwners();
    $apollo->update(['reviewer_id' => $grace->id]);

    $table = projectFindNode(projectPageProps('/oriel-projects')['envelope']['schema'], 'table');
    $row = collect($table['props']['rows'])->firstWhere('_key', (string) $apollo->id);

    // The selected-pair guarantee at cell scale: the pair for the held value and nothing else, so
    // the label is right on arrival and the list still costs a request only if the reader opens
    // it.
    expect($row['reviewer_id'])->toBe([
        'value' => $grace->id,
        'selectedOptions' => [['value' => $grace->id, 'label' => 'Grace Hopper']],
    ]);
});

// The before hook's veto, asserted at the request and at the database, including the sibling
// column the after-hook would have written had it run.
it('refuses a status edit the before-hook vetoes, and writes nothing at all', function (): void {
    $project = Project::factory()->create(['status' => 'active', 'archived_at' => null]);
    Task::factory()->for($project)->create(['done' => false]);

    $response = $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'status',
        'value' => 'done',
    ]);

    // The hook throws ValidationException, so it arrives as the SAME 422 shape a
    // failed rule produces, keyed by the column, with no cell-side special case.
    $response->assertStatus(422)
        ->assertJsonPath('errors.status.0', 'Finish the last task first.');

    $project->refresh();

    // Nothing was written: not the value the hook refused, and not the sibling
    // the after-hook stamps, which proves the refusal stopped the whole write
    // rather than only the hook that follows it.
    expect($project->status)->toBe('active')
        ->and($project->archived_at)->toBeNull();
});

// The POSITIVE CONTROL for the suppression above: the same column, the same
// value, the same table, on a row whose condition the hook accepts. Without this
// the test above would pass just as happily on a hook that refuses everything.
it('accepts the same status edit once the condition the hook checks is met', function (): void {
    $project = Project::factory()->create(['status' => 'active', 'archived_at' => null]);
    Task::factory()->for($project)->create(['done' => true]);

    $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'status',
        'value' => 'done',
    ])->assertOk();

    expect($project->fresh()->status)->toBe('done');
});

// The AFTER hook's effect, at the surface that shows it. archived_at is a real
// displayed column reading Archive/Archived, so the hook's consequence is
// something a reader sees rather than only a row a test knows to look at.
it('stamps the archive column from the after-hook once a project is finished', function (): void {
    $project = Project::factory()->create(['status' => 'active', 'archived_at' => null]);

    $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'status',
        'value' => 'done',
    ])->assertOk();

    expect($project->fresh()->archived_at)->not->toBeNull();

    // And at the surface: the archive cell now reads Archived rather than Archive, which is the
    // formatStateUsing() that column carries. That is the reader-visible half, and it is a second
    // render rather than the edit's own one-cell response.
    $row = collect(projectsTableProps()['rows'])->firstWhere('_key', (string) $project->id);

    expect($row['archived_at'])->toBe('Archived');
});

it('leaves the archive stamp alone for a status the hook does not treat as final', function (): void {
    // The guard INSIDE the after-hook, which is the half a hook that stamped
    // unconditionally would pass anyway. The value is one the per-row whitelist
    // genuinely offers an active project, so the edit really does commit.
    $project = Project::factory()->create(['status' => 'active', 'archived_at' => null]);

    $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'status',
        'value' => 'active',
    ])->assertOk();

    expect($project->fresh()->status)->toBe('active')
        ->and($project->fresh()->archived_at)->toBeNull();
});

// The hooks are per COLUMN, not per table: editing a different editable column
// on the same row runs neither of them.
it('leaves the archive stamp alone when a different column is edited', function (): void {
    $project = Project::factory()->create(['status' => 'active', 'archived_at' => null, 'is_featured' => false]);

    $this->patchJson("/oriel-projects/{$project->id}/cell", [
        'key' => (string) $project->id,
        'column' => 'is_featured',
        'value' => true,
    ])->assertOk();

    expect($project->fresh()->is_featured)->toBeTrue()
        ->and($project->fresh()->archived_at)->toBeNull();
});

it('derives the project search attribute and result title from its record title', function () {
    $project = Project::factory()->create(['name' => 'Renderer audit']);

    expect(ProjectResource::getRecordTitleAttribute())->toBe('name')
        ->and(ProjectResource::getGloballySearchableAttributes())->toBe(['name'])
        ->and(ProjectResource::getGlobalSearchResultTitle($project))->toBe('Renderer audit');
});

it('serves each empty view entry with its own placeholder and no value', function () {
    $project = Project::factory()->create([
        'name' => 'Bare project',
        'due_date' => null,
        'description' => null,
        'budget' => null,
        'owner_id' => null,
    ]);

    $entries = [];
    $collect = function (array $node) use (&$collect, &$entries): void {
        if (($node['type'] ?? null) === 'text-entry') {
            $entries[$node['props']['label']] = [$node['props']['value'] ?? null, $node['props']['placeholder'] ?? null];
        }

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            foreach ($children as $child) {
                $collect($child);
            }
        }
    };
    $collect(projectPageProps("/oriel-projects/{$project->id}")['envelope']['schema']);

    expect($entries['Due'])->toBe([null, 'No due date'])
        ->and($entries['Description'])->toBe([null, 'No description yet'])
        ->and($entries['Budget'])->toBe([null, 'Unbudgeted'])
        ->and($entries['Owner'])->toBe([null, 'Unassigned']);
});

it('commits a reviewer the row fetched lazily, and answers the cell naming them', function (): void {
    [$apollo, , , $grace] = seedProjectsWithDistinctOwners();

    $offered = $this->getJson("/oriel-projects/{$apollo->id}/reviewer-options?search=")->assertOk()->json();
    $pick = collect($offered)->firstWhere('label', 'Grace Hopper');

    expect($pick)->not->toBeNull();

    $response = $this->patchJson("/oriel-projects/{$apollo->id}/cell", [
        'key' => (string) $apollo->id,
        'column' => 'reviewer_id',
        'value' => $pick['value'],
    ])->assertOk();

    expect($apollo->fresh()->reviewer_id)->toBe($grace->id)
        ->and($response->json('cell'))->toBe(['value' => $grace->id, 'selectedOptions' => [['value' => $grace->id, 'label' => 'Grace Hopper']]]);
});

it('searches owners through the resource options route and saves the pick on the edit page, which says Saved', function (): void {
    $project = Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'planned', 'tags' => []]);
    User::factory()->count(3)->create();
    $priya = User::factory()->create(['name' => 'Priya Verma', 'email' => 'pv@example.com']);

    $pick = $this->getJson('/oriel-projects/options/owner_id?search=priya')->assertOk()->json();

    expect($pick)->toBe([['value' => $priya->id, 'label' => 'Priya Verma']]);

    $this->put("/oriel-projects/{$project->id}", ['name' => 'Wire protocol v2', 'status' => 'planned', 'owner_id' => $pick[0]['value']])
        ->assertSessionHasNoErrors()
        ->assertRedirect("/oriel-projects/{$project->id}/edit")
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Saved');

    expect($project->refresh()->owner_id)->toBe($priya->id);
});

it('archives through the cell action and says Project archived', function (): void {
    $project = Project::factory()->create(['archived_at' => null]);

    $this->post("/oriel-projects/{$project->id}/archive")
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Project archived');

    expect($project->fresh()->archived_at)->not->toBeNull();
});

it('moves the header counts with the table search, drawn in the envelope the search visit reloads', function (): void {
    Project::factory()->create(['name' => 'Apollo relaunch', 'status' => 'active', 'budget' => 120000]);
    Project::factory()->create(['name' => 'Borealis audit', 'status' => 'active', 'budget' => 30000]);
    Project::factory()->create(['name' => 'Cobalt sweep', 'status' => 'planned', 'budget' => 5000]);
    Project::factory()->create(['name' => 'Dormant idea', 'status' => 'planned'])->delete();

    $stats = static fn (string $url): array => array_column(array_column(shopHeaderWidgetsAfterTableVisit($url), 'props'), 'value', 'label');

    expect($stats('/oriel-projects'))->toBe(['Projects in view' => 3, 'Active in view' => 2, 'Budget in view' => '$155,000'])
        ->and($stats('/oriel-projects?search=Apollo'))->toBe(['Projects in view' => 1, 'Active in view' => 1, 'Budget in view' => '$120,000']);
});

it('draws the list in a constant number of queries, whatever the row count', function () {
    $queriesFor = function (int $rows): int {
        Project::query()->delete();
        $reviewer = User::factory()->create();

        Project::factory()->count($rows)->create(['reviewer_id' => $reviewer->id])
            ->each(fn (Project $project) => $project->collaborators()->attach(User::factory()->create()->id, ['role' => 'member']));

        return count(queriesDuring(fn () => test()->get('/oriel-projects')->assertOk()));
    };

    expect($queriesFor(10))->toBe($queriesFor(2));
});
