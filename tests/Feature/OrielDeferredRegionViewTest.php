<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;

/** The project names the roster region's table sends on its own partial, in row order. */
function deferredRosterNames(string $query): array
{
    $region = test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'regions.roster',
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
    ])->getJson('/oriel-deferred'.$query)->assertOk()->json('props.regions.roster');

    $find = function (array $node) use (&$find): ?array {
        if (isset($node[0]['name'], $node[0]['budget'])) {
            return array_column($node, 'name');
        }

        foreach ($node as $child) {
            if (is_array($child) && ($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };

    return $find($region);
}

it('applies a view to the table inside a deferred region through the region-namespaced query', function () {
    foreach (['Zeta rollout', 'Alpha pilot', 'Mid review'] as $name) {
        // A budget, because deferredRosterNames() finds the rows by their name and budget keys.
        Project::factory()->create(['name' => $name, 'budget' => 1000]);
    }

    // The positive control: without the view the rows keep insertion order, so sorted below is the view.
    expect(deferredRosterNames(''))->toBe(['Zeta rollout', 'Alpha pilot', 'Mid review'])
        ->and(deferredRosterNames('?roster[view]=by-name'))->toBe(['Alpha pilot', 'Mid review', 'Zeta rollout']);
});

it('re-evaluates the reactive form that arrives inside a deferred region, revealing the branch its answer opens', function () {
    $reevaluate = fn (string $billing): string => json_encode(test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'regions.reactive',
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
    ])->postJson('/oriel-deferred/_oriel/reactive', [
        '_oriel_reactive' => ['state' => ['billing' => $billing], 'updated' => 'billing', 'form' => '/oriel-deferred'],
    ])->assertOk()->json('props.regions.reactive'));

    expect($reevaluate('annual'))->toContain('"name":"purchase_order"')
        ->and($reevaluate('monthly'))->toContain('"name":"billing"')->not->toContain('"name":"purchase_order"');
});
