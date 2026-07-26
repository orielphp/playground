<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Faker\Generator;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    /**
     * A stable, searchable set of demo projects for the ADR-0029 resource
     * screens. Feature tests never touch this seeder; they build their own
     * state with RefreshDatabase and the factory.
     */
    public function run(): void
    {
        $faker = app(Generator::class);
        $faker->seed(2029);

        // The owner is deliberately a late user, outside the optionsLimit(5)
        // preload, so the edit page demonstrates the ADR-0031 D5 edit-value
        // whereIn fallback on real data.
        $flagship = Project::factory()->create([
            'name' => 'Wire protocol v2',
            'status' => 'active',
            'due_date' => now()->addMonth()->format('Y-m-d'),
            'tags' => ['sdui', 'wire'],
            'stack' => ['laravel', 'vue'],
            'owner_id' => User::query()->latest('id')->value('id'),
            // Fixed so the visual review reads a stable footer, and white so the
            // ADR-0034 swatch ring is visible on the light table.
            'budget' => 48000,
            'colour' => '#ffffff',
            // The ADR-0036 entry types that shipped with nothing to read. An
            // associative bag feeds KeyValueEntry; the list of rows feeds
            // RepeatableEntry.
            // One JSON column feeds BOTH entry types through dot paths: the
            // associative bag under meta is the KeyValueEntry, the list under
            // items is the RepeatableEntry.
            'checklist' => [
                'meta' => ['Owner' => 'Platform team', 'Review' => 'Fortnightly', 'Risk' => 'Medium'],
                'items' => [
                    ['label' => 'Draft the protocol delta', 'state' => 'Done'],
                    ['label' => 'Land the renderer adapters', 'state' => 'In progress'],
                    ['label' => 'Write the migration guide', 'state' => 'Not started'],
                ],
            ],
        ]);

        // The ADR-0037 relation-manager demo lives on this project: enough
        // tasks to page at the table's default size, so the nested pagination
        // the browser suite drives is real rather than a single page.
        Task::factory()->count(14)->create(['project_id' => $flagship->id]);

        // A second project with its own tasks, so the parent-scoping boundary
        // has something real to exclude rather than an empty other side.
        $audit = Project::factory()->create([
            'name' => 'Renderer audit',
            'status' => 'planned',
            'due_date' => now()->addMonths(2)->format('Y-m-d'),
            'tags' => ['vue'],
            'budget' => 12500,
            // The dark-mode twin of the white swatch above.
            'colour' => '#0a0a0a',
            'checklist' => [
                'meta' => ['Owner' => 'Design', 'Review' => 'Monthly'],
                'items' => [['label' => 'Audit the dark palette', 'state' => 'In progress']],
            ],
        ]);

        Task::factory()->count(3)->create(['project_id' => $audit->id]);

        Project::factory()->count(10)->create();
    }
}
