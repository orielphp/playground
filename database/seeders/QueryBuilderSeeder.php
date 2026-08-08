<?php

namespace Database\Seeders;

use App\Models\Project;
use Illuminate\Database\Seeder;

/**
 * ADR-0054 D5: four projects chosen so that AND and OR give DIFFERENT answers.
 *
 * The demo needs that, and so does the mutation check. A rule tree whose OR
 * groups were flattened into the surrounding AND-list compiles to a query that
 * is still valid SQL and still returns rows, so a test staged on data where the
 * two agree passes on the broken serialiser. These four rows are the staging
 * that makes the difference visible, against the query the demo and the browser
 * test both build:
 *
 *   name contains "api" AND (budget >= 90000 OR status is planned)
 *
 * matches the first three. Flattened to
 *
 *   name contains "api" AND budget >= 90000 AND status is planned
 *
 * it matches only "API core". Three rows against one, on the same four records.
 *
 * They are `firstOrCreate`d on `code`, so running this beside the ordinary
 * project seeder adds these four rather than replacing anything, and running it
 * twice changes nothing.
 */
class QueryBuilderSeeder extends Seeder
{
    /**
     * @var list<array{code: string, name: string, budget: int, status: string, note: string}>
     */
    private const array PROJECTS = [
        [
            'code' => 'QB-001',
            'name' => 'API gateway',
            'budget' => 95000,
            'status' => 'active',
            'note' => 'Matches through the budget arm of the OR only.',
        ],
        [
            'code' => 'QB-002',
            'name' => 'API console',
            'budget' => 10000,
            'status' => 'planned',
            'note' => 'Matches through the status arm of the OR only.',
        ],
        [
            'code' => 'QB-003',
            'name' => 'API core',
            'budget' => 95000,
            'status' => 'planned',
            'note' => 'Matches through both arms, so it survives a flattened tree too.',
        ],
        [
            'code' => 'QB-004',
            'name' => 'Renderer audit trail',
            'budget' => 95000,
            'status' => 'planned',
            'note' => 'Satisfies both arms but fails the name rule, the control for the AND.',
        ],
    ];

    public function run(): void
    {
        foreach (self::PROJECTS as $project) {
            Project::firstOrCreate(
                ['code' => $project['code']],
                [
                    'name' => $project['name'],
                    'budget' => $project['budget'],
                    'status' => $project['status'],
                    'description' => $project['note'],
                    'is_featured' => false,
                    'due_date' => '2026-12-01',
                    'colour' => '#2563eb',
                    'metadata' => ['region' => 'eu-west', 'source' => 'query-builder-demo', 'retainer_cents' => 120_000],
                ],
            );
        }
    }
}
