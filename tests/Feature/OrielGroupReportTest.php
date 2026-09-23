<?php

declare(strict_types=1);

use App\Models\Project;
use Inertia\Testing\AssertableInertia;

/**
 * ADR-0098 through the real page and route: the groupsOnly() report, the
 * selectGroupsOnly() table whose group checkbox carries the whole group, and
 * the archive endpoint resolving what that checkbox posted.
 */
function groupReportSeed(): void
{
    // Six active projects against a five-row page, so the active group runs
    // onto page 2 and a checkbox that stopped at the page would be caught.
    for ($i = 1; $i <= 6; $i++) {
        Project::factory()->create(['name' => sprintf('Active %02d', $i), 'status' => 'active', 'budget' => 100 * $i]);
    }

    Project::factory()->create(['name' => 'Planned one', 'status' => 'planned', 'budget' => 50]);
}

/**
 * @return array<string, array<string, mixed>> the page's table nodes' props, by table id
 */
function groupReportTables(string $query = ''): array
{
    $captured = null;

    test()->get('/oriel-group-report'.($query === '' ? '' : '?'.$query))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props']['envelope']['schema'];
        });

    $tables = [];

    $walk = function (array $node) use (&$walk, &$tables): void {
        if (($node['type'] ?? null) === 'table') {
            $tables[$node['props']['id']] = $node['props'];
        }

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            foreach ($children as $child) {
                $walk($child);
            }
        }
    };

    $walk($captured);

    return $tables;
}

it('reports one row per group and no record', function () {
    groupReportSeed();

    $report = groupReportTables()['project-report'];

    expect($report['groupsOnly'])->toBeTrue()
        ->and($report)->not->toHaveKey('rows')
        ->and($report)->not->toHaveKey('pagination')
        ->and(array_column($report['groups'], 'title'))->toBe(['Status: active', 'Status: planned'])
        ->and(array_column($report['groups'], 'count'))->toBe([6, 1])
        ->and($report['groups'][0]['summary']['values']['budget'][0]['value'])->toBe('$2,100.00');
});

it('gives the report back as an ordinary table once grouping is off', function () {
    groupReportSeed();

    $report = groupReportTables('report[group]=')['project-report'];

    expect($report)->not->toHaveKey('groupsOnly')
        ->and($report['rows'])->toHaveCount(7)
        ->and($report['pagination']['total'])->toBe(7);
});

it('carries the whole group on the selection table\'s descriptor, past the page', function () {
    groupReportSeed();

    $selection = groupReportTables()['project-groups'];

    expect($selection['selectGroupsOnly'])->toBeTrue()
        ->and($selection['rows'])->toHaveCount(5)
        ->and($selection['groups'][0]['key'])->toBe('active')
        ->and($selection['groups'][0]['keys'])->toHaveCount(6)
        ->and($selection['groups'][0]['keys'])->toBe(Project::query()->where('status', 'active')->orderBy('id')->pluck('id')->map(fn (int $id): string => (string) $id)->all());
});

it('archives what the group checkbox posted, counted by the server', function () {
    groupReportSeed();

    $keys = groupReportTables()['project-groups']['groups'][0]['keys'];

    $this->post('/oriel-group-report/archive', ['mode' => 'explicit', 'records' => $keys])
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => str_starts_with($n[0]['body'], '6 projects archived.'));
});

it('holds a posted group to the search the reader was looking at', function () {
    groupReportSeed();

    $keys = groupReportTables()['project-groups']['groups'][0]['keys'];

    // The ride-along says the reader had searched for one project, so five of
    // the six posted keys no longer match and the server drops them.
    $this->post('/oriel-group-report/archive?groups[search]=Active%2001', ['mode' => 'explicit', 'records' => $keys])
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => str_starts_with($n[0]['body'], '1 project archived.'));
});
