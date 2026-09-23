<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * ADR-0043 B1 end to end against a real record, the real StoreProjectRequest
 * (UpdateProjectRequest matches it), and the real envelope the Builder demo
 * puts on the wire.
 *
 * The demo's whole point is TYPED blocks: Rule::forEach scopes each block's
 * rules to its own `type`, not to its position, so a heading's `text` rule
 * never reaches a paragraph and vice versa. Most of this file is that claim,
 * proven both ways.
 */
function contentProject(array $content = []): Project
{
    return Project::factory()->create(['content' => $content]);
}

/** The builder node out of the create or edit page's envelope. */
function builderNode(AssertableInertia $page): array
{
    $found = null;

    $walk = function (array $node) use (&$walk, &$found): void {
        if (($node['type'] ?? null) === 'builder') {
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

    expect($found)->not->toBeNull('no builder node in the envelope');

    return $found;
}

beforeEach(function (): void {
    $this->actingAs(User::factory()->create());
});

it('ships one builder-item template per declared type, named with the wildcard and the data segment', function (): void {
    $node = builderNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.create'))->assertOk(),
    ));

    expect($node['props']['name'])->toBe('content')
        ->and($node['slots']['template'])->toHaveCount(3);

    // Declaration order (heading, paragraph, quote), one template per type. A
    // block's field sits one segment deeper than a repeater's, under `data`,
    // which is the whole reason the Builder exists rather than a Repeater.
    $heading = $node['slots']['template'][0];
    $paragraph = $node['slots']['template'][1];
    $quote = $node['slots']['template'][2];

    expect($heading['props']['blockType'])->toBe('heading')
        ->and($heading['children'][0]['props']['name'])->toBe('content.*.data.text')
        ->and($heading['children'][1]['props']['name'])->toBe('content.*.data.level')
        ->and($paragraph['props']['blockType'])->toBe('paragraph')
        ->and($paragraph['children'][0]['props']['name'])->toBe('content.*.data.body')
        ->and($quote['props']['blockType'])->toBe('quote')
        ->and($quote['children'][0]['props']['name'])->toBe('content.*.data.quote')
        ->and($quote['children'][1]['props']['name'])->toBe('content.*.data.sources');
});

it('expands NO blocks on the create page, which has no record state and no defaultItems()', function (): void {
    // Unlike the Repeater demo, the Builder has no defaultItems(): there is no
    // answer to which type a default block would be, so a create form starts
    // with zero blocks and the reader picks the first type from the picker.
    $node = builderNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.create'))->assertOk(),
    ));

    expect($node)->not->toHaveKey('children')
        ->and($node['slots']['template'])->toHaveCount(3);
});

it('carries the picker keys in translations alongside the shared item chrome', function (): void {
    $node = builderNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.create'))->assertOk(),
    ));

    // reorderable(), collapsible(), and cloneable() are all on in the demo, so
    // every optional chrome key is present; picker_label and unknown_block are
    // the two a Builder adds on top of the shared item bag, and add_between is
    // the third, riding addBetweenAction() since ADR-0096.
    //
    // The COUNT is asserted beside the keys deliberately: it is what catches a
    // key arriving that nobody named, which is how a gated chrome string ends up
    // on a surface that never asked for it.
    expect($node['props']['translations'])->toHaveKeys([
        'remove', 'add_first', 'item_position', 'removed_item',
        'reorder', 'clone', 'collapse', 'expand',
        'picker_label', 'unknown_block', 'add_between',
    ])->and($node['props']['translations'])->toHaveCount(11);
});

it('reaches a per-block maxItems and a per-block columns to only the template they belong to', function (): void {
    $node = builderNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.create'))->assertOk(),
    ));

    [$heading, $paragraph, $quote] = $node['slots']['template'];

    // quote's maxItems(1) is per-block chrome (v5's "grey the type out once
    // used"), not the field-level maxItems(6) on the Builder itself.
    expect($quote['props']['maxItems'])->toBe(1)
        ->and($heading['props'])->not->toHaveKey('maxItems')
        ->and($paragraph['props'])->not->toHaveKey('maxItems');

    // heading's columns(2) is the only block asking for a grid; the other two
    // stack in the block's own single-column wire default, which is omitted.
    expect($heading['props']['columns'])->toBe(2)
        ->and($paragraph['props'])->not->toHaveKey('columns')
        ->and($quote['props'])->not->toHaveKey('columns');
});

