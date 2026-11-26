<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\Task;

it('recounts the polled stat against the database on each region reload rather than replaying the first answer', function (): void {
    $project = Project::factory()->create();
    Task::factory()->count(2)->create(['project_id' => $project->id, 'done' => false]);
    Task::factory()->count(3)->create(['project_id' => $project->id, 'done' => true]);

    $openTasks = function (): mixed {
        $region = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
            'X-Inertia-Partial-Data' => 'regions.live',
            'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
        ])->getJson('/oriel-dashboard')->assertOk()->json('props.regions.live');

        $find = function (array $node) use (&$find): mixed {
            if (($node['type'] ?? null) === 'stat' && ($node['props']['label'] ?? null) === 'Open tasks') {
                return $node['props']['value'];
            }

            foreach ($node as $child) {
                if (is_array($child) && ($found = $find($child)) !== null) {
                    return $found;
                }
            }

            return null;
        };

        return $find($region);
    };

    expect($openTasks())->toBe(2);

    Task::factory()->count(2)->create(['project_id' => $project->id, 'done' => false]);

    expect($openTasks())->toBe(4);
});
