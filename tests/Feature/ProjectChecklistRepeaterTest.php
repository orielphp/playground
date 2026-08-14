<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * ADR-0043 end to end against a real record, a real FormRequest, and the real
 * envelope.
 *
 * The demo deliberately writes the SAME JSON column the view page reads
 * read-only through RepeatableEntry, so these pins cover one shape in both
 * directions rather than a form-only invention.
 */
function checklistProject(array $items = []): Project
{
    return Project::factory()->create([
        'checklist' => ['meta' => ['Owner' => 'Ana'], 'items' => $items],
    ]);
}

/**
 * The checklist repeater node out of the edit page's envelope. Named, since
 * ADR-0064 put two more repeaters (the simple and table mode demos) on the
 * same form and this helper's walk used to keep the LAST one it saw.
 */
function repeaterNode(AssertableInertia $page, string $name = 'checklist_items'): array
{
    $found = null;

    $walk = function (array $node) use (&$walk, &$found, $name): void {
        if (($node['type'] ?? null) === 'repeater' && ($node['props']['name'] ?? null) === $name) {
            $found = $node;

            return;
        }

        foreach ($node['children'] ?? [] as $child) {
            $walk($child);
        }

        foreach ($node['slots'] ?? [] as $region) {
            foreach ($region as $child) {
                $walk($child);
            }
        }
    };

    $walk($page->toArray()['props']['envelope']['schema']);

    expect($found)->not->toBeNull('no repeater node in the envelope');

    return $found;
}

beforeEach(function (): void {
    $this->actingAs(User::factory()->create());
});

it('sends the record rows as expanded items plus one blank template', function (): void {
    $project = checklistProject([
        ['label' => 'Kick-off', 'state' => 'Done'],
        ['label' => 'Build', 'state' => 'In progress'],
    ]);

    $node = repeaterNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.edit', $project))->assertOk(),
    ));

    expect($node['props']['name'])->toBe('checklist_items')
        ->and($node['children'])->toHaveCount(2)
        ->and($node['slots']['template'])->toHaveCount(1);

    // N1 on the wire: item fields are named by index, the template by wildcard.
    expect($node['children'][0]['children'][0]['props']['name'])->toBe('checklist_items.0.label')
        ->and($node['children'][0]['children'][0]['props']['default'])->toBe('Kick-off')
        ->and($node['children'][1]['children'][0]['props']['name'])->toBe('checklist_items.1.label')
        ->and($node['slots']['template'][0]['children'][0]['props']['name'])->toBe('checklist_items.*.label');

    // itemLabel() resolved per item, server side.
    expect($node['children'][0]['props']['label'])->toBe('Kick-off')
        ->and($node['children'][1]['props']['label'])->toBe('Build');
});

it('expands NO items for a record whose collection is empty, and still ships the template', function (): void {
    // defaultItems() is a default, so a record that genuinely has no rows shows
    // none: the reader adds the first one. This matches v5, where defaultItems()
    // is implemented on top of default() and therefore never applies once state
    // exists. A create form, which has no state, does get its one blank item.
    $project = checklistProject();

    $node = repeaterNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.edit', $project)),
    ));

    expect($node)->not->toHaveKey('children')
        ->and($node['slots']['template'])->toHaveCount(1);
});

it('expands defaultItems on the create form, which has no record state', function (): void {
    $node = repeaterNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.create'))->assertOk(),
    ));

    expect($node['children'])->toHaveCount(1)
        ->and($node['children'][0]['children'][0]['props'])->not->toHaveKey('default');
});

it('persists the submitted array onto the record it came from', function (): void {
    $project = checklistProject([['label' => 'Old', 'state' => 'Todo']]);

    $this->put(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'checklist_items' => [
            ['label' => 'First', 'state' => 'Done'],
            ['label' => 'Second', 'state' => 'Todo'],
        ],
    ])->assertRedirect();

    $project->refresh();

    expect($project->checklist['items'])->toBe([
        ['label' => 'First', 'state' => 'Done'],
        ['label' => 'Second', 'state' => 'Todo'],
    ]);

    // The rest of the column survives: the accessor writes one key, not the whole
    // column, which is what makes the read and the write share it.
    expect($project->checklist['meta'])->toBe(['Owner' => 'Ana']);
});