it('carries the picker levers on the wire: the declared columns and the width they derive', function (): void {
    // ADR-0063 V2. blockPickerColumns(2) rides as declared, and the width the
    // menu needs to hold two tracks derives server-side (2 to md, v5's own
    // table), so the client never has to know the coupling exists.
    $node = builderNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.create'))->assertOk(),
    ));

    expect($node['props']['blockPickerColumns'])->toBe(2)
        ->and($node['props']['blockPickerWidth'])->toBe('md');
});

it('expands a stored project as children, one builder-item per block, named at the real index with stored data as default', function (): void {
    $project = contentProject([
        ['type' => 'paragraph', 'data' => ['body' => 'Ship it.']],
        ['type' => 'heading', 'data' => ['text' => 'Welcome', 'level' => '2']],
        ['type' => 'quote', 'data' => ['quote' => 'Ship server-driven UI.', 'sources' => ['Field notes']]],
    ]);

    $node = builderNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.edit', $project))->assertOk(),
    ));

    expect($node['children'])->toHaveCount(3);

    [$paragraph, $heading, $quote] = $node['children'];

    expect($paragraph['props']['blockType'])->toBe('paragraph')
        ->and($paragraph['children'][0]['props']['name'])->toBe('content.0.data.body')
        ->and($paragraph['children'][0]['props']['default'])->toBe('Ship it.')
        ->and($heading['props']['blockType'])->toBe('heading')
        ->and($heading['children'][0]['props']['name'])->toBe('content.1.data.text')
        ->and($heading['children'][0]['props']['default'])->toBe('Welcome')
        ->and($heading['children'][1]['props']['name'])->toBe('content.1.data.level')
        ->and($heading['children'][1]['props']['default'])->toBe('2')
        ->and($quote['props']['blockType'])->toBe('quote')
        ->and($quote['children'][0]['props']['name'])->toBe('content.2.data.quote')
        ->and($quote['children'][0]['props']['default'])->toBe('Ship server-driven UI.')
        ->and($quote['children'][1]['props']['name'])->toBe('content.2.data.sources')
        ->and($quote['children'][1]['props']['default'])->toBe(['Field notes']);
});

it('answers a heading missing text and a paragraph missing body with each error on its own item, never swapped', function (): void {
    // This is the whole point of Rule::forEach: the closure keys its rules off
    // the BLOCK'S OWN type, so a heading at index 0 only ever gets `data.text`
    // and `data.level` rules, and a paragraph at index 1 only ever gets
    // `data.body`. A flat wildcard rule (as ADR-0043's Repeater uses) could not
    // express this, because it cannot see which item is which type; if the
    // scoping broke, an empty heading `text` could just as easily surface as a
    // `content.1.data.body` failure, which is exactly what this pins against.
    $project = contentProject();

    $response = $this->putJson(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'content' => [
            ['type' => 'heading', 'data' => ['text' => '', 'level' => '2']],
            ['type' => 'paragraph', 'data' => ['body' => '']],
        ],
    ]);

    $response->assertStatus(422);

    expect(array_keys($response->json('errors')))
        ->toBe(['content.0.data.text', 'content.1.data.body']);
});

it('fails a quote block missing its quote only on content.N.data.quote', function (): void {
    $project = contentProject();

    $response = $this->putJson(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'content' => [
            ['type' => 'quote', 'data' => ['sources' => ['Field notes']]],
        ],
    ]);

    $response->assertStatus(422);

    expect(array_keys($response->json('errors')))->toBe(['content.0.data.quote']);
});

it('fails an undeclared type on content.N.type via the Rule::in list, with no data.* errors for that block', function (): void {
    $project = contentProject();

    $response = $this->putJson(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'content' => [
            ['type' => 'marquee', 'data' => ['speed' => 'fast']],
        ],
    ]);

    $response->assertStatus(422);

    // Rule::forEach's closure falls through to `default => []` for a type it
    // does not recognise, so the only failure is the discriminator itself.
    expect(array_keys($response->json('errors')))->toBe(['content.0.type']);
});

