<?php

namespace Database\Seeders;

use App\Models\Project;
use Illuminate\Database\Seeder;

/**
 * Four projects on which AND and OR give different answers, so a tree whose OR groups were
 * flattened into the AND-list (still valid SQL, still returning rows) is caught. Against the query
 * the demo and the browser test build:
 *
 *   name contains "api" AND (budget >= 90000 OR status is planned)
 *
 * matches the first three. Flattened to
 *
 *   name contains "api" AND budget >= 90000 AND status is planned
 *
 * it matches only "API core".
 *
 * The same four stage the relationship family: QB-001 gets three tasks, QB-002 one, QB-003 none
 * and QB-004 two, so `hasMin 2` ({QB-001, QB-004}), its inverse ({QB-002, QB-003}), `equals 1`
 * ({QB-002}) and `isEmpty` ({QB-003}) each return a different set, and a flipped comparison or a
 * swapped `whereHas` shows at row level.
 *
 * Projects are `firstOrCreate`d on `code` and tasks on (`project_id`, `title`), so running this
 * beside the ordinary seeder, or twice, changes nothing.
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

    /**
     * QB-003 carries no row here at all, which is what makes it the ZERO in the
     * class docblock's staging rather than an oversight.
     *
     * @var list<array{code: string, title: string, estimate: int}>
     */
    private const array TASKS = [
        ['code' => 'QB-001', 'title' => 'Design the gateway contract', 'estimate' => 10],
        ['code' => 'QB-001', 'title' => 'Build the gateway', 'estimate' => 20],
        ['code' => 'QB-001', 'title' => 'Ship the gateway', 'estimate' => 30],
        ['code' => 'QB-002', 'title' => 'Wire the console', 'estimate' => 5],
        ['code' => 'QB-004', 'title' => 'Audit the trail', 'estimate' => 40],
        ['code' => 'QB-004', 'title' => 'Sign off the trail', 'estimate' => 50],
    ];

    public function run(): void
    {
        $projects = [];

        foreach (self::PROJECTS as $project) {
            $projects[$project['code']] = Project::firstOrCreate(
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

        foreach (self::TASKS as $task) {
            $projects[$task['code']]->tasks()->firstOrCreate(
                ['title' => $task['title']],
                ['estimate' => $task['estimate']],
            );
        }
    }
}