/**
 * ADR-0063, closing ADR-0062's D5 gap. A KeyValue inside a repeater item is a
 * combination neither Oriel nor Filament v5 exercised anywhere: v5 nests it in no
 * test, no demo page and no doc, so what these pins assert is the contract rather
 * than a mirror of one.
 *
 * The interesting part is the DEPTH of the state: the map's own keys sit two
 * levels below the repeater's name (`checklist_items.0.meta.colour`), where every
 * other field inside an item is one.
 */
it('round-trips an object-valued field inside an item, through fill, validate and persist', function (): void {
    $project = checklistProject([
        ['label' => 'Kick-off', 'state' => 'Done', 'meta' => ['owner' => 'Ana', 'room' => '2B']],
    ]);

    // FILL: the stored map arrives as that item's own KeyValue default, named at
    // the item's path.
    $node = repeaterNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.edit', $project))->assertOk(),
    ));

    $meta = $node['children'][0]['children'][2]['props'];

    expect($meta['name'])->toBe('checklist_items.0.meta')
        ->and($meta['default'])->toBe(['owner' => 'Ana', 'room' => '2B'])
        ->and($meta['keyLabel'])->toBe('Attribute')
        // The template's copy is blank and wildcard-named, so a row added with no
        // round trip starts with an empty map rather than the first item's.
        ->and($node['slots']['template'][0]['children'][2]['props']['name'])->toBe('checklist_items.*.meta')
        ->and($node['slots']['template'][0]['children'][2]['props'])->not->toHaveKey('default');

    // PERSIST: the submitted map lands under its own item, and the two items'
    // maps stay their own.
    $this->put(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'checklist_items' => [
            ['label' => 'First', 'state' => 'Done', 'meta' => ['owner' => 'Bo']],
            ['label' => 'Second', 'state' => 'Todo', 'meta' => []],
        ],
    ])->assertRedirect();

    expect($project->refresh()->checklist['items'])->toBe([
        ['label' => 'First', 'state' => 'Done', 'meta' => ['owner' => 'Bo']],
        ['label' => 'Second', 'state' => 'Todo', 'meta' => []],
    ]);
});

it('routes a failure inside an item map to that map, under that item', function (): void {
    $project = checklistProject();

    // The rule is `checklist_items.*.meta.*`, so a bad VALUE inside one item's map
    // must come back keyed to that item's map member and not to the repeater or
    // to the sibling item.
    $response = $this->putJson(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'checklist_items' => [
            ['label' => 'Fine', 'state' => 'Done', 'meta' => ['owner' => 'Ana']],
            ['label' => 'Also fine', 'state' => 'Todo', 'meta' => ['owner' => str_repeat('x', 61)]],
        ],
    ])->assertStatus(422);

    expect(array_keys($response->json('errors')))->toBe(['checklist_items.1.meta.owner']);
});

it('answers an invalid item with a key naming that item, not the field', function (): void {
    $project = checklistProject();

    $response = $this->putJson(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'checklist_items' => [
            ['label' => 'Fine', 'state' => 'Done'],
            ['label' => '', 'state' => 'Done'],
            ['label' => 'Also fine', 'state' => 'Nonsense'],
        ],
    ]);

    $response->assertStatus(422);

    // This is the key the renderer routes. Rule-major ordering, so the label
    // failure precedes the state failure even though its item comes later.
    expect(array_keys($response->json('errors')))
        ->toBe(['checklist_items.1.label', 'checklist_items.2.state']);
});

it('leaves the column untouched when the submit fails validation', function (): void {
    $project = checklistProject([['label' => 'Untouched', 'state' => 'Todo']]);

    $this->putJson(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'checklist_items' => [['label' => '', 'state' => 'Done']],
    ])->assertStatus(422);

    expect($project->refresh()->checklist['items'])->toBe([['label' => 'Untouched', 'state' => 'Todo']]);
});

it('refuses more items than maxItems allows', function (): void {
    $project = checklistProject();

    $this->putJson(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'checklist_items' => array_fill(0, 7, ['label' => 'Step', 'state' => 'Todo']),
    ])->assertStatus(422)->assertJsonValidationErrors(['checklist_items']);
});

it('reads the same column back on the view page, which is the point of the demo', function (): void {
    $project = checklistProject([['label' => 'Kick-off', 'state' => 'Done']]);

    $this->get(route('projects.view', $project))
        ->assertOk()
        ->assertSee('Kick-off');
});
