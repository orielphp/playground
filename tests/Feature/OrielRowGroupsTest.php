<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use Oriel\Oriel\Page;

// A menu that hides itself for one row, holding a member that reads nothing from the row. The
// server refuses that member's round trip for a row the menu hides, as the row's wire names it.

/** @return array<string, string> */
function rowGroupsHeaders(string $only): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => $only,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ];
}

/** @return array<string, mixed>|null */
function rowGroupsMount(Project $project): ?array
{
    return test()->post('/oriel-row-groups/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'quick-note', Page::REACTIVE_RECORD_KEY => (string) $project->getKey()],
    ], rowGroupsHeaders(Page::ACTION_SCOPE_PROP))->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

it('names the menu on the rows that hide it, and only on them', function (): void {
    $live = Project::factory()->create(['name' => 'Alpha live', 'status' => 'active']);
    $done = Project::factory()->create(['name' => 'Charlie shipped', 'status' => 'done']);

    $find = function (array $node) use (&$find): ?array {
        if (($node['type'] ?? null) === 'table') {
            return $node;
        }

        foreach ($node['children'] ?? [] as $child) {
            if (($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };

    $rows = collect($find(test()->get('/oriel-row-groups', rowGroupsHeaders('envelope'))->assertOk()->json('props.envelope.schema'))['props']['rows'])->keyBy('_key');

    expect($rows[(string) $live->getKey()])->not->toHaveKey('_hiddenActions')
        ->and($rows[(string) $done->getKey()]['_hiddenActions'])->toBe(['note-menu']);
});

it('answers the note action for a row that keeps the menu and refuses it for a row that hides it', function (): void {
    $live = Project::factory()->create(['name' => 'Alpha live', 'status' => 'active']);
    $done = Project::factory()->create(['name' => 'Charlie shipped', 'status' => 'done']);

    expect(rowGroupsMount($live)['key'] ?? null)->toBe('quick-note')
        ->and(rowGroupsMount($done))->toBeNull();
});

it('resolves the group member\'s url from the record of its own row', function (): void {
    $alpha = Project::factory()->create(['name' => 'Alpha live', 'status' => 'active']);
    $bravo = Project::factory()->create(['name' => 'Bravo live', 'status' => 'active']);

    $rows = collect(findFirstNodeOfType(test()->get('/oriel-row-groups', rowGroupsHeaders('envelope'))->assertOk()->json('props.envelope.schema'), 'table')['props']['rows'])->keyBy('_key');

    expect($rows[(string) $alpha->getKey()]['_actionUrls']['highlight'])->toBe('/oriel-row-groups?highlight=alpha-live')
        ->and($rows[(string) $bravo->getKey()]['_actionUrls']['highlight'])->toBe('/oriel-row-groups?highlight=bravo-live');
});
