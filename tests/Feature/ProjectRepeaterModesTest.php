<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Page;

/**
 * ADR-0064 end to end: the two repeater modes against a real record, a real
 * FormRequest, and the real envelope.
 *
 * simple() is the state-shape mode, so its pins are about the SUBMITTED and
 * STORED shape: a flat list of scalars, rules addressing the values themselves,
 * and error keys that are BARE item paths. table() is presentation only, so its
 * pins are the inverse: the rows, the rules and the keys are indistinguishable
 * from an ordinary repeater's, and only the node's props say a table is drawn.
 */
function modesProject(array $checklist = []): Project
{
    return Project::factory()->create([
        'checklist' => ['meta' => ['Owner' => 'Ana'], ...$checklist],
    ]);
}

/** The named repeater node out of a schema subtree, or null when absent. */
function modeRepeaterNodeIn(array $schema, string $name): ?array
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

    $walk($schema);

    return $found;
}

/** The named repeater node out of a page's envelope. */
function modeRepeaterNode(AssertableInertia $page, string $name): array
{
    $found = modeRepeaterNodeIn($page->toArray()['props']['envelope']['schema'], $name);

    expect($found)->not->toBeNull("no repeater node named {$name} in the envelope");

    return $found;
}

/** Every field name in a node subtree, in document order. */
function modeFieldNames(array $node, array &$into = []): array
{
    if (isset($node['props']['name'])) {
        $into[] = $node['props']['name'];
    }

    foreach ($node['children'] ?? [] as $child) {
        modeFieldNames($child, $into);
    }

    foreach ($node['slots'] ?? [] as $region) {
        foreach ($region as $child) {
            modeFieldNames($child, $into);
        }
    }

    return $into;
}

beforeEach(function (): void {
    $this->actingAs(User::factory()->create());
});

it('sends a simple repeater as bare-path field nodes over a flat value list', function (): void {
    $project = modesProject(['attendees' => ['ada@example.com', 'grace@example.com']]);

    $node = modeRepeaterNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.edit', $project))->assertOk(),
    ), 'attendee_emails');

    expect($node['props']['simple'])->toBeTrue()
        ->and(modeFieldNames($node))->toBe([
            'attendee_emails',
            'attendee_emails.0',
            'attendee_emails.1',
            'attendee_emails.*',
        ])
        ->and($node['children'][0]['children'][0]['props']['default'])->toBe('ada@example.com')
        ->and($node['children'][1]['children'][0]['props']['default'])->toBe('grace@example.com');
});