it('fails on content itself, not on any item, when too many blocks are submitted', function (): void {
    $project = contentProject();

    $response = $this->putJson(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'content' => array_fill(0, 7, ['type' => 'paragraph', 'data' => ['body' => 'Body text.']]),
    ]);

    $response->assertStatus(422)->assertJsonValidationErrors(['content']);

    expect(array_keys($response->json('errors')))->toBe(['content']);
});

it('persists the submitted blocks, in submitted order, onto the record it came from', function (): void {
    $project = contentProject([['type' => 'paragraph', 'data' => ['body' => 'Old.']]]);

    $this->put(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'content' => [
            ['type' => 'paragraph', 'data' => ['body' => 'Ship it.']],
            ['type' => 'heading', 'data' => ['text' => 'Welcome', 'level' => '2']],
            ['type' => 'quote', 'data' => ['quote' => 'Ship server-driven UI.', 'sources' => ['Field notes']]],
        ],
    ])->assertRedirect();

    $project->refresh();

    // toEqual rather than toBe: validated() reconstructs each item from its
    // dotted rule keys, so a hash's own key order is an implementation detail,
    // but the list's own order (which block is which) is exactly the claim.
    expect($project->content)->toEqual([
        ['type' => 'paragraph', 'data' => ['body' => 'Ship it.']],
        ['type' => 'heading', 'data' => ['text' => 'Welcome', 'level' => '2']],
        ['type' => 'quote', 'data' => ['quote' => 'Ship server-driven UI.', 'sources' => ['Field notes']]],
    ]);
});

it('re-expands the persisted blocks in the same order on the edit page, which is the round trip', function (): void {
    $project = contentProject();

    $this->put(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'content' => [
            ['type' => 'quote', 'data' => ['quote' => 'Round trips or it did not happen.', 'sources' => ['Ops notes']]],
            ['type' => 'paragraph', 'data' => ['body' => 'Second read, same bytes.']],
        ],
    ])->assertRedirect();

    $node = builderNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.edit', $project->fresh()))->assertOk(),
    ));

    [$quote, $paragraph] = $node['children'];

    expect($quote['props']['blockType'])->toBe('quote')
        ->and($quote['children'][0]['props']['default'])->toBe('Round trips or it did not happen.')
        ->and($quote['children'][1]['props']['default'])->toBe(['Ops notes'])
        ->and($paragraph['props']['blockType'])->toBe('paragraph')
        ->and($paragraph['children'][0]['props']['default'])->toBe('Second read, same bytes.');
});

it('leaves the content column untouched when the submit fails validation', function (): void {
    $project = contentProject([['type' => 'paragraph', 'data' => ['body' => 'Untouched.']]]);

    $this->putJson(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'content' => [['type' => 'paragraph', 'data' => ['body' => '']]],
    ])->assertStatus(422);

    expect($project->refresh()->content)->toEqual([
        ['type' => 'paragraph', 'data' => ['body' => 'Untouched.']],
    ]);
});

it('renders a stored unknown block type as a placeholder, verbatim data, no children, beside its declared neighbours', function (): void {
    // BD5's positive control. A stored `type` this schema no longer declares
    // must not sink the page: it becomes a builder-item carrying `unknown:
    // true`, its original blockType, and its data verbatim under `itemData`,
    // with no schema underneath it to edit. Asserting only "the unknown one is
    // a placeholder" would pass just as happily if the whole request had
    // errored, so the 200 and the declared neighbour surviving beside it are
    // the actual claim.
    $project = contentProject([
        ['type' => 'heading', 'data' => ['text' => 'Still a heading', 'level' => '3']],
        ['type' => 'marquee', 'data' => ['speed' => 'fast', 'text' => 'Scrolling news nobody installs any more']],
    ]);

    $response = $this->get(route('projects.edit', $project));

    $response->assertOk();

    $node = builderNode(AssertableInertia::fromTestResponse($response));

    expect($node['children'])->toHaveCount(2);

    [$heading, $marquee] = $node['children'];

    expect($heading['props']['blockType'])->toBe('heading')
        ->and($heading['children'][0]['props']['default'])->toBe('Still a heading')
        ->and($marquee['props']['blockType'])->toBe('marquee')
        ->and($marquee['props']['unknown'])->toBeTrue()
        ->and($marquee['props']['itemData'])->toBe([
            'speed' => 'fast',
            'text' => 'Scrolling news nobody installs any more',
        ])
        ->and($marquee)->not->toHaveKey('children');
});
