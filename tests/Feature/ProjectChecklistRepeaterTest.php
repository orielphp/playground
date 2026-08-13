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

/** The repeater node out of the edit page's envelope. */
function repeaterNode(AssertableInertia $page): array
{
    $found = null;

    $walk = function (array $node) use (&$walk, &$found): void {
        if (($node['type'] ?? null) === 'repeater') {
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
