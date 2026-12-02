<?php

use App\Models\Project;
use App\Models\Task;
use Inertia\Testing\AssertableInertia;

it('sends the stat values and chart series it read from the database', function (): void {
    $project = Project::factory()->create(['status' => 'active', 'budget' => 120000, 'created_at' => now()]);
    Project::factory()->create(['status' => 'planned', 'budget' => 64500, 'created_at' => now()->subMonthNoOverflow()]);
    Task::factory()->count(3)->create(['project_id' => $project->id, 'done' => true]);
    Task::factory()->count(2)->create(['project_id' => $project->id, 'done' => false]);

    $props = [];
    $this->get('/oriel-dashboard')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    $nodes = [];
    $walk = function (array $node) use (&$walk, &$nodes): void {
        if (isset($node['type'], $node['props']) && is_string($node['type'])) {
            $nodes[] = $node;
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
    };
    $walk($props);

    $stats = collect($nodes)->where('type', 'stat')->mapWithKeys(fn (array $node): array => [$node['props']['label'] => $node['props']['value']]);

    expect($stats['Projects'])->toBe(2)
        ->and($stats['Tasks done'])->toBe(3)
        ->and($stats['Budget committed'])->toBe('$184,500');

    $chart = collect($nodes)->first(fn (array $node): bool => $node['type'] === 'chart' && $node['props']['heading'] === 'Projects created');
    $series = $chart['props']['datasets'][0]['data'];

    expect($series)->toHaveCount(6)
        ->and(array_sum($series))->toBe(2)
        ->and($series[4])->toBe(1)
        ->and($series[5])->toBe(1)
        ->and($chart['props']['description'])->toBe('The last six months, by month created.');
});

it('labels six distinct months on the 31st', function (): void {
    $this->travelTo('2026-12-31 12:00:00');

    $props = [];
    $this->get('/oriel-dashboard')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    $chart = null;
    $walk = function (array $node) use (&$walk, &$chart): void {
        if (($node['type'] ?? null) === 'chart' && ($node['props']['heading'] ?? null) === 'Projects created') {
            $chart = $node;
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
    };
    $walk($props);

    expect($chart['props']['labels'])->toBe(['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']);
});
