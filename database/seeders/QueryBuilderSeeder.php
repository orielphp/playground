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
 *
 * ADR-0054 slice 2: the same four projects also stage the RELATIONSHIP family,
 * and the staging is chosen for the same reason as the OR arms above. QB-001
 * gets THREE tasks, QB-002 ONE, QB-003 ZERO, and QB-004 TWO, so `hasMin 2`, its
 * inverse, `equals 1` and `isEmpty` each return a DIFFERENT set of rows:
 * `hasMin 2` matches {QB-001, QB-004}, its inverse matches {QB-002, QB-003},
 * `equals 1` matches only {QB-002}, and `isEmpty` matches only {QB-003}. Four
 * operators, four distinct answers on the same four rows, which is what makes a
 * mutation of the comparison direction (`>=` flipped to `<`, say) or of
 * `whereHas` swapped for `whereDoesntHave` observable at the row level rather
 * than invisible. Staging where any two of those four agreed would pass just as
 * happily on a compiler that had lost the distinction between them, the same
 * trap the OR staging above avoids one level up. The tasks are `firstOrCreate`d
 * on (`project_id`, `title`) through the relation, so re-running this seeder
 * beside itself or the ordinary one is still a no-op.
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