it('persists a submitted flat list verbatim, which IS the mode', function (): void {
    $project = modesProject();

    $this->put(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'attendee_emails' => ['ada@example.com', 'grace@example.com'],
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($project->refresh()->checklist['attendees'])->toBe(['ada@example.com', 'grace@example.com']);
});

it('answers an invalid middle value with the BARE key naming it', function (): void {
    $project = modesProject();

    $this->from(route('projects.edit', $project))
        ->put(route('projects.update', $project), [
            'name' => $project->name,
            'status' => 'active',
            'attendee_emails' => ['ada@example.com', 'not-an-email', 'grace@example.com'],
        ])
        ->assertSessionHasErrors(['attendee_emails.1'])
        ->assertSessionDoesntHaveErrors(['attendee_emails.0', 'attendee_emails.2']);

    expect($project->refresh()->checklist['attendees'] ?? null)->toBeNull();
});

it('sends a table repeater with its columns as props and its children UNCHANGED', function (): void {
    $project = modesProject(['budget' => [
        ['item' => 'Venue', 'kind' => 'material', 'amount' => '1200'],
    ]]);

    $node = modeRepeaterNode(AssertableInertia::fromTestResponse(
        $this->get(route('projects.edit', $project))->assertOk(),
    ), 'budget_lines');

    // The columns are presentation props; the item subtrees carry the same
    // suffixed names an ordinary repeater's would (submit-neutrality's wire
    // face), plus the two chrome keys only a table can reach.
    expect($node['props']['tableColumns'])->toBe([
        ['label' => 'Item'],
        ['label' => 'Kind', 'width' => '11rem'],
        ['label' => 'Amount', 'alignment' => 'end', 'width' => '8rem'],
    ])
        ->and(modeFieldNames($node))->toContain('budget_lines.0.item', 'budget_lines.0.kind', 'budget_lines.0.amount')
        ->and($node['props']['translations']['actions_column'])->toBe('Actions')
        ->and($node['props']['translations']['reorder_column'])->toBe('Reorder');
});

it('persists table-mode rows exactly as an ordinary repeater would', function (): void {
    $project = modesProject();

    $rows = [
        ['item' => 'Venue', 'kind' => 'material', 'amount' => '1200'],
        ['item' => 'Retro notes', 'kind' => 'note', 'amount' => null],
    ];

    $this->put(route('projects.update', $project), [
        'name' => $project->name,
        'status' => 'active',
        'budget_lines' => $rows,
    ])->assertSessionHasNoErrors()->assertRedirect();

    // ADR-0073 changed what "exactly" means for the SECOND row, and the change is
    // the feature rather than a regression: a note row hides its amount, so the
    // composed rules exclude `budget_lines.1.amount` and it never reaches
    // validated(). Row 0 keeps its amount, which is the positive control that the
    // exclusion was resolved per row from the posted `kind` and not applied to the
    // field. Table mode is still presentation only: an ordinary repeater carrying
    // the same condition drops the same key.
    expect($project->refresh()->checklist['budget'])->toBe([
        ['item' => 'Venue', 'kind' => 'material', 'amount' => '1200'],
        ['item' => 'Retro notes', 'kind' => 'note'],
    ]);
});

it('answers an invalid table row with an ordinary suffixed key', function (): void {
    $project = modesProject();

    $this->from(route('projects.edit', $project))
        ->put(route('projects.update', $project), [
            'name' => $project->name,
            'status' => 'active',
            'budget_lines' => [['item' => '', 'kind' => 'material', 'amount' => '10']],
        ])
        ->assertSessionHasErrors(['budget_lines.0.item']);
});

it('hides the amount cell per row on the reactive round trip while its heading stays', function (): void {
    // The per-row conditional (ADR-0053 B4) in table clothes: after the live
    // kind Select's round trip, a note row's amount field is OMITTED from that
    // item's subtree, and only that item's. The REACTIVE evaluation is the
    // shipped contract for per-row conditions: the first render's seed reads
    // only literal `default` props (Form::seedState()), which a subtree-owning
    // field never carries, so a row's condition cannot resolve until posted
    // state arrives — recorded in ADR-0064 as a filed ADR-0048 seed gap, not a
    // table-mode behaviour.
    $project = modesProject();

    $response = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->postJson(route('projects.edit', $project).'/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => [
            'state' => [
                'budget_lines' => [
                    ['item' => 'Venue', 'kind' => 'material', 'amount' => '1200'],
                    ['item' => 'Retro notes', 'kind' => 'note', 'amount' => ''],
                ],
            ],
            'updated' => 'budget_lines.1.kind',
            Page::REACTIVE_FORM_KEY => route('projects.update', $project, absolute: false),
        ],
    ])->assertOk();

    /** @var array<string, mixed> $schema */
    $schema = $response->json('props.envelope.schema');
    $node = modeRepeaterNodeIn($schema, 'budget_lines');

    expect($node)->not->toBeNull();

    $names = modeFieldNames($node);

    expect($names)->toContain('budget_lines.0.amount')
        ->and($names)->not->toContain('budget_lines.1.amount')
        // The columns do not move with the row's shape: the heading is the
        // TABLE's, and the renderer empties exactly the one cell.
        ->and($node['props']['tableColumns'])->toHaveCount(3);
});
